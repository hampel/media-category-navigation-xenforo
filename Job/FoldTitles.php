<?php

namespace Hampel\MediaCategoryNav\Job;

use Hampel\MediaCategoryNav\Search\FoldedTitles;
use XF\Job\AbstractRebuildJob;

/**
 * Sets every category's folded title from its title again: after a change to the folding, or if
 * titles were written without going through the category entity.
 */
class FoldTitles extends AbstractRebuildJob
{
	/** @var array{steps: int, start: int, batch: int} */
	protected $rebuildDefaultData = [
		'steps' => 0,
		'start' => 0,
		'batch' => 500,
	];

	/**
	 * @param int $start
	 * @param int $batch
	 *
	 * @return list<int>
	 */
	protected function getNextIds($start, $batch)
	{
		$db = $this->app->db();
		$ids = $db->fetchAllColumn($db->limit('
			SELECT category_id
			FROM xf_mg_category
			WHERE category_id > ?
			ORDER BY category_id
		', $batch), $start);

		$next = [];
		foreach ($ids AS $id)
		{
			$next[] = is_numeric($id) ? (int) $id : 0;
		}

		return $next;
	}

	/**
	 * @param int $id
	 *
	 * @return void
	 */
	protected function rebuildById($id)
	{
		FoldedTitles::rebuild([$id]);
	}

	/**
	 * @return \XF\Phrase
	 */
	protected function getStatusType()
	{
		return \XF::phrase('hampel_mcn_folded_titles');
	}
}
