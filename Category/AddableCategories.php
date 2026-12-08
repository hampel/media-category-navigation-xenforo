<?php

namespace Hampel\MediaCategoryNav\Category;

use XFMG\Entity\Category;

/**
 * Which categories a visitor may add media to, worked out from the map and the permission cache
 * it has already filled, loading as few categories as the answer needs. Stock XFMG decides this by
 * building and filtering the whole tree.
 */
class AddableCategories
{
	/** @var bool */
	protected $any = false;

	/** @var list<Category>|null every addable category, or null when there are more than the cap */
	protected $categories;

	/** @var int candidates by permission, before the entity's own checks */
	protected $candidates = 0;

	/**
	 * @param int $cap the most categories to list; past it, only whether there is any is answered
	 */
	public function __construct(CategoryMap $map, int $permissionCombinationId, int $userId, int $cap)
	{
		if (!$userId)
		{
			$this->categories = [];

			return;
		}

		$permissions = \XF::permissionCache();
		$ids = [];
		foreach ($map->rows() AS $id => $row)
		{
			if ($row['category_type'] === 'container')
			{
				continue;
			}

			$perms = $permissions->getContentPerms($permissionCombinationId, 'xfmg_category', $id);
			if (is_array($perms) && !empty($perms['add']))
			{
				$ids[] = $id;
			}
		}
		$this->candidates = count($ids);

		$cap = max(1, $cap);
		if (count($ids) <= $cap)
		{
			$this->categories = $this->load($ids);
			$this->any = (bool) $this->categories;

			return;
		}

		// album categories need album permissions and media categories an allowed type, so the
		// first few candidates may not pass; a batch at a time, stopping at the first that does
		foreach (array_chunk($ids, $cap) AS $chunk)
		{
			if ($this->load($chunk))
			{
				$this->any = true;

				break;
			}
		}
	}

	/**
	 * @param int[] $ids
	 *
	 * @return list<Category> in the order given, those the visitor may add media to
	 */
	protected function load(array $ids): array
	{
		if (!$ids)
		{
			return [];
		}

		$entities = \XF::em()->findByIds('XFMG:Category', $ids);
		$addable = [];
		foreach ($ids AS $id)
		{
			$category = $entities[$id] ?? null;
			if ($category instanceof Category && $category->canAddMedia())
			{
				$addable[] = $category;
			}
		}

		return $addable;
	}

	public function any(): bool
	{
		return $this->any;
	}

	/**
	 * @return list<Category>|null every addable category in display order, or null when there
	 *     are too many to list and the search is the way to choose
	 */
	public function categories(): ?array
	{
		return $this->categories;
	}

	public function candidates(): int
	{
		return $this->candidates;
	}
}
