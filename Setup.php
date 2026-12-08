<?php

namespace Hampel\MediaCategoryNav;

use Hampel\MediaCategoryNav\Search\FoldedTitles;
use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;
use XF\Db\Schema\Alter;

class Setup extends AbstractSetup
{
	use StepRunnerInstallTrait;
	use StepRunnerUpgradeTrait;
	use StepRunnerUninstallTrait;

	// ################################ INSTALL ##################

	/**
	 * @return void
	 */
	public function installStep1()
	{
		$this->schemaManager()->alterTable('xf_mg_category', function (Alter $table)
		{
			// twice the title's 100, since a folded letter can become two
			$table->addColumn(FoldedTitles::COLUMN, 'varchar', 200)->setDefault('');
		});
	}

	/**
	 * Fills the column here rather than in a queued job, so search works the moment the add-on is
	 * installed. A few thousand titles take well under a second.
	 *
	 * @return void
	 */
	public function installStep2()
	{
		FoldedTitles::rebuildAll();
	}

	// ################################ UNINSTALL ##################

	/**
	 * @return void
	 */
	public function uninstallStep1()
	{
		$this->schemaManager()->alterTable('xf_mg_category', function (Alter $table)
		{
			$table->dropColumns([FoldedTitles::COLUMN]);
		});
	}
}
