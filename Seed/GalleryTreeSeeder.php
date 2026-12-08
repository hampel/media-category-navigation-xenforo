<?php

namespace Hampel\MediaCategoryNav\Seed;

use Hampel\Seeder\Factory\MediaCategoryFactory;
use Hampel\Seeder\Factory\MediaFactory;
use Hampel\Seeder\Factory\UserFactory;
use Hampel\Seeder\Factory\UserGroupFactory;
use Hampel\Seeder\Seed\AbstractSeeder;
use XF\Entity\UserGroup;
use XF\Service\UpdatePermissionsService;
use XFMG\Entity\Category;

/**
 * A media gallery too large to show as one tree: regions, parents under them and leaf categories
 * under those, one parent much wider than the rest, with category permissions that give visitors
 * different views of it. Development tooling, removed from the release by build.json.
 *
 * Parameters:
 *
 *     regions      top-level categories (6)
 *     parents      categories under the regions (140)
 *     leaves       categories under the parents, the wide one's included (3200)
 *     wide         how many of the leaves go under one parent (900)
 *     containers   1 makes regions and parents containers; 0 makes them media categories holding
 *                  nothing, as a gallery upgraded from XenForo 1 has them (1)
 *     media        media items, spread over a sample of leaves (150)
 *     members      members of the group that may see and add to the restricted parents (3)
 *
 * Permissions, on three parents that are not the wide one:
 *
 *     private      hidden from guests and registered members; the seeded group may view it
 *     members only hidden from guests
 *     add limited  registered members may view but not add; the seeded group may add
 *
 * Deleting a category removes its permission entries, so seeder:clean leaves none behind. Run
 * xf:run-jobs afterwards to rebuild the permission cache.
 */
class GalleryTreeSeeder extends AbstractSeeder
{
	/** Titles a search has to fold or match after a separator, placed among the leaves. */
	const SPECIAL = [
		'København Zoo', 'Łódź Zoo', 'Æbeltoft Park', 'Staßfurt Tiergarten', 'Þingvellir Wildlife Park',
		'Ørestad Aquarium', 'Œland Bird Park', 'Đà Lạt Zoo', 'Hà Nội Zoo', 'Zoológico de Córdoba',
		'Tiergarten Nürnberg', 'Zoo Zürich', 'Parc Zoologique de Thoiry', 'Московский зоопарк',
		'Ζωολογικός Κήπος Αττικής', 'Brookfield Zoo (Old Site)', 'St. Louis Zoo',
		'Kansas City Zoo; Kansas', 'Adelaide/Monarto Safari Park', 'Wild-Life Sanctuary',
		"O'Reilly's Animal Park", 'Taronga Western Plains Zoo, Dubbo', 'Ħamrun Reptile Centre',
	];

	/** Titles that appear under several parents. */
	const REPEATED = ['City Zoo', 'Children\'s Zoo', 'Wildlife Park'];

	const PLACE_START = [
		'North', 'South', 'East', 'West', 'Green', 'Red', 'Oak', 'Elm', 'Ash', 'Fair', 'Glen', 'Lake',
		'River', 'Stone', 'Bright', 'Silver', 'Gold', 'Wood', 'Mill', 'Clear', 'High', 'Low', 'Kings',
		'Queens', 'Bay', 'Cedar', 'Pine', 'Maple', 'Willow', 'Hazel', 'Black', 'White',
	];

	const PLACE_END = [
		'field', 'brook', 'ford', 'ton', 'wood', 'dale', 'vale', 'port', 'haven', 'mere', 'ridge',
		'bury', 'stead', 'wick', 'holm', 'by', 'thorpe', 'cliff', 'hurst', 'mouth',
	];

	const LEAF_KIND = [
		'Zoo', 'Wildlife Park', 'Safari Park', 'Aquarium', 'Bird Park', 'Reptile Centre', 'Sanctuary',
		'Animal Park', 'Botanic Gardens & Zoo', 'Tierpark', 'Farm Park', 'Primate Centre',
	];

	const PARENT_KIND = ['Province', 'State', 'Territory', 'Republic', 'Kingdom'];

	const REGIONS = ['Africa', 'Asia', 'Europe', 'North America', 'Oceania', 'South America', 'Antarctica', 'Atlantic Islands'];

