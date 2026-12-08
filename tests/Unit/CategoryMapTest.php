<?php

namespace Tests\Unit;

use Hampel\MediaCategoryNav\Category\CategoryMap;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CategoryMapTest extends TestCase
{
	/**
	 *   1 Region (container)
	 *     2 Country (container)
	 *       3 Zoo A (media, 5 items, 2 comments)
	 *       4 Zoo B (media, 7 items)
	 *     5 Albums (album, 3 albums)
	 *   6 Other (media, 1 item)
	 *
	 * Id 4's sibling 7 exists but is not viewable, so it is not in the map.
	 */
	protected function map(): CategoryMap
	{
		$rows = [];
		foreach ([
			[1, 0, 1, 10, 0, 'container', 0, 0, 0],
			[2, 1, 2, 7, 1, 'container', 0, 0, 0],
			[3, 2, 3, 4, 2, 'media', 5, 0, 2],
			[4, 2, 5, 6, 2, 'media', 7, 0, 0],
			[5, 1, 8, 9, 1, 'album', 0, 3, 0],
			[6, 0, 11, 12, 0, 'media', 1, 0, 0],
		] AS $r)
		{
			$rows[$r[0]] = [
				'category_id' => $r[0], 'parent_category_id' => $r[1], 'lft' => $r[2], 'rgt' => $r[3],
				'depth' => $r[4], 'category_type' => $r[5], 'media_count' => $r[6], 'album_count' => $r[7],
				'comment_count' => $r[8],
			];
		}

		return new CategoryMap($rows, 7);
	}

	public function test_counts_roll_up_as_xfmg_merges_them(): void
	{
		$extras = $this->map()->extras([1, 2, 3, 6]);

		$this->assertSame(['media_count' => 12, 'album_count' => 3, 'comment_count' => 2, 'childCount' => 4], $extras[1]);
		$this->assertSame(['media_count' => 12, 'album_count' => 0, 'comment_count' => 2, 'childCount' => 2], $extras[2]);
		$this->assertSame(['media_count' => 5, 'album_count' => 0, 'comment_count' => 2, 'childCount' => 0], $extras[3]);
		$this->assertSame(['media_count' => 1, 'album_count' => 0, 'comment_count' => 0, 'childCount' => 0], $extras[6]);
	}

	public function test_relations(): void
	{
		$map = $this->map();

		$this->assertSame(7, $map->total());
		$this->assertSame([1, 6], $map->childIds(0));
		$this->assertSame([2, 5], $map->childIds(1));
		$this->assertSame([3, 4], $map->siblingIds(4));
		$this->assertSame([1, 2], $map->ancestorIds(4));
		$this->assertSame([], $map->ancestorIds(1));
		$this->assertSame([2, 3, 4, 5], $map->descendantIds(1));
		$this->assertSame([], $map->descendantIds(7));
		$this->assertFalse($map->has(7));
	}

	/**
	 * @param int[] $expected
	 */
	#[DataProvider('windows')]
	public function test_window(int $cap, int $current, array $expected): void
	{
		$this->assertSame($expected, CategoryMap::window([10, 11, 12, 13, 14, 15, 16, 17], $cap, $current));
	}

	/**
	 * @return array<string, array{int, int, int[]}>
	 */
	public static function windows(): array
	{
		return [
			'fits' => [8, 12, [10, 11, 12, 13, 14, 15, 16, 17]],
			'no current takes the start' => [3, 0, [10, 11, 12]],
			'current in the middle' => [3, 14, [13, 14, 15]],
			'current near the start' => [3, 10, [10, 11, 12]],
			'current near the end' => [3, 17, [15, 16, 17]],
			'current not in the list' => [3, 99, [10, 11, 12]],
		];
	}
}
