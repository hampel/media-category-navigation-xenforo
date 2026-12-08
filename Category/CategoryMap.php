<?php

namespace Hampel\MediaCategoryNav\Category;

/**
 * Every media gallery category one permission combination may view, read in one query as plain
 * rows, with no entities. What a gallery page needs besides the categories it displays comes from
 * here: the viewable ids, the descendants of a category, and counts rolled up a parent's subtree.
 *
 * Rows are in nested-set order, so a category's children are in display order and its
 * descendants follow it without a gap.
 */
class CategoryMap
{
	/** @var array<int, array<string, int|string>> viewable rows by id, in lft order */
	protected $rows;

	/** @var array<int, int[]> viewable child ids by parent id, in display order */
	protected $children = [];

	/** @var array<int, array<string, int>> counts rolled up over each category's viewable subtree */
	protected $extras = [];

	/** @var int every category, viewable or not */
	protected $total;

	/**
	 * @param array<int, array<string, int|string>> $rows viewable rows by id, in lft order
	 * @param int $total every category, viewable or not
	 */
	public function __construct(array $rows, int $total)
	{
		$this->rows = $rows;
		$this->total = $total;

		foreach ($rows AS $id => $row)
		{
			$this->children[self::int($row['parent_category_id'])][] = $id;
			$this->extras[$id] = [
				'media_count' => self::int($row['media_count']),
				'album_count' => self::int($row['album_count']),
				'comment_count' => self::int($row['comment_count']),
				'childCount' => 0,
			];
		}

		// children come after their parent in lft order, so in reverse each is complete before
		// it is added to its parent, as XFMG's Category::mergeCategoryListExtras() adds them
		foreach (array_reverse(array_keys($rows)) AS $id)
		{
			$parentId = (int) $rows[$id]['parent_category_id'];
			if (!isset($this->extras[$parentId]))
			{
				continue;
			}

			$child = $this->extras[$id];
			$this->extras[$parentId]['media_count'] += $child['media_count'];
			$this->extras[$parentId]['album_count'] += $child['album_count'];
			$this->extras[$parentId]['comment_count'] += $child['comment_count'];
			$this->extras[$parentId]['childCount'] += 1 + $child['childCount'];
		}
	}

	/**
	 * The map for a permission combination. Each category's permissions are handed to XenForo's
	 * permission cache on the way, so an entity made later for a displayed category asks the
	 * database nothing more.
	 */
	public static function load(int $permissionCombinationId): self
	{
		$db = \XF::db();
		$result = $db->fetchAll('
			SELECT category.category_id, category.parent_category_id, category.lft, category.rgt,
				category.depth, category.category_type, category.media_count, category.album_count,
				category.comment_count, permission.cache_value
			FROM xf_mg_category AS category
			LEFT JOIN xf_permission_cache_content AS permission
				ON (permission.permission_combination_id = ?
					AND permission.content_type = \'xfmg_category\'
					AND permission.content_id = category.category_id)
			ORDER BY category.lft
		', $permissionCombinationId);

		$rows = [];
		$permissions = [];
		$total = 0;
		foreach ($result AS $row)
		{
			$total++;
			$id = self::int($row['category_id']);
			$cache = is_string($row['cache_value']) ? json_decode($row['cache_value'], true) : null;
			if (!is_array($cache))
			{
				continue;
			}

			$permissions[$id] = $cache;
			if (!empty($cache['view']))
			{
				$rows[$id] = [
					'category_id' => $id,
					'parent_category_id' => self::int($row['parent_category_id']),
					'lft' => self::int($row['lft']),
					'rgt' => self::int($row['rgt']),
					'depth' => self::int($row['depth']),
					'category_type' => is_string($row['category_type']) ? $row['category_type'] : '',
					'media_count' => self::int($row['media_count']),
					'album_count' => self::int($row['album_count']),
					'comment_count' => self::int($row['comment_count']),
				];
			}
		}

		\XF::permissionCache()->bulkSetContentPerms($permissionCombinationId, 'xfmg_category', $permissions);

		return new self($rows, $total);
	}

	/**
	 * @param mixed $value a column as the database returns it
	 */
	protected static function int($value): int
	{
		return is_numeric($value) ? (int) $value : 0;
	}

	/** Every category, viewable or not. */
	public function total(): int
	{
		return $this->total;
	}

	public function has(int $id): bool
	{
		return isset($this->rows[$id]);
	}

	/**
	 * @return array<int, array<string, int|string>> viewable rows by id, in lft order
	 */
	public function rows(): array
	{
		return $this->rows;
	}

	/**
	 * @param int[] $ids
	 *
	 * @return array<int, array<string, int|string>> those rows that are viewable, by id
	 */
	public function rowsFor(array $ids): array
	{
		return array_intersect_key($this->rows, array_flip($ids));
	}

	/**
	 * @return int[] viewable children of a category, or the top level for 0, in display order
	 */
	public function childIds(int $parentId): array
	{
		return $this->children[$parentId] ?? [];
	}

	/**
	 * @return int[] the viewable siblings of a category, itself included, in display order
	 */
	public function siblingIds(int $id): array
	{
		return isset($this->rows[$id]) ? $this->childIds((int) $this->rows[$id]['parent_category_id']) : [];
	}

	/**
	 * @return int[] a category's ancestors, from the top level down
	 */
	public function ancestorIds(int $id): array
	{
		$ancestors = [];
		$parentId = isset($this->rows[$id]) ? (int) $this->rows[$id]['parent_category_id'] : 0;
		while ($parentId && isset($this->rows[$parentId]))
		{
			array_unshift($ancestors, $parentId);
			$parentId = (int) $this->rows[$parentId]['parent_category_id'];
		}

		return $ancestors;
	}

	/**
	 * @return int[] every viewable category below one, at any depth, in lft order
	 */
	public function descendantIds(int $id): array
	{
		if (!isset($this->rows[$id]))
		{
			return [];
		}

		$lft = (int) $this->rows[$id]['lft'];
		$rgt = (int) $this->rows[$id]['rgt'];
		$ids = [];
		foreach ($this->rows AS $rowId => $row)
		{
			if ($row['lft'] > $lft && $row['rgt'] < $rgt)
			{
				$ids[] = $rowId;
			}
		}

		return $ids;
	}

	/**
	 * Counts as XFMG's getCategoryListExtras() gives them: media, albums and comments summed over
	 * the category's viewable subtree, and the number of viewable categories below it.
	 *
	 * @param int[] $ids
	 *
	 * @return array<int, array<string, int>>
	 */
	public function extras(array $ids): array
	{
		return array_intersect_key($this->extras, array_flip($ids));
	}

	/**
	 * At most $cap of the ids, as a run that includes $current where it is one of them.
	 *
	 * @param int[] $ids
	 *
	 * @return int[]
	 */
	public static function window(array $ids, int $cap, int $current = 0): array
	{
		$count = count($ids);
		if ($count <= $cap)
		{
			return $ids;
		}

		$position = $current ? array_search($current, $ids, true) : false;
		$start = $position === false ? 0 : max(0, min((int) $position - intdiv($cap, 2), $count - $cap));

		return array_slice($ids, $start, $cap);
	}
}
