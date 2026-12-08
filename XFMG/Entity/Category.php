<?php

namespace Hampel\MediaCategoryNav\XFMG\Entity;

use Hampel\MediaCategoryNav\Search\FoldedTitles;
use Hampel\MediaCategoryNav\Search\WordMatch;
use XF\Mvc\Entity\Structure;

/**
 * Keeps the folded title in step with the title.
 *
 * @property string $hampel_mcn_title_folded
 */
class Category extends XFCP_Category
{
	/**
	 * @return void
	 */
	protected function _preSave()
	{
		parent::_preSave();

		if ($this->isInsert() || $this->isChanged('title'))
		{
			$this->set(FoldedTitles::COLUMN, WordMatch::fold((string) $this->title));
		}
	}

	/**
	 * @return Structure
	 */
	public static function getStructure(Structure $structure)
	{
		$structure = parent::getStructure($structure);

		$structure->columns[FoldedTitles::COLUMN] = ['type' => self::STR, 'maxLength' => 200, 'default' => ''];

		return $structure;
	}
}
