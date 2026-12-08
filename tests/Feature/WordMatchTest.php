<?php

namespace Tests\Feature;

use Hampel\MediaCategoryNav\Search\WordMatch;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Runs the SQL against the forum's database, on a temporary table whose columns have the collation
 * of xf_mg_category.title, so the folding is what a title search gets. A derived table of literals
 * would not do: a literal takes the connection's collation, which can fold more than the column's.
 * The table holds each name and its fold(), as a stored folded column would.
 */
class WordMatchTest extends TestCase
{
	const NAMES = [
		'San Diego Zoo Safari Park',
		'Safari World',
		'Zoo, Aquarium and Botanic Garden',
		'KSU Insect Zoo ;Kansas State University Insect Zoo',
		'san-diego-zoo',
		'Zoológico de Chapultepec',
		'København Zoo',
		'Tierpark (Berlin)',
		'Raffles’ Garden',
		'100% Wild',
		'Big_Cat Rescue',
		'Łódź Zoo',
		'Æbeltoft Dyrepark',
		'Tierpark Straße',
		'ØRESUND AQUARIUM',
		'Þingvellir',
	];

	protected function setUp(): void
	{
		parent::setUp();

		$db = \XF::db();
		$collation = $db->fetchOne("
			SELECT COLLATION_NAME
			FROM information_schema.COLUMNS
			WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'xf_mg_category' AND COLUMN_NAME = 'title'
		");
		$this->assertIsString($collation);

		$db->query('DROP TEMPORARY TABLE IF EXISTS hampel_mcn_test_names');
		$db->query("
			CREATE TEMPORARY TABLE hampel_mcn_test_names (
				name VARCHAR(100) CHARACTER SET utf8mb4 COLLATE {$collation} NOT NULL,
				folded VARCHAR(200) CHARACTER SET utf8mb4 COLLATE {$collation} NOT NULL
			)
		");
		foreach (self::NAMES AS $name)
		{
			$db->insert('hampel_mcn_test_names', ['name' => $name, 'folded' => WordMatch::fold($name)]);
		}
	}

	protected function tearDown(): void
	{
		\XF::db()->query('DROP TEMPORARY TABLE IF EXISTS hampel_mcn_test_names');

		parent::tearDown();
	}

	/**
	 * @param string[] $words
	 *
	 * @return string[]
	 */
	protected function find(array $words, ?string $query = null): array
	{
		$sql = 'SELECT name FROM hampel_mcn_test_names'
			. ' WHERE ' . WordMatch::condition('folded', $words)
			. ' ORDER BY ' . ($query !== null ? WordMatch::order('folded', $query) : 'name');

		$names = [];
		foreach (\XF::db()->fetchAllColumn($sql) AS $name)
		{
			$this->assertIsString($name);
			$names[] = $name;
		}

		return $names;
	}

	/**
	 * @return array<string, array{string[], string[]}>
	 */
	public static function searches(): array
	{
		return [
			'a word that is not first' => [['safari'], ['Safari World', 'San Diego Zoo Safari Park']],
			'every word, in any order' => [['saf', 'zoo'], ['San Diego Zoo Safari Park']],
			'not inside a word' => [['afari'], []],
			'after a hyphen' => [['diego'], ['San Diego Zoo Safari Park', 'san-diego-zoo']],
			'after a comma' => [['botanic'], ['Zoo, Aquarium and Botanic Garden']],
			'after a semicolon with no space' => [['kansas'], ['KSU Insect Zoo ;Kansas State University Insect Zoo']],
			'after a parenthesis' => [['berlin'], ['Tierpark (Berlin)']],
			'a decomposing accent folds' => [['zoologico'], ['Zoológico de Chapultepec']],
			'ø folds to o' => [['kobenhavn'], ['København Zoo']],
			'ø still matches itself' => [['københavn'], ['København Zoo']],
			'upper-case Ø folds' => [['oresund'], ['ØRESUND AQUARIUM']],
			'ł folds to l, ó and ź by collation' => [['lodz'], ['Łódź Zoo']],
			'æ folds to ae' => [['aebeltoft'], ['Æbeltoft Dyrepark']],
			'æ does not fold to a' => [['abeltoft'], []],
			'ß folds to ss' => [['strasse'], ['Tierpark Straße']],
			'ß typed folds too' => [['straße'], ['Tierpark Straße']],
			'þ folds to th' => [['thingvellir'], ['Þingvellir']],
			'% is literal' => [['100%'], ['100% Wild']],
			'_ is literal' => [['big_cat'], ['Big_Cat Rescue']],
			'_ is not a wildcard' => [['bigxcat'], []],
		];
	}

	/**
	 * @param string[] $words
	 * @param string[] $expected
	 */
	#[DataProvider('searches')]
	public function test_condition(array $words, array $expected): void
	{
		$this->assertSame($expected, $this->find($words));
	}

	public function test_foldSql_agrees_with_fold_on_every_name(): void
	{
		$db = \XF::db();
		$rows = $db->fetchPairs('SELECT name, ' . WordMatch::foldSql('name') . ' FROM hampel_mcn_test_names');
		$this->assertCount(count(self::NAMES), $rows);

		foreach ($rows AS $name => $folded)
		{
			$this->assertSame(WordMatch::fold((string) $name), $folded, "folding {$name}");
		}
	}

	public function test_condition_finds_the_same_on_a_folded_expression_as_on_a_stored_column(): void
	{
		$db = \XF::db();
		$words = ['kobenhavn'];
		$expression = WordMatch::foldSql('name');

		$this->assertSame(
			$db->fetchAllColumn('SELECT name FROM hampel_mcn_test_names WHERE ' . WordMatch::condition('folded', $words) . ' ORDER BY name'),
			$db->fetchAllColumn("SELECT name FROM hampel_mcn_test_names WHERE " . WordMatch::condition($expression, $words) . ' ORDER BY name')
		);
	}

	/**
	 * @return array<string, array{string[], string[]}>
	 */
	public static function plainColumnSearches(): array
	{
		return [
			'a typed special letter still matches' => [['łódź'], ['Łódź Zoo']],
			'a typed ø still matches' => [['københavn'], ['København Zoo']],
			'a typed ß still matches' => [['straße'], ['Tierpark Straße']],
			'plain words as before' => [['safari'], ['Safari World', 'San Diego Zoo Safari Park']],
		];
	}

	/**
	 * A listener may search a column that is not folded; folding must not lose what it found before.
	 *
	 * @param string[] $words
	 * @param string[] $expected
	 */
	#[DataProvider('plainColumnSearches')]
	public function test_condition_on_a_plain_column(array $words, array $expected): void
	{
		$this->assertSame(
			$expected,
			\XF::db()->fetchAllColumn('SELECT name FROM hampel_mcn_test_names WHERE ' . WordMatch::condition('name', $words) . ' ORDER BY name')
		);
	}

	public function test_no_words_matches_nothing(): void
	{
		$this->assertSame([], $this->find([]));
	}

	public function test_order_puts_a_name_beginning_with_the_query_first_then_the_shorter(): void
	{
		$this->assertSame(
			[
				'Zoológico de Chapultepec',
				'Zoo, Aquarium and Botanic Garden',
				'Łódź Zoo',
				'København Zoo',
				'san-diego-zoo',
				'San Diego Zoo Safari Park',
				'KSU Insect Zoo ;Kansas State University Insect Zoo',
			],
			$this->find(['zoo'], 'zoo')
		);
	}
}
