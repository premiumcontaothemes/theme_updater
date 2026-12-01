<?php

/**
 * Eclipse X theme updater for Contao
 *
 * @copyright   Seamedia GmbH
 * @license     Proprietary. Use only as part of a licensed Eclipse X installation.
 * @author      Seamedia GmbH
 * @package     pct_theme_updater
 */

namespace PCT\ThemeUpdater;

use Contao\BackendUser;
use Contao\CoreBundle\ContaoCoreBundle;
use Contao\Input;
use Contao\MaintenanceModuleInterface;
use Contao\System;

/**
 * Maintenance module hull.
 *
 * Contao calls every TL_MAINTENANCE entry for every user with maintenance
 * rights, so this class guards admin access itself. The class name is fixed
 * for compatibility with the cached registration; PHP 7.4 parsable, and no
 * other class of this module is touched before the environment gate. The gate
 * is deliberately not shared with PCT\ThemeUpdater: during an old client's
 * self-update the two hulls can briefly come from different versions.
 */
class Maintenance implements MaintenanceModuleInterface
{
	/**
	 * Lowest supported Contao version (major.minor), kept equal to PCT\ThemeUpdater::MIN_CONTAO
	 */
	const MIN_CONTAO = '5.3';

	/**
	 * Form id of the jobs form, kept equal to MaintenanceJobs::FORM_ID (the
	 * constant of that class must not be read before the gate)
	 */
	const FORM_ID = 'pct_themeupdater_jobs';

	/**
	 * Every class the jobs may load (a partial copy of an old client's
	 * self-update may lack any of them, 6.2); kept equal to
	 * PCT\ThemeUpdater::LOGIC_CLASSES, which this hull must not read
	 *
	 * @var string[]
	 */
	const LOGIC_CLASSES = array(
		'PCT\ThemeUpdater\Controller',
		'PCT\ThemeUpdater\MaintenanceJobs',
		'PCT\ThemeUpdater\Api',
		'PCT\ThemeUpdater\Manifest',
		'PCT\ThemeUpdater\License',
		'PCT\ThemeUpdater\Preflight',
		'PCT\ThemeUpdater\Installer',
		'PCT\ThemeUpdater\Migrations',
		'PCT\ThemeUpdater\Tasks',
		'PCT\ThemeUpdater\SelfUpdater',
	);

	/**
	 * @return bool
	 */
	public static function isEnvironmentSupported()
	{
		if (PHP_VERSION_ID < 80100 || !class_exists('Contao\CoreBundle\ContaoCoreBundle'))
		{
			return false;
		}

		if (!preg_match('/^v?(\d+)\.(\d+)/', ContaoCoreBundle::getVersion(), $matches))
		{
			return false;
		}

		return version_compare($matches[1] . '.' . $matches[2], self::MIN_CONTAO, '>=');
	}

	/**
	 * Active while the own form is being submitted by someone who may use it
	 * (Contao then shows only this module's output); never for a user whose
	 * run() stays empty, or the whole maintenance page would go blank.
	 *
	 * @return bool
	 */
	public function isActive()
	{
		return Input::post('FORM_SUBMIT') === self::FORM_ID && self::isEnvironmentSupported() && BackendUser::getInstance()->isAdmin && $this->isComplete();
	}

	/**
	 * Every class, the sibling hull (its VERSION constant) and the template the
	 * jobs screen needs; a partial copy of an old client's self-update (6.2)
	 * may lack any of them.
	 *
	 * @return bool
	 */
	protected function isComplete()
	{
		if (!class_exists('PCT\ThemeUpdater'))
		{
			return false;
		}

		foreach (self::LOGIC_CLASSES as $class)
		{
			if (!class_exists($class))
			{
				return false;
			}
		}

		$path = defined('PCT_THEME_UPDATER_PATH') ? PCT_THEME_UPDATER_PATH : 'system/modules/pct_theme_updater';

		return is_file(System::getContainer()->getParameter('kernel.project_dir') . '/' . $path . '/templates/be_themeupdater_maintenance.html5');
	}

	/**
	 * @return string
	 */
	public function run()
	{
		if (!self::isEnvironmentSupported() || !BackendUser::getInstance()->isAdmin)
		{
			return '';
		}

		// Silent during a partial copy of an old client's self-update (6.2)
		if (!$this->isComplete())
		{
			return '';
		}

		$this->ensurePublicAssets();

		$jobs = new MaintenanceJobs();

		return $jobs->render();
	}

	/**
	 * The jobs screen loads the module stylesheet from system/modules
	 * (MaintenanceJobs::render()), so it needs the same public link as the
	 * module page (6.2/4a); nothing else on this page creates it.
	 *
	 * Deliberately duplicated instead of calling the sibling hull: during an
	 * old client's self-update the two hulls can briefly come from different
	 * versions (see the class comment). Silent on failure - the module page
	 * logs the same cause.
	 */
	protected function ensurePublicAssets(): void
	{
		try
		{
			$container = System::getContainer();
			$request = $container->get('request_stack')->getCurrentRequest();

			// Only a rendering GET, never the jobs POST
			if ($request !== null && $request->isMethod('GET'))
			{
				SelfUpdater::ensurePublicAssetsLink(
					(string) $container->getParameter('kernel.project_dir'),
					(string) $container->getParameter('contao.web_dir')
				);
			}
		}
		catch (\Throwable $exception)
		{
			// The maintenance page of the whole installation must never break over this
		}
	}
}
