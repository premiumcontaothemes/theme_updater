<?php

/**
 * Eclipse X theme updater for Contao
 *
 * @copyright   Seamedia GmbH
 * @license     Proprietary. Use only as part of a licensed Eclipse X installation.
 * @author      Seamedia GmbH
 * @package     pct_theme_updater
 */

$path = \Contao\System::getContainer()->getParameter('kernel.project_dir') . '/' . (defined('PCT_THEME_UPDATER_PATH') ? PCT_THEME_UPDATER_PATH : 'system/modules/pct_theme_updater');

$classMap = array
(
	// Compatibility hulls (PHP 7.4 parsable, see specification 4.1)
	'PCT\ThemeUpdater'                  => $path . '/PCT/ThemeUpdater.php',
	'PCT\ThemeUpdater\SystemCallbacks'  => $path . '/PCT/ThemeUpdater/SystemCallbacks.php',
	'PCT\ThemeUpdater\Maintenance'      => $path . '/PCT/ThemeUpdater/Maintenance.php',
	// Logic (PHP 8.1, only loaded behind the gate)
	'PCT\ThemeUpdater\Controller'       => $path . '/PCT/ThemeUpdater/Controller.php',
	'PCT\ThemeUpdater\MaintenanceJobs'  => $path . '/PCT/ThemeUpdater/MaintenanceJobs.php',
	'PCT\ThemeUpdater\Api'              => $path . '/PCT/ThemeUpdater/Api.php',
	'PCT\ThemeUpdater\Manifest'         => $path . '/PCT/ThemeUpdater/Manifest.php',
	'PCT\ThemeUpdater\License'          => $path . '/PCT/ThemeUpdater/License.php',
	'PCT\ThemeUpdater\Preflight'        => $path . '/PCT/ThemeUpdater/Preflight.php',
	'PCT\ThemeUpdater\Installer'        => $path . '/PCT/ThemeUpdater/Installer.php',
	'PCT\ThemeUpdater\Migrations'       => $path . '/PCT/ThemeUpdater/Migrations.php',
	'PCT\ThemeUpdater\Tasks'            => $path . '/PCT/ThemeUpdater/Tasks.php',
	'PCT\ThemeUpdater\SelfUpdater'      => $path . '/PCT/ThemeUpdater/SelfUpdater.php',
);

// While an old client copies the new module file by file (specification 6.2)
// this map may already exist next to missing class files. Composer's loader
// would include them unchecked and raise a warning, so class_exists() has to
// stay a silent guard: register only files that are present.
$loader = new \Composer\Autoload\ClassLoader();
$loader->addClassMap(array_filter($classMap, 'is_file'));
$loader->register();
