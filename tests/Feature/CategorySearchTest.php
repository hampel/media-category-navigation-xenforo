<?php

namespace Tests\Feature;

use Hampel\MediaCategoryNav\Search\CategorySearch;
use Hampel\MediaCategoryNav\Search\FoldedTitles;
use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;
use XF\Entity\User;
use XF\Entity\UserGroup;
use XF\Service\UpdatePermissionsService;
use XFMG\Entity\Category;

/**
 * Builds a few categories on the forum's own tables, inside a transaction, and searches them as a
 * guest and as a member, with and without a listener to the search-terms event.
 *
 * @phpstan-import-type Result from CategorySearch
 */
class CategorySearchTest extends TestCase
{
	use UsesDatabaseTransactions;

	/**
	 * XFMG too, for its extension of XF\Entity\User that answers category permission checks.
	 *
	 * @var string[]
	 */
	protected $addonsToLoad = ['XFMG', 'Hampel/MediaCategoryNav'];

	/** @var array<string, Category> */
	protected $made = [];

	protected function setUp(): void
	{
		parent::setUp();

		$region = $this->category('Mcntest Region', 'container', 0);
		\XF::triggerRunOnce();
		$country = $this->category('Mcntest Country', 'container', (int) $region->category_id);
		$hidden = $this->category('Mcntest Hidden', 'container', (int) $region->category_id);
		\XF::triggerRunOnce();
		$this->category('København Mcntest Zoo', 'media', (int) $country->category_id);
		$this->category('Mcntest Zoo', 'media', (int) $country->category_id);
		$this->category('Mcntest Zoo and Aquarium', 'media', (int) $country->category_id);
		$this->category('Great Mcntest Park', 'media', (int) $country->category_id);
		$this->category('Mcntest Hidden Zoo', 'media', (int) $hidden->category_id);
		\XF::triggerRunOnce();

		$guests = \XF::em()->find('XF:UserGroup', User::GROUP_GUEST);
		$this->assertInstanceOf(UserGroup::class, $guests);
		$service = \XF::service(UpdatePermissionsService::class);
		$service->setContent('xfmg_category', $hidden->category_id);
		$service->setUserGroup($guests);
		$service->updatePermissions(['xfmg' => ['view' => 'reset']]);

		$this->rebuildCombination((int) \XF::visitor()->permission_combination_id);
	}

	protected function tearDown(): void
	{
		\XF::app()->extension()->removeListeners(CategorySearch::EVENT);

		parent::tearDown();
	}

	public function test_titles_are_found_by_the_start_of_any_word_in_ranked_order(): void
	{
		$this->assertSame(
			['Mcntest Zoo', 'Mcntest Region', 'Mcntest Country', 'Mcntest Zoo and Aquarium', 'Great Mcntest Park', 'København Mcntest Zoo'],
			$this->titles($this->search('mcntest'))
		);

		// neither begins with the query, so the shorter folded name comes first
		$this->assertSame(['Mcntest Zoo', 'København Mcntest Zoo', 'Mcntest Zoo and Aquarium'], $this->titles($this->search('zoo mcntest')));
		$this->assertSame([], $this->search('cntest'));
	}

	public function test_a_letter_the_collation_leaves_alone_is_found_without_it(): void
	{
		$this->assertSame(['København Mcntest Zoo'], $this->titles($this->search('kobenhavn mcntest')));
		$this->assertSame(['København Mcntest Zoo'], $this->titles($this->search('KØBENHAVN mcntest')));
	}

	public function test_a_category_the_visitor_may_not_view_is_left_out(): void
	{
		$this->assertSame([], $this->search('mcntest hidden'));
	}

	public function test_a_query_shorter_than_two_characters_finds_nothing(): void
	{
		$this->assertSame([], $this->search('m'));
		$this->assertSame([], $this->search('   '));
	}

	public function test_the_limit_applies_to_titles(): void
	{
		$this->assertSame(['Mcntest Zoo', 'Mcntest Region'], $this->titles($this->search('mcntest', 2)));
	}

	public function test_a_listener_adds_names_that_are_ranked_with_titles(): void
	{
		$park = (int) $this->made['Great Mcntest Park']->category_id;
		$zoo = (int) $this->made['Mcntest Zoo']->category_id;
		$hidden = (int) $this->made['Mcntest Hidden Zoo']->category_id;

		$seen = [];
		$this->listen(function (string $query, array $words, int $limit, array &$matches) use (&$seen, $park, $zoo, $hidden)
		{
			$seen = [$query, $words, $limit, $matches];
			$matches[$park] ??= 'Fauna Mcnold Gardens';
			$matches[$zoo] ??= 'Fauna Mcnold Zoo';
			$matches[$hidden] ??= 'Fauna Mcnold Hidden';
			$matches[99999999] ??= 'Fauna Mcnold Nowhere';
		});

		$results = $this->search('  Fauna  MCNOLD ');
		$this->assertSame(['Fauna  MCNOLD', ['fauna', 'mcnold'], 10, []], $seen);

		$this->assertSame(['Mcntest Zoo', 'Great Mcntest Park'], $this->titles($results));
		$this->assertSame(['Fauna Mcnold Zoo', 'Fauna Mcnold Gardens'], array_column($results, 'name'));
		$this->assertSame([true, true], array_column($results, 'alias'));
	}

