<?php

namespace Tests\Feature;

use Hampel\MediaCategoryNav\Category\CategoryListData;
use Hampel\MediaCategoryNav\Category\CategoryMap;
use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;
use XF\Entity\UserGroup;
use XF\Mvc\Entity\ArrayCollection;
use XF\Service\UpdatePermissionsService;
use XF\Tree;
use XFMG\Entity\Category;
use XFMG\Repository\Category as CategoryRepository;

/**
 * @phpstan-import-type ListData from CategoryListData
 * @phpstan-import-type Extras from CategoryListData
 *
 * Builds a small tree on the forum's own tables, inside a transaction, and holds the add-on's
 * category list data to what stock XFMG computes for the same visitor: the same viewable ids, the
 * same descendants and primary type, and the same rolled-up counts for each category displayed.
 */
class CategoryListDataTest extends TestCase
{
	use UsesDatabaseTransactions;

	/**
	 * XFMG too: its extension of XF\Entity\User answers the category permission checks stock
	 * makes. It is a requirement of this add-on, so this loads nothing a forum would not have.
	 *
	 * @var string[]
	 */
	protected $addonsToLoad = ['XFMG', 'Hampel/MediaCategoryNav'];

	/** @var array<string, Category> */
	protected $made = [];

	protected function setUp(): void
	{
		parent::setUp();

		$region = $this->category('Region', 'container', 0);
		$this->placeInTree();
		$country = $this->category('Country', 'container', (int) $region->category_id);
		$hidden = $this->category('Hidden country', 'container', (int) $region->category_id);
		$albums = $this->category('Albums', 'album', (int) $region->category_id);
		$this->placeInTree();
		for ($i = 1; $i <= 7; $i++)
		{
			$this->category("Zoo {$i}", 'media', (int) $country->category_id, $i);
		}
		$this->category('Hidden zoo', 'media', (int) $hidden->category_id, 4);
		$this->placeInTree();

		$this->setCounts($albums, 0, 3);

		$guests = \XF::em()->find('XF:UserGroup', 1);
		$this->assertInstanceOf(UserGroup::class, $guests);
		$service = \XF::service(UpdatePermissionsService::class);
		$service->setContent('xfmg_category', $hidden->category_id);
		$service->setUserGroup($guests);
		$service->updatePermissions(['xfmg' => ['view' => 'reset']]);

		$combination = \XF::em()->find('XF:PermissionCombination', \XF::visitor()->permission_combination_id);
		$this->assertNotNull($combination);
		\XF::app()->permissionBuilder()->rebuildCombination($combination);
	}

	public function test_a_container_page_matches_stock(): void
	{
		$region = $this->made['Region'];
		$data = $this->build($region, 25, 50);
		$stock = $this->stock($region);

		$this->assertSame($this->sorted($stock['categories']), $this->sorted($this->keys($data['categories'])));
		$this->assertSame($this->sorted($stock['viewable']), $this->sorted($this->keys($data['viewableCategories'])));
		$this->assertSame($this->sorted($stock['albums']), $this->sorted($this->keys($data['albumCategories'])));
		$this->assertSame($this->sorted($stock['descendents']), $this->sorted($this->keys($data['descendents'])));
		$this->assertSame($stock['primaryType'], $data['primaryType']);
		$this->assertSame(count($stock['albums']), $data['hasAlbumCategories']);

		$this->assertNotContains($this->made['Hidden country']->category_id, $this->keys($data['categories']));
		$this->assertNotContains($this->made['Hidden zoo']->category_id, $this->keys($data['categories']));

		$this->assertExtrasMatch($stock['extras'], $data['categoryExtras']);
		$this->assertExtrasMatch($stock['extras'], $data['descendentExtras']);
		$this->assertSame(7, $data['descendentExtras'][(int) $this->made['Country']->category_id]['childCount']);
		$this->assertSame(28, $data['descendentExtras'][(int) $this->made['Country']->category_id]['media_count']);
	}

	public function test_the_subcategory_list_is_paged_and_holds_direct_children(): void
	{
		$country = $this->made['Country'];

		$first = $this->build($country, 25, 3, 1);
		$this->assertSame(7, $first['hampelMcnChildTotal']);
		$this->assertSame($this->ids(['Zoo 1', 'Zoo 2', 'Zoo 3']), $this->treeIds($first['descendentTree']));

		$last = $this->build($country, 25, 3, 3);
		$this->assertSame($this->ids(['Zoo 7']), $this->treeIds($last['descendentTree']));

		$beyond = $this->build($country, 25, 3, 99);
		$this->assertSame(3, $beyond['hampelMcnChildPage']);

		$region = $this->build($this->made['Region'], 25, 50);
		$this->assertSame($this->ids(['Country', 'Albums']), $this->treeIds($region['descendentTree']));
	}

