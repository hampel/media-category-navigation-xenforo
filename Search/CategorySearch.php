<?php

namespace Hampel\MediaCategoryNav\Search;

use XFMG\Entity\Category;

/**
 * Finds the categories a visitor may view, or add media to, whose title or another name for them
 * starts a word with each word of a query. Titles are matched in SQL on the folded title column;
 * other names come from listeners to the hampel_media_category_search_terms event. The two are
 * ranked together, and each category is shown once.
 *
 * @phpstan-type Result array{category: Category, name: string, alias: bool}
 */
class CategorySearch
{
	const EVENT = 'hampel_media_category_search_terms';

	const MODE_VIEW = 'view';
	const MODE_ADD = 'add';

	/** The shortest query searched, in characters. */
	const MIN_LENGTH = 2;

	/** Batches of title matches read before giving up on filling the limit with permitted ones. */
	const MAX_BATCHES = 10;

	/** @var int */
	protected $permissionCombinationId;

	/** @var int */
	protected $limit;

	/** @var array<int, array<mixed>> permissions read on the way, by category id */
	protected $permissions = [];

	public function __construct(int $permissionCombinationId, int $limit)
	{
		$this->permissionCombinationId = $permissionCombinationId;
		$this->limit = max(1, $limit);
	}

	/**
	 * @return list<Result> best first, at most the limit
	 */
	public function search(string $query, string $mode = self::MODE_VIEW): array
	{
		$query = trim($query);
		$words = WordMatch::words($query);
		if (!$words || mb_strlen($query) < self::MIN_LENGTH)
		{
			return [];
		}

		$add = ($mode === self::MODE_ADD);

		$candidates = [];
		foreach ($this->titleMatches($query, $words, $add) AS $id => $title)
		{
			$candidates[$id] = ['name' => $title, 'alias' => false];
		}

		foreach ($this->listenerMatches($query, $words, $add, array_keys($candidates)) AS $id => $name)
		{
			$candidates[$id] = ['name' => $name, 'alias' => true];
		}

		\XF::permissionCache()->bulkSetContentPerms(
			$this->permissionCombinationId, 'xfmg_category', $this->permissions
		);

		$ranked = self::rank($candidates, $query);

		return $this->results($ranked, $add);
	}

	/**
	 * Titles matching every word, in ranking order, kept only where the visitor has the permission.
	 *
	 * @param string[] $words
	 *
	 * @return array<int, string> title by category id
	 */
	protected function titleMatches(string $query, array $words, bool $add): array
	{
		$db = \XF::db();
		$column = 'category.' . FoldedTitles::COLUMN;
		$batch = $this->limit * 3;

		$sql = '
			SELECT category.category_id, category.title, permission.cache_value
			FROM xf_mg_category AS category
			LEFT JOIN xf_permission_cache_content AS permission
				ON (permission.permission_combination_id = ' . $db->quote($this->permissionCombinationId) . '
					AND permission.content_type = \'xfmg_category\'
					AND permission.content_id = category.category_id)
			WHERE ' . WordMatch::condition($column, $words)
			. ($add ? ' AND category.category_type <> \'container\'' : '') . '
			ORDER BY ' . WordMatch::order($column, $query) . ', category.category_id';

		$matches = [];
		for ($i = 0; $i < self::MAX_BATCHES; $i++)
		{
			$rows = $db->fetchAll($db->limit($sql, $batch, $i * $batch));
			foreach ($rows AS $row)
			{
				$id = is_numeric($row['category_id']) ? (int) $row['category_id'] : 0;
				if ($id && $this->permitted($id, $row['cache_value'], $add))
				{
					$matches[$id] = is_string($row['title']) ? $row['title'] : '';
					if (count($matches) >= $this->limit)
					{
						return $matches;
					}
				}
			}

			if (count($rows) < $batch)
			{
				break;
			}
		}

		return $matches;
	}

