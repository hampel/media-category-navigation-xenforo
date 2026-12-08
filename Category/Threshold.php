<?php

namespace Hampel\MediaCategoryNav\Category;

/**
 * Whether the gallery has enough categories for the add-on to replace XFMG's full tree. Every
 * category is counted, viewable or not, since counting the viewable ones would need the map the
 * threshold exists to avoid. Counted once a request.
 */
class Threshold
{
	/** @var int|null */
	protected static $count;

	public static function applies(): bool
	{
		$threshold = (int) \XF::options()->hampelMcnThreshold;

		return !$threshold || self::count() >= $threshold;
	}

	public static function count(): int
	{
		if (self::$count === null)
		{
			$count = \XF::db()->fetchOne('SELECT COUNT(*) FROM xf_mg_category');
			self::$count = is_numeric($count) ? (int) $count : 0;
		}

		return self::$count;
	}

	/**
	 * Forgets the count, for a test that changes the number of categories within one request.
	 */
	public static function reset(): void
	{
		self::$count = null;
	}
}
