<?php

namespace Hampel\MediaCategoryNav\ControllerPlugin;

use Hampel\MediaCategoryNav\Category\CategoryListData;
use Hampel\MediaCategoryNav\Category\CategoryMap;
use XFMG\Entity\Category;

/**
 * Replaces getCategoryListData() on XFMG's two list plugins once the gallery has more categories
 * than the threshold. AbstractList itself cannot be extended, since XenForo extends the class name
 * that is resolved, so MediaList and AlbumList each use this.
 */
trait ShortCategoryList
{
	/** @var int|null categories in the gallery, counted once a request */
	protected static $hampelMcnCategoryCount;

	/**
	 * @param Category|null $category
	 *
	 * @return array<mixed>
	 */
	public function getCategoryListData(?Category $category = null)
	{
		$options = \XF::options();
		$threshold = (int) $options->hampelMcnThreshold;
		if ($threshold && self::hampelMcnCategoryCount() < $threshold)
		{
			$data = parent::getCategoryListData($category);

			return is_array($data) ? $data : [];
		}

		$map = CategoryMap::load(\XF::visitor()->permission_combination_id);
		$data = new CategoryListData($map, (int) $options->hampelMcnListCap, (int) $options->hampelMcnChildrenPerPage);

		$childPage = $this->filter('category_page', 'uint');

		return $data->build($category, is_numeric($childPage) ? max(1, (int) $childPage) : 1);
	}

	protected static function hampelMcnCategoryCount(): int
	{
		if (self::$hampelMcnCategoryCount === null)
		{
			$count = \XF::db()->fetchOne('SELECT COUNT(*) FROM xf_mg_category');
			self::$hampelMcnCategoryCount = is_numeric($count) ? (int) $count : 0;
		}

		return self::$hampelMcnCategoryCount;
	}
}
