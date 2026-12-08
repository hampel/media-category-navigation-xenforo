<?php

namespace Hampel\MediaCategoryNav\Category;

use XF\Mvc\Entity\ArrayCollection;
use XF\Tree;
use XFMG\Entity\Category;

/**
 * What XFMG's AbstractList::getCategoryListData() returns, built from a category map so that
 * entities are made only for the categories a page displays.
 *
 * The collections a page passes to its media and album queries - categories, descendents,
 * viewableCategories, albumCategories - hold the map's rows, keyed by id, not entities. XFMG reads
 * only their keys.
 *
 * @phpstan-type Extras array<int, array<string, int>>
 * @phpstan-type ListData array{
 *     category: Category|null,
 *     categories: ArrayCollection<\XF\Mvc\Entity\Entity>,
 *     descendents: ArrayCollection<\XF\Mvc\Entity\Entity>|array{},
 *     viewableCategories: ArrayCollection<\XF\Mvc\Entity\Entity>,
 *     albumCategories: ArrayCollection<\XF\Mvc\Entity\Entity>,
 *     hasAlbumCategories: int,
 *     categoryTree: Tree<Category>,
 *     categoryExtras: Extras,
 *     descendentTree: Tree<Category>|null,
 *     descendentExtras: Extras,
 *     primaryType: string,
 *     hampelMcnMore: list<array{parent: Category|null, count: int}>,
 *     hampelMcnChildPage: int,
 *     hampelMcnChildPerPage: int,
 *     hampelMcnChildTotal: int,
 *     hampelMcnSearch: bool
 * }
 */
class CategoryListData
{
	/** @var CategoryMap */
	protected $map;

	/** @var int */
	protected $listCap;

	/** @var int */
	protected $childrenPerPage;

	public function __construct(CategoryMap $map, int $listCap, int $childrenPerPage)
	{
		$this->map = $map;
		$this->listCap = max(1, $listCap);
		$this->childrenPerPage = max(1, $childrenPerPage);
	}

	/**
	 * @param int $childPage the page of the category's own list of subcategories
	 *
	 * @return ListData
	 */
	public function build(?Category $category = null, int $childPage = 1): array
	{
		$map = $this->map;
		$rows = $map->rows();
		$categoryId = $category ? (int) $category->category_id : 0;

		// the side navigation: the top level, the category's ancestors, its siblings and its
		// children, the long lists cut down to a run around the category
		$more = [];
		$navIds = $this->capped($map->childIds(0), $this->topLevelCurrent($categoryId), 0, $more);
		if ($categoryId)
		{
			$navIds = array_merge(
				$navIds,
				$map->ancestorIds($categoryId),
				$this->capped($map->siblingIds($categoryId), $categoryId, (int) $category->parent_category_id, $more),
				$this->capped($map->childIds($categoryId), 0, $categoryId, $more)
			);
		}
		$navIds = array_values(array_unique($navIds));

		// the category's own list of subcategories: one page of its direct children
		$childIds = $map->childIds($categoryId);
		$childTotal = count($childIds);
		$lastPage = max(1, (int) ceil($childTotal / $this->childrenPerPage));
		$childPage = max(1, min($childPage, $lastPage));
		$pageIds = $categoryId
			? array_slice($childIds, ($childPage - 1) * $this->childrenPerPage, $this->childrenPerPage)
			: [];

		$entities = $this->entities(array_merge($navIds, $pageIds));
		$categoryTree = new Tree($this->only($entities, $navIds), 'parent_category_id', 0);

		$viewable = array_filter($rows, function (array $row)
		{
			return $row['category_type'] === 'media' || $row['category_type'] === 'album';
		});
		$albums = array_filter($rows, function (array $row)
		{
			return $row['category_type'] === 'album';
		});

		if ($category)
		{
			$descendents = $map->rowsFor($map->descendantIds($categoryId));
			$descendentTree = new Tree($this->only($entities, $pageIds), 'parent_category_id', $categoryId);
			$descendentExtras = $map->extras($pageIds);
			$primaryType = $this->primaryType($descendents);
		}
		else
		{
			$descendents = [];
			$descendentTree = null;
			$descendentExtras = [];
			$primaryType = 'media';
		}

		return [
			'category' => $category,
			'categories' => $this->rowCollection($rows),
			'descendents' => $category ? $this->rowCollection($descendents) : [],
			'viewableCategories' => $this->rowCollection($viewable),
			'albumCategories' => $this->rowCollection($albums),
			'hasAlbumCategories' => count($albums),

			'categoryTree' => $categoryTree,
			'categoryExtras' => $map->extras($navIds),

			'descendentTree' => $descendentTree,
			'descendentExtras' => $descendentExtras,
			'primaryType' => $primaryType,

			'hampelMcnMore' => $this->moreRows($more, $entities),
			'hampelMcnChildPage' => $childPage,
			'hampelMcnChildPerPage' => $this->childrenPerPage,
			'hampelMcnChildTotal' => $category ? $childTotal : 0,
			'hampelMcnSearch' => true,
		];
	}

