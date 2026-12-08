<?php

namespace Hampel\MediaCategoryNav\Search;

/**
 * Matches search words against the start of words in a name, in SQL, so that the column's
 * collation decides what counts as equal.
 *
 * Part of the public contract of the hampel_media_category_search_terms code event: a listener
 * uses condition() and order() to find and order its names exactly as category titles are.
 */
class WordMatch
{
	/**
	 * Characters after which a word is taken to start, besides the start of the name.
	 */
	const SEPARATORS = [' ', '-', '(', '/', '.', ',', ';', "'", "\u{2019}", '"'];

	/**
	 * Lower-case letters that utf8mb4_general_ci treats as letters of their own rather than as a
	 * base letter with an accent, mapped to the plain letters a visitor without them would type.
	 * Accents that decompose (é, ü, ç) and case are left to the collation.
	 */
	const FOLD = [
		'ø' => 'o', 'æ' => 'ae', 'œ' => 'oe', 'ł' => 'l', 'ŀ' => 'l', 'đ' => 'd', 'ð' => 'd',
		'þ' => 'th', 'ß' => 'ss', 'ħ' => 'h', 'ŧ' => 't', 'ŋ' => 'n', 'ĳ' => 'ij', 'ƒ' => 'f',
		'ǥ' => 'g', 'ɨ' => 'i',
	];

	/**
	 * The text as a stored folded column should hold it: lower-cased, with the letters in FOLD
	 * replaced. Search such a column and a word typed without those letters still finds the name.
	 */
	public static function fold(string $text): string
	{
		return strtr(mb_strtolower($text), self::FOLD);
	}

	/**
	 * A SQL expression giving the same result as fold() for a column, for searching names that are
	 * not stored folded. It costs a little on every row, so suits thousands of names, not millions.
	 *
	 * @param string $column written into the SQL as given: a column name from code, never input
	 */
	public static function foldSql(string $column): string
	{
		$db = \XF::db();
		$sql = "LOWER({$column})";
		foreach (self::FOLD AS $from => $to)
		{
			$sql = "REPLACE({$sql}, " . $db->quote($from) . ', ' . $db->quote($to) . ')';
		}

		return $sql;
	}

	/**
	 * Splits a query into lower-cased words, in order, without duplicates.
	 *
	 * @return string[]
	 */
	public static function words(string $query): array
	{
		$parts = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY);
		if (!$parts)
		{
			return [];
		}

		return array_values(array_unique(array_map('mb_strtolower', $parts)));
	}

	/**
	 * A WHERE fragment requiring every word to start a word in the column. Each word matches as
	 * typed or folded, so a column of fold() output, or foldSql() of a column, is found by a word
	 * typed without the letters in FOLD, and a plain column still matches as before. With no words
	 * it matches nothing.
	 *
	 * @param string $column written into the SQL as given: a column or foldSql(), never input
	 * @param string[] $words
	 */
	public static function condition(string $column, array $words): string
	{
		$db = \XF::db();
		$required = [];

		foreach ($words AS $word)
		{
			$word = (string) $word;
			if ($word === '')
			{
				continue;
			}

			$any = [];
			foreach (self::variants($word) AS $variant)
			{
				$escaped = $db->escapeLike($variant);
				$any[] = $column . ' LIKE ' . $db->quote($escaped . '%');
				foreach (self::SEPARATORS AS $separator)
				{
					$any[] = $column . ' LIKE ' . $db->quote('%' . $separator . $escaped . '%');
				}
			}

			$required[] = '(' . implode(' OR ', $any) . ')';
		}

		return $required ? implode(' AND ', $required) : '0';
	}

	/**
	 * An ORDER BY fragment: names beginning with the query first, then the shorter name, then
	 * alphabetically. The query matches as typed or folded, as for condition().
	 *
	 * @param string $column written into the SQL as given: a column or foldSql(), never input
	 */
	public static function order(string $column, string $query): string
	{
		$db = \XF::db();
		$begins = [];
		foreach (self::variants(trim($query)) AS $variant)
		{
			$begins[] = "{$column} LIKE " . $db->quote($db->escapeLike($variant) . '%');
		}

		return 'CASE WHEN ' . implode(' OR ', $begins) . " THEN 0 ELSE 1 END, CHAR_LENGTH({$column}), {$column}";
	}

	/**
	 * The word as typed, lower-cased, and folded, when the two differ: the first matches a column
	 * that is not folded, the second a folded one.
	 *
	 * @return string[]
	 */
	protected static function variants(string $word): array
	{
		return array_values(array_unique([mb_strtolower($word), self::fold($word)]));
	}
}
