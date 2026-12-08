<?php

namespace Hampel\MediaCategoryNav\ControllerPlugin;

use Hampel\MediaCategoryNav\Category\CategoryListData;
use Hampel\MediaCategoryNav\Category\CategoryMap;
use Hampel\MediaCategoryNav\Category\Threshold;
use XFMG\Entity\Category;

/**
 * Replaces getCategoryListData() on XFMG's two list plugins once the gallery has more categories
 * than the threshold. AbstractList itself cannot be extended, since XenForo extends the class name
 * that is resolved, so MediaList and AlbumList each use this.
 */
trait ShortCategoryList
{
	/**
	 * @param Category|null $category
	 *
	 * @return array<mixed>
	 */
	public function getCategoryListData(?Category $category = null)
	{
		if (!Threshold::applies())
		{
			$data = parent::getCategoryListData($category);

			return is_array($data) ? $data : [];
		}

		$options = \XF::options();
		$map = CategoryMap::load(\XF::visitor()->permission_combination_id);
		$data = new CategoryListData($map, (int) $options->hampelMcnListCap, (int) $options->hampelMcnChildrenPerPage);

		$childPage = $this->filter('category_page', 'uint');

		return $data->build($category, is_numeric($childPage) ? max(1, (int) $childPage) : 1);
	}
}
