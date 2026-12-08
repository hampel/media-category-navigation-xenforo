<?php

namespace Tests\Unit;

use Hampel\MediaCategoryNav\Listener;
use Tests\TestCase;

/**
 * The declaration to Hampel/AdminApi of which settings are secrets. It goes stale silently when an
 * option is renamed or added, so it is checked against _output/options/.
 */
class SecretsDeclarationTest extends TestCase
{
	/** Options or option.members that read like a credential and are not one, with each reason. */
	private const NOT_SECRETS = [];

	private const CREDENTIAL = '/key|token|secret|password|webhook/i';

	public function test_it_declares_this_add_on_only(): void
	{
		$this->assertSame(['Hampel/MediaCategoryNav'], array_keys($this->declarations()));
	}

	public function test_every_declared_secret_is_an_option_this_add_on_has(): void
	{
		$optionIds = $this->optionIds();

		$problems = [];
		foreach ($this->declaredOptions() AS $path)
		{
			$parts = explode('.', $path);
			if (!in_array($parts[0], $optionIds, true))
			{
				$problems[] = "{$path}: no such option";
				continue;
			}

			// a member must be one the option actually has
			$members = $this->subOptions($parts[0]);
			if (isset($parts[1]) && !in_array($parts[1], $members, true)
				&& !in_array('*', $members, true))
			{
				$problems[] = "{$path}: not a member of {$parts[0]}";
			}
		}

		$this->assertSame([], $problems);
	}

	public function test_an_option_or_member_that_reads_like_a_credential_is_declared_or_decided(): void
	{
		$optionIds = $this->optionIds();
		$this->assertNotEmpty($optionIds, 'no options found under _output/options/');

		$decided = array_merge(self::NOT_SECRETS, $this->declaredOptions());

		$undecided = [];
		foreach ($optionIds AS $optionId)
		{
			if (in_array($optionId, $decided, true))
			{
				continue;
			}
			if (preg_match(self::CREDENTIAL, $optionId))
			{
				$undecided[] = $optionId;
			}

			foreach ($this->subOptions($optionId) AS $member)
			{
				$path = "{$optionId}.{$member}";
				if (preg_match(self::CREDENTIAL, $member) && !in_array($path, $decided, true))
				{
					$undecided[] = $path;
				}
			}
		}

		$this->assertSame([], $undecided, 'declare each as a secret, or add it to NOT_SECRETS');
	}

	/**
	 * @return array<mixed>
	 */
	private function declarations(): array
	{
		$declarations = [];
		Listener::adminApiRedaction($declarations);

		return $declarations;
	}

	/**
	 * The option ids and option.member paths declared as secrets.
	 *
	 * @return list<string>
	 */
	private function declaredOptions(): array
	{
		$entry = $this->declarations()['Hampel/MediaCategoryNav'] ?? [];
		$this->assertIsArray($entry, 'the declaration is not an array');

		$options = $entry['options'] ?? [];
		$this->assertIsArray($options);

		$paths = [];
		foreach ($options AS $path)
		{
			$this->assertIsString($path, 'a declared option is not a string');
			$paths[] = $path;
		}

		return $paths;
	}

	/**
	 * @return list<string>
	 */
	private function optionIds(): array
	{
		$ids = [];
		foreach (glob($this->addOnRoot() . '/_output/options/*.json') ?: [] AS $file)
		{
			$ids[] = basename($file, '.json');
		}

		return $ids;
	}

	/**
	 * The members an array option declares, from its _output/ artifact.
	 *
	 * @return list<string>
	 */
	private function subOptions(string $optionId): array
	{
		$file = $this->addOnRoot() . "/_output/options/{$optionId}.json";
		$contents = file_get_contents($file);
		$this->assertIsString($contents, "{$file} could not be read");

		$option = json_decode($contents, true);
		$this->assertIsArray($option, "{$file} is not a JSON object");

		$members = $option['sub_options'] ?? [];
		$this->assertIsArray($members);

		$names = [];
		foreach ($members AS $member)
		{
			$this->assertIsString($member);
			$names[] = $member;
		}

		return $names;
	}

	private function addOnRoot(): string
	{
		return dirname(__DIR__, 2);
	}
}