	public function test_a_title_match_stands_over_a_listener_name(): void
	{
		$zoo = (int) $this->made['Mcntest Zoo']->category_id;
		$this->listen(function (string $query, array $words, int $limit, array &$matches) use ($zoo)
		{
			$matches[$zoo] ??= 'Mcntest Zoo Old Name';
		});

		$results = $this->search('mcntest zoo');
		$this->assertSame(['Mcntest Zoo', 'Mcntest Zoo and Aquarium', 'København Mcntest Zoo'], $this->titles($results));
		$this->assertFalse($results[0]['alias']);
		$this->assertSame('Mcntest Zoo', $results[0]['name']);
	}

	public function test_a_listener_cannot_return_more_than_the_limit(): void
	{
		$ids = [];
		foreach (['Mcntest Zoo', 'Great Mcntest Park', 'København Mcntest Zoo'] AS $title)
		{
			$ids[] = (int) $this->made[$title]->category_id;
		}
		$this->listen(function (string $query, array $words, int $limit, array &$matches) use ($ids)
		{
			foreach ($ids AS $i => $id)
			{
				$matches[$id] ??= "Qqmcn {$i}";
			}
		});

		$this->assertSame(['Mcntest Zoo', 'Great Mcntest Park'], $this->titles($this->search('qqmcn', 2)));
	}

	public function test_choosing_where_to_add_leaves_out_containers(): void
	{
		$member = \XF::em()->find('XF:User', 1);
		$this->assertInstanceOf(User::class, $member);
		$this->rebuildCombination((int) $member->permission_combination_id);

		$results = \XF::asVisitor($member, function () use ($member)
		{
			$search = new CategorySearch((int) $member->permission_combination_id, 10);

			return $search->search('mcntest', CategorySearch::MODE_ADD);
		});

		// members may view the branch hidden from guests
		$this->assertSame(
			['Mcntest Zoo', 'Mcntest Hidden Zoo', 'Mcntest Zoo and Aquarium', 'Great Mcntest Park', 'København Mcntest Zoo'],
			$this->titles($results)
		);
	}

	public function test_the_folded_title_follows_the_title(): void
	{
		$category = $this->made['København Mcntest Zoo'];
		$this->assertSame('kobenhavn mcntest zoo', $this->storedFold($category));

		$category->title = 'Łódź Mcntest Zoo';
		$category->save();
		// ł is folded; ó and ź are left to the collation, which matches them as o and z
		$this->assertSame('lódź mcntest zoo', $this->storedFold($category));

		\XF::db()->update('xf_mg_category', [FoldedTitles::COLUMN => ''], 'category_id = ?', $category->category_id);
		FoldedTitles::rebuild([(int) $category->category_id]);
		$this->assertSame('lódź mcntest zoo', $this->storedFold($category));
		$this->assertSame(['Łódź Mcntest Zoo'], $this->titles($this->search('lodz mcntest')));
	}

	public function test_the_rebuild_job_sets_every_folded_title(): void
	{
		\XF::db()->update('xf_mg_category', [FoldedTitles::COLUMN => ''], 'category_id > 0');

		$job = \XF::app()->job('Hampel\\MediaCategoryNav:FoldTitles', 0, []);
		$this->assertNotNull($job);
		do
		{
			$result = $job->run(5);
		}
		while (!$result->completed);

		$this->assertSame('kobenhavn mcntest zoo', $this->storedFold($this->made['København Mcntest Zoo']));
		$this->assertEquals(0, \XF::db()->fetchOne(
			'SELECT COUNT(*) FROM xf_mg_category WHERE ' . FoldedTitles::COLUMN . " = ''"
		));
	}

	/**
	 * @return list<Result>
	 */
	protected function search(string $query, int $limit = 10): array
	{
		$search = new CategorySearch((int) \XF::visitor()->permission_combination_id, $limit);

		return $search->search($query);
	}

	/**
	 * @param list<Result> $results
	 *
	 * @return string[]
	 */
	protected function titles(array $results): array
	{
		return array_map(function (array $result): string
		{
			return (string) $result['category']->title;
		}, $results);
	}

	protected function listen(\Closure $listener): void
	{
		\XF::app()->extension()->addListener(CategorySearch::EVENT, $listener);
	}

	/**
	 * @phpstan-impure
	 */
	protected function storedFold(Category $category): string
	{
		$value = \XF::db()->fetchOne(
			'SELECT ' . FoldedTitles::COLUMN . ' FROM xf_mg_category WHERE category_id = ?',
			$category->category_id
		);

		return is_string($value) ? $value : '';
	}

	protected function rebuildCombination(int $id): void
	{
		$combination = \XF::em()->find('XF:PermissionCombination', $id);
		$this->assertNotNull($combination);
		\XF::app()->permissionBuilder()->rebuildCombination($combination);
	}

	protected function category(string $title, string $type, int $parentId): Category
	{
		$category = \XF::em()->create('XFMG:Category');
		$category->title = $title;
		$category->description = '';
		$category->category_type = $type;
		$category->parent_category_id = $parentId;
		$category->display_order = (count($this->made) + 1) * 10;
		$category->save();

		return $this->made[$title] = $category;
	}
}