	public function run(): void
	{
		if (!\XF::isAddOnActive('XFMG'))
		{
			throw new \InvalidArgumentException('The gallery tree needs XenForo Media Gallery (XFMG) installed and active');
		}

		$regionCount = max(1, min(count(self::REGIONS), $this->count('regions', 6)));
		$parentCount = max(4, $this->count('parents', 140));
		$leafCount = max(1, $this->count('leaves', 3200));
		$wide = max(0, min($leafCount, $this->count('wide', 900)));
		$parentType = $this->count('containers', 1) ? 'container' : 'media';

		/** @var Category[] $regions */
		$regions = [];
		foreach (array_slice(self::REGIONS, 0, $regionCount) AS $i => $title)
		{
			$regions[] = $this->category([
				'title' => $title, 'category_type' => $parentType, 'display_order' => ($i + 1) * 10,
			]);
		}

		$this->placeInTree();

		$parentTitles = $this->titles($parentCount, self::PARENT_KIND);
		$parentTitles[0] = 'United Provinces';

		/** @var Category[] $parents */
		$parents = [];
		foreach ($parentTitles AS $i => $title)
		{
			$parents[] = $this->category([
				'title' => $title, 'category_type' => $parentType, 'display_order' => ($i + 1) * 10,
				'parent_category_id' => $regions[$i % $regionCount]->category_id,
			]);
		}

		$this->placeInTree();

		$leafTitles = $this->titles($leafCount, self::LEAF_KIND);
		$special = array_merge(self::SPECIAL, self::REPEATED, self::REPEATED, self::REPEATED);
		foreach ($special AS $i => $title)
		{
			// spread through the list, so they land under different parents
			$leafTitles[(int) (($i + 0.5) * $leafCount / count($special))] = $title;
		}

		$leaves = [];
		foreach ($leafTitles AS $i => $title)
		{
			$parent = $i < $wide ? $parents[0] : $parents[1 + ($i * 7919) % ($parentCount - 1)];
			$leaves[] = $this->category([
				'title' => $title, 'category_type' => 'media', 'display_order' => ($i + 1) * 10,
				'parent_category_id' => $parent->category_id,
			]);
		}

		$this->permissions($parents);
		$this->media($leaves);
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	protected function category(array $attributes): Category
	{
		$category = MediaCategoryFactory::new()->create($attributes);
		if (!$category instanceof Category)
		{
			throw new \RuntimeException('The media category was not created');
		}

		return $category;
	}

	/**
	 * Gives the categories made so far their place in the tree. XenForo rebuilds the nested set
	 * once at the end of a request, and until then a new category has none, so one made under it
	 * in the same request is refused as having no valid parent.
	 */
	protected function placeInTree(): void
	{
		\XF::triggerRunOnce();
	}

	/**
	 * @param Category[] $parents
	 */
	protected function permissions(array $parents): void
	{
		$group = UserGroupFactory::new()->create(['title' => 'Gallery insiders']);
		if (!$group instanceof UserGroup)
		{
			throw new \RuntimeException('The user group was not created');
		}
		UserFactory::new()->valid()->count($this->count('members', 3))
			->create(['secondary_group_ids' => [$group->user_group_id]]);
		UserFactory::new()->valid()->count(2)->create();

		$registered = \XF::em()->find('XF:UserGroup', 2);
		$guests = \XF::em()->find('XF:UserGroup', 1);
		if (!$registered instanceof UserGroup || !$guests instanceof UserGroup)
		{
			throw new \RuntimeException('The forum has no Registered or Guest user group');
		}

		$count = count($parents);
		$private = $parents[(int) ($count / 3)];
		$membersOnly = $parents[(int) ($count / 2)];
		$addLimited = $parents[(int) (2 * $count / 3)];

		$private->title = 'Private ' . $private->title;
		$private->save();
		$membersOnly->title = 'Members ' . $membersOnly->title;
		$membersOnly->save();
		$addLimited->title = 'Limited ' . $addLimited->title;
		$addLimited->save();

		$this->grant($private, $guests, ['view' => 'reset']);
		$this->grant($private, $registered, ['view' => 'reset']);
		$this->grant($private, $group, ['view' => 'content_allow']);

		$this->grant($membersOnly, $guests, ['view' => 'reset']);

		$this->grant($addLimited, $registered, ['add' => 'reset']);
		$this->grant($addLimited, $group, ['add' => 'content_allow']);
	}

	/**
	 * @param array<string, string> $values
	 */
	protected function grant(Category $category, UserGroup $group, array $values): void
	{
		$service = \XF::service(UpdatePermissionsService::class);
		$service->setContent('xfmg_category', $category->category_id);
		$service->setUserGroup($group);
		$service->updatePermissions(['xfmg' => $values]);
	}

	/**
	 * @param Category[] $leaves
	 */
	protected function media(array $leaves): void
	{
		$items = $this->count('media', 150);
		if (!$items)
		{
			return;
		}

		$authors = UserFactory::new()->valid()->count(3)->create();
		$sample = array_slice($leaves, 0, max(1, (int) ($items / 3)));
		$media = MediaFactory::new()->recycle($authors);
		for ($i = 0; $i < $items; $i++)
		{
			$media->create(['category_id' => $sample[($i * 31) % count($sample)]->category_id]);
		}
	}

	/**
	 * Distinct place-like titles: a compound place name and one of the kinds.
	 *
	 * @param string[] $kinds
	 *
	 * @return string[]
	 */
	protected function titles(int $count, array $kinds): array
	{
		$titles = [];
		$n = 0;
		while (count($titles) < $count)
		{
			$start = self::PLACE_START[$n % count(self::PLACE_START)];
			$end = self::PLACE_END[intdiv($n, count(self::PLACE_START)) % count(self::PLACE_END)];
			$kind = $kinds[intdiv($n, count(self::PLACE_START) * count(self::PLACE_END)) % count($kinds)];
			$titles[] = "{$start}{$end} {$kind}";
			$n++;
		}

		return $titles;
	}
}