	/**
	 * Other names for categories, from the add-ons that answer the event, for categories the title
	 * search did not already find, kept only where the visitor has the permission.
	 *
	 * @param string[] $words
	 * @param int[] $exclude
	 *
	 * @return array<int, string> matched name by category id
	 */
	protected function listenerMatches(string $query, array $words, bool $add, array $exclude): array
	{
		$matches = [];
		\XF::fire(self::EVENT, [$query, $words, $this->limit, &$matches]);
		/** @var array<mixed, mixed> $matches whatever the listeners put there */

		$names = [];
		foreach ($matches AS $id => $name)
		{
			if (is_int($id) && $id > 0 && is_string($name) && trim($name) !== '')
			{
				$names[$id] = trim($name);
			}
			if (count($names) >= $this->limit)
			{
				break;
			}
		}

		$names = array_diff_key($names, array_flip($exclude));
		if (!$names)
		{
			return [];
		}

		$db = \XF::db();
		$rows = $db->fetchAll('
			SELECT category.category_id, category.category_type, permission.cache_value
			FROM xf_mg_category AS category
			LEFT JOIN xf_permission_cache_content AS permission
				ON (permission.permission_combination_id = ?
					AND permission.content_type = \'xfmg_category\'
					AND permission.content_id = category.category_id)
			WHERE category.category_id IN (' . $db->quote(array_keys($names)) . ')
		', $this->permissionCombinationId);

		$found = [];
		foreach ($rows AS $row)
		{
			$id = is_numeric($row['category_id']) ? (int) $row['category_id'] : 0;
			if (!isset($names[$id]) || ($add && $row['category_type'] === 'container'))
			{
				continue;
			}
			if ($this->permitted($id, $row['cache_value'], $add))
			{
				$found[$id] = $names[$id];
			}
		}

		return $found;
	}

	/**
	 * @param mixed $cacheValue the permission cache row's value as the database returns it
	 */
	protected function permitted(int $id, $cacheValue, bool $add): bool
	{
		$permissions = is_string($cacheValue) ? json_decode($cacheValue, true) : null;
		if (!is_array($permissions))
		{
			return false;
		}

		$this->permissions[$id] = $permissions;

		return !empty($permissions['view']) && (!$add || !empty($permissions['add']));
	}

	/**
	 * Names that begin with the query first, then the shorter name, then alphabetically, all by
	 * their folded forms; the category id breaks a tie, so the order is stable.
	 *
	 * @param array<int, array{name: string, alias: bool}> $candidates
	 *
	 * @return array<int, array{name: string, alias: bool}>
	 */
	public static function rank(array $candidates, string $query): array
	{
		$query = trim($query);
		$prefixes = array_unique([mb_strtolower($query), WordMatch::fold($query)]);

		$keys = [];
		foreach ($candidates AS $id => $candidate)
		{
			$folded = WordMatch::fold($candidate['name']);
			$lower = mb_strtolower($candidate['name']);
			$begins = 1;
			foreach ($prefixes AS $prefix)
			{
				if (strpos($folded, $prefix) === 0 || strpos($lower, $prefix) === 0)
				{
					$begins = 0;
					break;
				}
			}
			$keys[$id] = [$begins, mb_strlen($folded), $folded, $id];
		}

		uksort($candidates, function ($a, $b) use ($keys)
		{
			return $keys[$a] <=> $keys[$b];
		});

		return $candidates;
	}

	/**
	 * Loads the ranked categories and keeps those the visitor may view, or add media to, as the
	 * entity decides, up to the limit.
	 *
	 * @param array<int, array{name: string, alias: bool}> $ranked
	 *
	 * @return list<Result>
	 */
	protected function results(array $ranked, bool $add): array
	{
		if (!$ranked)
		{
			return [];
		}

		$categories = \XF::em()->findByIds('XFMG:Category', array_keys($ranked));

		$results = [];
		foreach ($ranked AS $id => $candidate)
		{
			$category = $categories[$id] ?? null;
			if (!($category instanceof Category))
			{
				continue;
			}
			if (!$category->canView() || ($add && !$category->canAddMedia()))
			{
				continue;
			}

			$results[] = ['category' => $category, 'name' => $candidate['name'], 'alias' => $candidate['alias']];
			if (count($results) >= $this->limit)
			{
				break;
			}
		}

		return $results;
	}
}
