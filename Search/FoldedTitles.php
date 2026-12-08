<?php

namespace Hampel\MediaCategoryNav\Search;

/**
 * The column on xf_mg_category that holds each title as WordMatch::fold() gives it, so a search
 * is found by a word typed without the letters the collation leaves alone.
 */
class FoldedTitles
{
	const COLUMN = 'hampel_mcn_title_folded';

	/**
	 * Sets the column from the title for the categories given, or every category when none are.
	 *
	 * @param int[]|null $ids
	 */
	public static function rebuild(?array $ids = null): int
	{
		$db = \XF::db();
		if ($ids === null)
		{
			$rows = $db->fetchPairs('SELECT category_id, title FROM xf_mg_category');
		}
		else if (!$ids)
		{
			return 0;
		}
		else
		{
			$rows = $db->fetchPairs(
				'SELECT category_id, title FROM xf_mg_category WHERE category_id IN (' . $db->quote($ids) . ')'
			);
		}

		foreach ($rows AS $id => $title)
		{
			$db->update(
				'xf_mg_category',
				[self::COLUMN => WordMatch::fold(is_string($title) ? $title : '')],
				'category_id = ?',
				$id
			);
		}

		return count($rows);
	}

	public static function rebuildAll(): int
	{
		return self::rebuild();
	}
}
