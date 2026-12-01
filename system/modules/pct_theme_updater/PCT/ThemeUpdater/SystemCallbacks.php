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

/**
 * Hook targets.
 *
 * Class and method names are fixed: the registration Contao has cached from
 * earlier versions calls them on every request, front end included, so they
 * must exist and must stay parsable with PHP 7.4. None of them does anything.
 */
class SystemCallbacks
{
	/**
	 * initializeSystem hook
	 */
	public function initializeSystemCallback(): void
	{
	}

	/**
	 * parseTemplate hook
	 *
	 * @param object $template
	 */
	public function injectScripts($template = null): void
	{
	}

	/**
	 * executePostActions hook
	 *
	 * @param string $action
	 * @param object $dc
	 */
	public function executePostActionsCallback($action = null, $dc = null): void
	{
	}
}
