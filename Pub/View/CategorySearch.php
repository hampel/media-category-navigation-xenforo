<?php

namespace Hampel\MediaCategoryNav\Pub\View;

use Hampel\MediaCategoryNav\Search\CategorySearch as Searcher;
use XF\Mvc\View;
use XFMG\Entity\Category;

/**
 * Answers in the shape XenForo's search auto-complete reads: results with an id, the text, a
 * description, and a type and URL among the extra parameters. The script escapes each value
 * itself, so they are given as plain text.
 */
class CategorySearch extends View
{
	/**
	 * @return array{results: list<array<string, mixed>>, q: string}
	 */
	public function renderJson(): array
	{
		$query = is_string($this->params['q'] ?? null) ? $this->params['q'] : '';
		$add = ($this->params['mode'] ?? '') === Searcher::MODE_ADD;
		$router = \XF::app()->router('public');

		$results = [];
		foreach ((array) ($this->params['results'] ?? []) AS $result)
		{
			if (!is_array($result) || !(($result['category'] ?? null) instanceof Category))
			{
				continue;
			}

			$category = $result['category'];
			$results[] = [
				'id' => 'xfmg_category-' . $category->category_id,
				'text' => (string) $category->title,
				'desc' => !empty($result['alias'])
					? \XF::phrase('hampel_mcn_found_as_x', ['name' => $result['name']])->render('raw')
					: '',
				'extraParams' => [
					'type' => self::path($category),
					'url' => $router->buildLink($add ? 'media/categories/add' : 'media/categories', $category),
				],
				'q' => $query,
			];
		}

		return ['results' => $results, 'q' => $query];
	}

	/**
	 * The titles of a category's parents, top first, or the word for a category when it has none,
	 * so two categories with one title can be told apart.
	 */
	public static function path(Category $category): string
	{
		$titles = [];
		foreach ((array) $category->breadcrumb_data AS $crumb)
		{
			if (is_array($crumb) && isset($crumb['title']) && is_string($crumb['title']))
			{
				$titles[] = $crumb['title'];
			}
		}

		return $titles ? implode(' › ', $titles) : \XF::phrase('category')->render('raw');
	}
}
