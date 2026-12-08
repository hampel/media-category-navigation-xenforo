<?php

namespace Tests\Feature;

use Hampel\MediaCategoryNav\Category\Threshold;
use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Tests\TestCase;
use XF\Entity\User;
use XF\Mvc\Reply\AbstractReply;
use XF\Mvc\Reply\Redirect;
use XFMG\Entity\Category;

/**
 * The add-on's three surfaces reached the way a visitor reaches them: through XenForo's router,
 * the controller's own access checks, and XFMG's controllers calling the extended plugins. The
 * other Feature tests call the add-on's classes directly, which chooses their arguments for them.
 */
class RoutesTest extends TestCase
{
	use UsesDatabaseTransactions;

	/**
	 * XFMG too, for its controllers and its extension of XF\Entity\User.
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

		$region = $this->category('Mcnroute Region', 'container', 0);
		\XF::triggerRunOnce();
		$this->category('Mcnroute Zoo', 'media', (int) $region->category_id);
		$this->category('Mcnroute Park', 'media', (int) $region->category_id);
		\XF::triggerRunOnce();

		$member = \XF::em()->find('XF:User', 1);
		$this->assertInstanceOf(User::class, $member);
		$this->member = $member;

		$this->rebuildCombination((int) $member->permission_combination_id);
		$this->rebuildCombination((int) \XF::repository('XF:User')->getGuestUser()->permission_combination_id);

		Threshold::reset();
	}

	protected function tearDown(): void
	{
		Threshold::reset();

		parent::tearDown();
	}

	public function test_a_category_page_above_the_threshold_lists_the_neighbourhood(): void
	{
		$this->setOption('hampelMcnThreshold', 0);
		$this->actingAs($this->member);

		$reply = $this->categoryPage($this->made['Mcnroute Region']);

		$this->assertReplyTemplate($reply, 'xfmg_category_container');
		// set only by CategoryListData, so XFMG's MediaList plugin went through the extension
		$this->assertTrue($this->replyParam($reply, 'hampelMcnSearch'));

		$this->renderReply($reply);
		$this->assertNoTemplateErrors();

		// the search box and the short list go into the side navigation, outside the rendered markup
		$sideNav = $this->sideNavHtml();
		$this->assertTemplateModificationApplied('hampel_mcn_sidebar_search');
		$this->assertSee($sideNav, 'media/category-search', false);
		$this->assertSee($sideNav, 'Mcnroute Zoo');
	}

	public function test_a_category_page_below_the_threshold_is_stock(): void
	{
		$this->setOption('hampelMcnThreshold', 1000000);
		$this->actingAs($this->member);

		$reply = $this->categoryPage($this->made['Mcnroute Region']);

		$this->assertReplyTemplate($reply, 'xfmg_category_container');
		$this->assertArrayNotHasKey('hampelMcnSearch', $reply->getParams());
		$this->assertInstanceOf(\XF\Tree::class, $this->replyParam($reply, 'categoryTree'));
	}

	public function test_the_search_endpoint_finds_categories_as_the_type_ahead_asks(): void
	{
		$this->actingAs($this->member);

		// the type-ahead posts its form, with the CSRF token dispatch() supplies
		$reply = $this->dispatch('media/category-search', 'public', ['q' => 'mcnroute zoo'], [], 'POST');

		$this->assertReplyViewClass($reply, 'Hampel\MediaCategoryNav:CategorySearch');
		$this->assertReplyTemplate($reply, 'hampel_mcn_category_search');
		$this->assertSame(['Mcnroute Zoo'], $this->resultTitles($reply));

		$html = $this->renderReply($reply);
		$this->assertNoTemplateErrors();
		$this->assertSee($html, 'Mcnroute Zoo');
	}

	/**
	 * Two layers refuse this, the controller's guest check and canAddMedia() in the search, so the
	 * test holds with either removed: it pins what a guest gets, not which layer gives it.
	 */
	public function test_a_guest_choosing_where_to_add_is_offered_nothing(): void
	{
		$this->actingAs(\XF::repository('XF:User')->getGuestUser());

		$view = $this->dispatch('media/category-search', 'public', ['q' => 'mcnroute']);
		$this->assertNotSame([], $this->resultTitles($view), 'a guest may search to view');

		$add = $this->dispatch('media/category-search', 'public', ['q' => 'mcnroute', 'mode' => 'add']);
		$this->assertSame('add', $this->replyParam($add, 'mode'));
		$this->assertSame([], $this->resultTitles($add));
	}

	public function test_a_visitor_who_may_not_view_the_gallery_is_refused(): void
	{
		$this->actingAsGuest(['general' => ['view' => true]]);

		$reply = $this->dispatch('media/category-search', 'public', ['q' => 'mcnroute']);

		$this->assertReplyIsError($reply, 403);
	}

	public function test_adding_media_above_the_threshold_offers_the_search(): void
	{
		$this->setOption('hampelMcnThreshold', 0);
		$this->actingAs($this->member);

		$reply = $this->dispatch('media/add');

		$this->assertReplyTemplate($reply, 'hampel_mcn_add_media_chooser');
		$this->assertTrue($this->replyParam($reply, 'hampelMcnAddAny'));
		$this->assertArrayNotHasKey('categoryAddTree', $reply->getParams());

		$html = $this->renderReply($reply);
		$this->assertNoTemplateErrors();
		$this->assertSee($html, 'media/category-search', false);
	}

	public function test_adding_media_below_the_threshold_is_stock(): void
	{
		$this->setOption('hampelMcnThreshold', 1000000);
		$this->actingAs($this->member);

		$reply = $this->dispatch('media/add');

		$this->assertReplyTemplate($reply, 'xfmg_add_media_chooser');
	}

	public function test_a_guest_may_not_add_media(): void
	{
		$this->setOption('hampelMcnThreshold', 0);
		$this->actingAs(\XF::repository('XF:User')->getGuestUser());

		$this->assertReplyIsError($this->dispatch('media/add'), 403);
	}

	/**
	 * A category's page, following the redirect to its canonical address if one comes back.
	 */
	protected function categoryPage(Category $category): AbstractReply
	{
		$reply = $this->dispatch('media/categories/' . $category->category_id . '/');

		return $reply instanceof Redirect ? $this->followRedirect($reply) : $reply;
	}

	/**
	 * @return string[]
	 */
	protected function resultTitles(AbstractReply $reply): array
	{
		$results = $this->replyParam($reply, 'results');
		$this->assertIsArray($results);

		$titles = [];
		foreach ($results AS $result)
		{
			$this->assertIsArray($result);
			$this->assertInstanceOf(Category::class, $result['category']);
			$titles[] = (string) $result['category']->title;
		}

		return $titles;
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
