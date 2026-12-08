<?php

namespace Hampel\MediaCategoryNav\XFMG\Pub\Controller;

use Hampel\MediaCategoryNav\Category\AddableCategories;
use Hampel\MediaCategoryNav\Category\CategoryListData;
use Hampel\MediaCategoryNav\Category\CategoryMap;
use Hampel\MediaCategoryNav\Category\Threshold;
use XF\Mvc\Reply\AbstractReply;
use XFMG\Entity\Album;

/**
 * Above the threshold, the add-media chooser offers the category search in place of the whole
 * category tree, and the side navigation the gallery index's short one.
 *
 * The parent is not called there, and that departs from the usual rule deliberately: it loads
 * and prints every category before anything could intervene, which is the cost this add-on
 * exists to remove. Below the threshold the parent runs as normal.
 */
class Media extends XFCP_Media
{
	/**
	 * @return AbstractReply
	 */
	public function actionAdd()
	{
		if (!Threshold::applies())
		{
			return parent::actionAdd();
		}

		/** @var \XFMG\XF\Entity\User $visitor */
		$visitor = \XF::visitor();
		if (!$visitor->canAddMedia())
		{
			return $this->noPermission();
		}

		$options = $this->options();
		$combinationId = (int) $visitor->permission_combination_id;
		$cap = (int) $options->hampelMcnListCap;

		$map = CategoryMap::load($combinationId);
		$listData = (new CategoryListData($map, $cap, (int) $options->hampelMcnChildrenPerPage))->build();
		$addable = new AddableCategories($map, $combinationId, (int) $visitor->user_id, $cap);

		// XFMG's own option, which this add-on's option hint does not type
		$allowPersonalAlbums = !empty($options['xfmgAllowPersonalAlbums']);
		$albums = $this->getAlbumRepo()->findAlbumsUserCanAddTo(null, $allowPersonalAlbums)->fetch();
		$albums = $albums->filter(function (Album $album)
		{
			return ($album->canView() && $album->canAddMedia());
		});

		$canAddToAlbums = ($albums->count() > 0);
		$canCreateAlbums = ($visitor->canCreateAlbum() && $allowPersonalAlbums);

		if (!$addable->any() && !$canAddToAlbums && !$canCreateAlbums)
		{
			return $this->noPermission();
		}

		$viewParams = $listData + [
			'hampelMcnAddAny' => $addable->any(),
			'hampelMcnAddCategories' => $addable->categories(),
			'canAddToAlbums' => $canAddToAlbums,
			'canCreateAlbums' => $canCreateAlbums,
		];

		return $this->view('XFMG:Media\Add', 'hampel_mcn_add_media_chooser', $viewParams);
	}
}
