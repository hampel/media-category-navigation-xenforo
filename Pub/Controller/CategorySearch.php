<?php

namespace Hampel\MediaCategoryNav\Pub\Controller;

use Hampel\MediaCategoryNav\Search\CategorySearch as Searcher;
use XF\Mvc\Reply\AbstractReply;
use XFMG\Pub\Controller\AbstractController;

/**
 * media/category-search: the type-ahead's endpoint, which XenForo's search auto-complete posts the
 * form to and reads as JSON, and a page of results for a visitor who submits the form instead.
 *
 * Extends XFMG's own controller base, so a visitor who may not view the gallery is refused here
 * exactly as on its other pages.
 */
class CategorySearch extends AbstractController
{
	public function actionIndex(): AbstractReply
	{
		$query = trim((string) $this->filter('q', 'str'));
		$mode = $this->filter('mode', 'str') === Searcher::MODE_ADD ? Searcher::MODE_ADD : Searcher::MODE_VIEW;

		$visitor = \XF::visitor();
		$results = [];
		if ($mode === Searcher::MODE_VIEW || $visitor->user_id)
		{
			$searcher = new Searcher(
				(int) $visitor->permission_combination_id,
				(int) $this->options()->hampelMcnSearchResults
			);
			$results = $searcher->search($query, $mode);
		}

		$viewParams = [
			'q' => $query,
			'mode' => $mode,
			'results' => $results,
			'searched' => mb_strlen($query) >= Searcher::MIN_LENGTH,
		];

		return $this->view('Hampel\MediaCategoryNav:CategorySearch', 'hampel_mcn_category_search', $viewParams);
	}

	/**
	 * @param array<mixed> $activities
	 *
	 * @return \XF\Phrase
	 */
	public static function getActivityDetails(array $activities)
	{
		return \XF::phrase('searching');
	}
}
