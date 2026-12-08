<?php

namespace Tests\Feature;

use Hampel\MediaCategoryNav\Search\WordMatch;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Runs the SQL against the forum's database, on a temporary table whose column has the collation of
 * xf_mg_category.title, so the folding is what a title search gets. A derived table of literals
 * would not do: a literal takes the connection's collation, which can fold more than the column's.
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
				name VARCHAR(100) CHARACTER SET utf8mb4 COLLATE {$collation} NOT NULL
			)
		");
		foreach (self::NAMES AS $name)
		{
			$db->insert('hampel_mcn_test_names', ['name' => $name]);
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
			. ' WHERE ' . WordMatch::condition('name', $words)
			. ' ORDER BY ' . ($query !== null ? WordMatch::order('name', $query) : 'name');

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
			'after a comma' => [['aquarium'], ['Zoo, Aquarium and Botanic Garden']],
			'after a semicolon with no space' => [['kansas'], ['KSU Insect Zoo ;Kansas State University Insect Zoo']],
			'after a parenthesis' => [['berlin'], ['Tierpark (Berlin)']],
			'a decomposing accent folds' => [['zoologico'], ['Zoológico de Chapultepec']],
			'ø does not fold to o' => [['kobenhavn'], []],
			'ø matches itself' => [['københavn'], ['København Zoo']],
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
				'København Zoo',
				'san-diego-zoo',
				'San Diego Zoo Safari Park',
				'KSU Insect Zoo ;Kansas State University Insect Zoo',
			],
			$this->find(['zoo'], 'zoo')
		);
	}
}