	/**
	 * The top-level category the current one is under, or itself, so the top of the navigation is
	 * cut down around it.
	 */
	protected function topLevelCurrent(int $categoryId): int
	{
		if (!$categoryId)
		{
			return 0;
		}

		$ancestors = $this->map->ancestorIds($categoryId);

		return $ancestors ? $ancestors[0] : $categoryId;
	}

	/**
	 * @param int[] $ids
	 * @param array<int, int> $more how many were left out, by the id of their parent
	 *
	 * @return int[]
	 */
	protected function capped(array $ids, int $current, int $parentId, array &$more): array
	{
		$shown = CategoryMap::window($ids, $this->listCap, $current);
		if (count($shown) < count($ids))
		{
			$more[$parentId] = count($ids) - count($shown);
		}

		return $shown;
	}

	/**
	 * @param array<int, int> $more
	 * @param array<int, Category> $entities
	 *
	 * @return list<array{parent: Category|null, count: int}>
	 */
	protected function moreRows(array $more, array $entities): array
	{
		$rows = [];
		foreach ($more AS $parentId => $count)
		{
			$rows[] = ['parent' => $entities[$parentId] ?? null, 'count' => $count];
		}

		return $rows;
	}

	/**
	 * @param array<int, array<string, int|string>> $descendents
	 */
	protected function primaryType(array $descendents): string
	{
		// as stock: a list of albums where the descendants hold albums and no media
		$counts = array_count_values(array_column($descendents, 'category_type'));

		return isset($counts['album']) && !isset($counts['media']) ? 'album' : 'media';
	}

	/**
	 * @param int[] $ids
	 *
	 * @return array<int, Category> by id, in lft order
	 */
	protected function entities(array $ids): array
	{
		if (!$ids)
		{
			return [];
		}

		$entities = [];
		foreach (\XF::finder('XFMG:Category')->whereIds(array_unique($ids))->order('lft')->fetch() AS $id => $entity)
		{
			$entities[(int) $id] = $entity;
		}

		return $entities;
	}

	/**
	 * A collection of map rows where XFMG passes one of entities. Every reader in XFMG 2.3 takes
	 * only its keys; DESIGN.md records that an add-on reading entity properties from one breaks.
	 *
	 * @param array<int, array<string, int|string>> $rows
	 *
	 * @return ArrayCollection<\XF\Mvc\Entity\Entity>
	 */
	protected function rowCollection(array $rows): ArrayCollection
	{
		// @phpstan-ignore argument.type (rows, not entities, by design)
		return new ArrayCollection($rows);
	}

	/**
	 * @param array<int, Category> $entities
	 * @param int[] $ids
	 *
	 * @return ArrayCollection<Category>
	 */
	protected function only(array $entities, array $ids): ArrayCollection
	{
		return new ArrayCollection(array_intersect_key($entities, array_flip($ids)));
	}
}
