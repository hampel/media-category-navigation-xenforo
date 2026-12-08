<?php

namespace Tests\Unit;

use Hampel\MediaCategoryNav\Search\WordMatch;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WordMatchWordsTest extends TestCase
{
	/**
	 * @return array<string, array{string, string[]}>
	 */
	public static function queries(): array
	{
		return [
			'single word' => ['Safari', ['safari']],
			'trimmed and split on any whitespace' => ["  zoo \t saf\n", ['zoo', 'saf']],
			'order kept, duplicates dropped' => ['Zoo park zoo', ['zoo', 'park']],
			'non-Latin lower-cased' => ['КИЇВ Zoológico', ['київ', 'zoológico']],
			'nothing' => ['   ', []],
		];
	}

	/**
	 * @param string[] $expected
	 */
	#[DataProvider('queries')]
	public function test_words(string $query, array $expected): void
	{
		$this->assertSame($expected, WordMatch::words($query));
	}
}
