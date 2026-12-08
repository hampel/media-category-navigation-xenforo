<?php

namespace Hampel\MediaCategoryNav;

class Listener
{
	/**
	 * Declares this add-on's secrets to the Admin API: none. Its options are counts and a
	 * threshold, and it reads nothing from config.php. Declaring an empty list is what lets the
	 * Admin API show their values rather than only whether they are set.
	 *
	 * @param array<mixed> $declarations
	 */
	public static function adminApiRedaction(array &$declarations): void
	{
		$declarations['Hampel/MediaCategoryNav'] = [];
	}
}
