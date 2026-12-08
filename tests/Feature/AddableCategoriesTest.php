<?php

namespace Tests\Feature;

use Hampel\MediaCategoryNav\Category\AddableCategories;
use Hampel\MediaCategoryNav\Category\CategoryMap;
use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;
use XF\Entity\User;
use XF\Entity\UserGroup;
use XF\Service\UpdatePermissionsService;
use XFMG\Entity\Category;

/**
 * Holds the add-media chooser's answer to stock's: a category is offered where the entity's own
 * canAddMedia() says so, whether the answer is a list or only whether there is any.
 */
class AddableCategoriesTest extends TestCase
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

	/** @var User */
	protected $member;

	protected function setUp(): void
	{
		parent::setUp();

		$region = $this->category('Mcnadd Region', 'container', 0);
		\XF::triggerRunOnce();
		$this->category('Mcnadd Zoo 1', 'media', (int) $region->category_id);
		$this->category('Mcnadd Zoo 2', 'media', (int) $region->category_id);
		$closed = $this->category('Mcnadd Closed Zoo', 'media', (int) $region->category_id);
		$this->category('Mcnadd Links Only', 'media', (int) $region->category_id, []);
		\XF::triggerRunOnce();

		$registered = \XF::em()->find('XF:UserGroup', User::GROUP_REG);
		$this->assertInstanceOf(UserGroup::class, $registered);
		$service = \XF::service(UpdatePermissionsService::class);
		$service->setContent('xfmg_category', $closed->category_id);
		$service->setUserGroup($registered);
		$service->updatePermissions(['xfmg' => ['add' => 'reset']]);

		$member = \XF::em()->find('XF:User', 1);
		$this->assertInstanceOf(User::class, $member);
		$this->member = $member;

		$combination = \XF::em()->find('XF:PermissionCombination', $member->permission_combination_id);
		$this->assertNotNull($combination);
		\XF::app()->permissionBuilder()->rebuildCombination($combination);
	}

	public function test_a_member_is_offered_what_stock_would_offer(): void
	{
		// a cap of every candidate on this forum, so the categories are listed however many the
		// forum already has; a fixed cap passes only on a forum with fewer
		$addable = $this->addable($this->addable(1)->candidates());
		$this->assertTrue($addable->any());
		$this->assertNotNull($addable->categories(), 'the cap did not cover every candidate');

		$ours = $this->ours($addable);
		$this->assertContains('Mcnadd Zoo 1', $ours);
		$this->assertContains('Mcnadd Zoo 2', $ours);
		$this->assertNotContains('Mcnadd Region', $ours);
		$this->assertNotContains('Mcnadd Links Only', $ours);

		// the member is in more groups than Registered, so ask the entity rather than assume
		$closed = $this->made['Mcnadd Closed Zoo'];
		$stock = \XF::asVisitor($this->member, function () use ($closed)
		{
			return $closed->canAddMedia();
		});
		$this->assertSame($stock, in_array('Mcnadd Closed Zoo', $ours, true));
	}

	public function test_past_the_cap_only_whether_there_is_any_is_answered(): void
	{
		$addable = $this->addable(1);
		$this->assertTrue($addable->any());
		$this->assertNull($addable->categories());
		$this->assertGreaterThan(1, $addable->candidates());
	}

	public function test_a_guest_is_offered_nothing(): void
	{
		$map = CategoryMap::load((int) \XF::visitor()->permission_combination_id);
		$addable = new AddableCategories($map, (int) \XF::visitor()->permission_combination_id, 0, 100);

		$this->assertFalse($addable->any());
		$this->assertSame([], $addable->categories());
	}

	protected function addable(int $cap): AddableCategories
	{
		$member = $this->member;

		return \XF::asVisitor($member, function () use ($member, $cap)
		{
			$combinationId = (int) $member->permission_combination_id;

			return new AddableCategories(CategoryMap::load($combinationId), $combinationId, (int) $member->user_id, $cap);
		});
	}

	/**
	 * @return string[] titles of our own categories offered
	 */
	protected function ours(AddableCategories $addable): array
	{
		$titles = [];
		foreach ($addable->categories() ?? [] AS $category)
		{
			if (isset($this->made[$category->title]))
			{
				$titles[] = (string) $category->title;
			}
		}

		return $titles;
	}

	/**
	 * @param string[]|null $types allowed media types, or null for XFMG's default
	 */
	protected function category(string $title, string $type, int $parentId, ?array $types = null): Category
	{
		$category = \XF::em()->create('XFMG:Category');
		$category->title = $title;
		$category->description = '';
		$category->category_type = $type;
		$category->parent_category_id = $parentId;
		$category->display_order = (count($this->made) + 1) * 10;
		if ($types !== null)
		{
			$category->allowed_types = $types;
		}
		$category->save();

		return $this->made[$title] = $category;
	}
}
