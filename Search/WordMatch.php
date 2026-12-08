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
	 * A WHERE fragment requiring every word to start a word in the column. With no words it
	 * matches nothing.
	 *
	 * @param string $column written into the SQL as given: a column name from code, never input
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

			$escaped = $db->escapeLike($word);
			$any = [$column . ' LIKE ' . $db->quote($escaped . '%')];
			foreach (self::SEPARATORS AS $separator)
			{
				$any[] = $column . ' LIKE ' . $db->quote('%' . $separator . $escaped . '%');
			}

			$required[] = '(' . implode(' OR ', $any) . ')';
		}

		return $required ? implode(' AND ', $required) : '0';
	}

	/**
	 * An ORDER BY fragment: names beginning with the query first, then the shorter name, then
	 * alphabetically.
	 *
	 * @param string $column written into the SQL as given: a column name from code, never input
	 */
	public static function order(string $column, string $query): string
	{
		$db = \XF::db();
		$prefix = $db->quote($db->escapeLike(trim($query)) . '%');

		return "CASE WHEN {$column} LIKE {$prefix} THEN 0 ELSE 1 END, CHAR_LENGTH({$column}), {$column}";
	}
}
