<?php

/**
 * Eclipse X theme updater for Contao
 *
 * @copyright   Seamedia GmbH
 * @license     Proprietary. Use only as part of a licensed Eclipse X installation.
 * @author      Seamedia GmbH
 * @package     pct_theme_updater
 */

use Contao\System;

/**
 * Constants (both names are read by customer code and must stay)
 */
if (!defined('PCT_THEME_UPDATER'))
{
	define('PCT_THEME_UPDATER', '5.2.0');
}
if (!defined('PCT_THEME_UPDATER_PATH'))
{
	define('PCT_THEME_UPDATER_PATH', 'system/modules/pct_theme_updater');
}

// Absolute include: Contao copies this file verbatim into the cached config
// bundle under var/cache, so a relative include would point to the wrong directory there.
include_once System::getContainer()->getParameter('kernel.project_dir') . '/' . PCT_THEME_UPDATER_PATH . '/config/autoload.php';

/**
 * Defaults (customers override them in localconfig.php)
 */
// Old localconfig files spell the theme keys "eclipseX"; lower-case them so the
// customer's values replace the defaults instead of sitting next to them
if (isset($GLOBALS['PCT_THEME_UPDATER']['THEMES']) && is_array($GLOBALS['PCT_THEME_UPDATER']['THEMES']))
{
	$GLOBALS['PCT_THEME_UPDATER']['THEMES'] = array_change_key_case($GLOBALS['PCT_THEME_UPDATER']['THEMES'], CASE_LOWER);
}

// Recursive: a customer may override a single THEMES key in localconfig.php
$GLOBALS['PCT_THEME_UPDATER'] = array_replace_recursive(
	array
	(
		'api_url'                            => 'https://api.premium-contao-themes.com',
		'config_url'                         => 'https://update.premium-contao-themes.com/updater_pro.json',
		'updater_api_url'                    => 'https://update.premium-contao-themes.com/updater.php',
		'tmpFolder'                          => 'system/tmp/pct_theme_updater',
		'logFile'                            => 'var/pct_themeupdater_log.json',
		'debug'                              => false,
		'subdomain_is_registration_domain'   => false,
		'min_memory_limit'                   => 512,
		'THEMES'                             => array
		(
			'eclipsex' => array
			(
				'label'      => 'Eclipse X',
				'product_id' => 158,
			),
			'eclipsex_cc' => array
			(
				'label'      => 'Eclipse X + CustomCatalog',
				'product_id' => 163,
			),
		),
	),
	is_array($GLOBALS['PCT_THEME_UPDATER'] ?? null) ? $GLOBALS['PCT_THEME_UPDATER'] : array()
);

/**
 * Back end module (no "tables" entry, see specification 5.2)
 */
$GLOBALS['BE_MOD']['system']['pct_theme_updater'] = array
(
	'callback'   => 'PCT\ThemeUpdater',
	'icon'       => PCT_THEME_UPDATER_PATH . '/assets/icon.svg',
	'stylesheet' => PCT_THEME_UPDATER_PATH . '/assets/backend.css',
	'javascript' => PCT_THEME_UPDATER_PATH . '/assets/backend.js',
);

/**
 * Maintenance
 */
$GLOBALS['TL_MAINTENANCE'][] = 'PCT\ThemeUpdater\Maintenance';

/**
 * Hooks (names kept so that the cached legacy registration keeps resolving; all no-ops)
 */
$GLOBALS['TL_HOOKS']['initializeSystem'][]   = array('PCT\ThemeUpdater\SystemCallbacks', 'initializeSystemCallback');
$GLOBALS['TL_HOOKS']['parseTemplate'][]      = array('PCT\ThemeUpdater\SystemCallbacks', 'injectScripts');
$GLOBALS['TL_HOOKS']['executePostActions'][] = array('PCT\ThemeUpdater\SystemCallbacks', 'executePostActionsCallback');
