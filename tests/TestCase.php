<?php

namespace Tests;

use Hampel\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
	/**
	 * @var string $rootDir path to your XenForo root directory, relative to the addon path
	 *
	 * Set $rootDir to '../../../..' if you use a vendor in your addon id (ie <Vendor/AddonId>)
	 * Otherwise, set this to '../../..' for no vendor
	 *
	 * No trailing slash!
	 */
	protected $rootDir = '../../../..';

	/**
	 * @var string[] $addonsToLoad an array of XenForo addon ids to load
	 *
	 * Only this add-on is loaded, which keeps other add-ons' class extensions, code event listeners
	 * and Composer autoloading out of these tests - another add-on extending the same classes
	 * could otherwise make a test pass or fail for a reason that is not ours.
	 */
	protected $addonsToLoad = ['Hampel/MediaCategoryNav'];
}