	public function test_the_navigation_is_cut_down_around_the_category(): void
	{
		$zoo = $this->made['Zoo 5'];
		$data = $this->build($zoo, 3, 50);
		$tree = $data['categoryTree'];
		$this->assertInstanceOf(Tree::class, $tree);

		$path = $tree->getPathTo($zoo->category_id);
		$this->assertIsArray($path);
		$this->assertSame($this->ids(['Region', 'Country']), array_keys($path));

		$siblings = $this->treeIds($tree->children($this->made['Country']->category_id));
		$this->assertSame($this->ids(['Zoo 4', 'Zoo 5', 'Zoo 6']), $siblings);

		$counted = [];
		foreach ($data['hampelMcnMore'] AS $row)
		{
			$counted[$row['parent'] ? $row['parent']->title : ''] = $row['count'];
		}
		$this->assertSame(4, $counted['Country']);

		$this->assertExtrasMatch($this->stock($zoo)['extras'], $data['categoryExtras']);
	}

	public function test_the_gallery_index_lists_the_top_level(): void
	{
		$data = $this->build(null, 25, 50);
		$tree = $data['categoryTree'];
		$this->assertInstanceOf(Tree::class, $tree);

		foreach ($tree->getFlattened() AS $id => $item)
		{
			$this->assertInstanceOf(Category::class, $item['record']);
			$this->assertSame(0, $item['record']->parent_category_id, "category {$id}");
		}
		$this->assertContains($this->made['Region']->category_id, $this->treeIds($tree->children(0)));
		$this->assertNull($data['descendentTree']);
		$this->assertSame('media', $data['primaryType']);
	}

	/**
	 * @return ListData
	 */
	protected function build(?Category $category, int $cap, int $perPage, int $page = 1): array
	{
		$map = CategoryMap::load(\XF::visitor()->permission_combination_id);

		return (new CategoryListData($map, $cap, $perPage))->build($category, $page);
	}

	/**
	 * What AbstractList::getCategoryListData() computes, from XFMG's own repository.
	 *
	 * @return array{categories: int[], viewable: int[], albums: int[], descendents: int[], primaryType: string, extras: Extras}
	 */
	protected function stock(Category $category): array
	{
		$repo = \XF::repository(CategoryRepository::class);
		$categories = $repo->getViewableCategories();
		/** @var Extras $extras */
		$extras = $repo->getCategoryListExtras(new Tree($categories, 'parent_category_id', 0));

		$all = $viewable = $albums = $descendents = $types = [];
		foreach ($categories AS $item)
		{
			$this->assertInstanceOf(Category::class, $item);
			$id = (int) $item->category_id;
			$all[] = $id;
			if (in_array($item->category_type, ['media', 'album'], true))
			{
				$viewable[] = $id;
			}
			if ($item->category_type === 'album')
			{
				$albums[] = $id;
			}
			if ($item->lft > $category->lft && $item->rgt < $category->rgt)
			{
				$descendents[] = $id;
				$types[] = $item->category_type;
			}
		}
		$counts = array_count_values($types);

		return [
			'categories' => $all,
			'viewable' => $viewable,
			'albums' => $albums,
			'descendents' => $descendents,
			'primaryType' => isset($counts['album']) && !isset($counts['media']) ? 'album' : 'media',
			'extras' => $extras,
		];
	}

	/**
	 * @param Extras $stock
	 * @param Extras $ours
	 */
	protected function assertExtrasMatch(array $stock, array $ours): void
	{
		$this->assertNotEmpty($ours);
		foreach ($ours AS $id => $extras)
		{
			$this->assertArrayHasKey($id, $stock);
			$this->assertEquals($stock[$id], $extras, "extras of category {$id}");
		}
	}

	protected function category(string $title, string $type, int $parentId, int $media = 0): Category
	{
		$category = \XF::em()->create('XFMG:Category');
		$category->title = $title;
		$category->description = '';
		$category->category_type = $type;
		$category->parent_category_id = $parentId;
		$category->display_order = (count($this->made) + 1) * 10;
		$category->save();

		if ($media)
		{
			$this->setCounts($category, $media, 0);
		}

		return $this->made[$title] = $category;
	}

	protected function setCounts(Category $category, int $media, int $albums): void
	{
		// counts as XFMG would hold them once items were added; the items themselves do not matter
		$category->fastUpdate(['media_count' => $media, 'album_count' => $albums]);
	}

	/**
	 * XenForo gives new categories their place in the tree at the end of the request; a category
	 * made under one in the same request is refused until it has one.
	 */
	protected function placeInTree(): void
	{
		\XF::triggerRunOnce();
	}

	/**
	 * @param string[] $titles
	 *
	 * @return int[]
	 */
	protected function ids(array $titles): array
	{
		return array_map(function (string $title)
		{
			return (int) $this->made[$title]->category_id;
		}, $titles);
	}

	/**
	 * @param mixed $tree
	 *
	 * @return int[]
	 */
	protected function treeIds($tree): array
	{
		$this->assertIsIterable($tree);
		$ids = [];
		foreach ($tree AS $id => $subTree)
		{
			$this->assertIsInt($id);
			$ids[] = $id;
		}

		return $ids;
	}

	/**
	 * @param ArrayCollection<\XF\Mvc\Entity\Entity>|array{} $collection
	 *
	 * @return int[]
	 */
	protected function keys($collection): array
	{
		$this->assertInstanceOf(ArrayCollection::class, $collection);

		return array_map('intval', $collection->keys());
	}

	/**
	 * @param array<int|string> $ids
	 *
	 * @return int[]
	 */
	protected function sorted(array $ids): array
	{
		$ids = array_map('intval', $ids);
		sort($ids);

		return $ids;
	}
}
