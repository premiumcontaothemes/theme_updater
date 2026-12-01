<?php

/**
 * Eclipse X theme updater for Contao
 *
 * @copyright   Seamedia GmbH
 * @license     Proprietary. Use only as part of a licensed Eclipse X installation.
 * @author      Seamedia GmbH
 * @package     pct_theme_updater
 */

namespace PCT;

use Contao\Automator;
use Contao\BackendModule;
use Contao\BackendTemplate;
use Contao\BackendUser;
use Contao\Controller;
use Contao\CoreBundle\ContaoCoreBundle;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Contao\StringUtil;
use Contao\System;

/**
 * Back end module hull.
 *
 * The class name is fixed for compatibility with the registration Contao has
 * cached from earlier versions. This file must stay parsable with PHP 7.4 and
 * must not touch any other class of this module before the environment gate
 * has passed: the class map would autoload PHP 8.1 code on older runtimes.
 */
class ThemeUpdater extends BackendModule
{
	/**
	 * Module version, the only source of truth (the PCT_THEME_UPDATER constant
	 * may still hold the previous version until the config cache is purged).
	 */
	const VERSION = '5.2.0';

	/**
	 * Lowest supported Contao version (major.minor), kept equal to Maintenance::MIN_CONTAO
	 */
	const MIN_CONTAO = '5.3';

	/**
	 * Query parameter of the one reload after an OPcache reset (#10)
	 */
	const OPCACHE_RELOAD = 'opcache_reset';

	/**
	 * @var string
	 */
	protected $strTemplate = 'be_themeupdater_notice';

	/**
	 * Every class the controller may load; a partial copy of an old client's
	 * self-update (6.2) may lack any of them, and the class map only registers
	 * files that exist. Kept as a literal list: the hull may not read the map.
	 *
	 * @var string[]
	 */
	/**
	 * The classes the self-update itself needs; with these present a partial
	 * copy can repair itself (6.2, "Kopie abgebrochen")
	 *
	 * @var string[]
	 */
	const REPAIR_CLASSES = array(
		'PCT\ThemeUpdater\Controller',
		'PCT\ThemeUpdater\Api',
		'PCT\ThemeUpdater\Manifest',
		'PCT\ThemeUpdater\License',
		'PCT\ThemeUpdater\Preflight',
		'PCT\ThemeUpdater\Installer',
		'PCT\ThemeUpdater\SelfUpdater',
	);

	/**
	 * Every template of the module; a missing one means an incomplete copy
	 * (kept equal to the templates folder by a test)
	 *
	 * @var string[]
	 */
	const ALL_TEMPLATES = array(
		'be_themeupdater',
		'be_themeupdater_access_denied',
		'be_themeupdater_choose_product',
		'be_themeupdater_done',
		'be_themeupdater_enter_theme_license',
		'be_themeupdater_error',
		'be_themeupdater_maintenance',
		'be_themeupdater_manual_adjustment',
		'be_themeupdater_notice',
		'be_themeupdater_progress',
		'be_themeupdater_ready',
		'be_themeupdater_self_update',
		'be_themeupdater_subdomain_error',
		'be_themeupdater_version_conflict',
	);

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
	 * Whether the runtime may load the PHP 8.1 part of the module
	 *
	 * @return bool
	 */
	public static function isEnvironmentSupported()
	{
		if (PHP_VERSION_ID < 80100 || !class_exists('Contao\CoreBundle\ContaoCoreBundle'))
		{
			return false;
		}

		// Compare major.minor only: pre-release and dev suffixes must not lock the module
		if (!preg_match('/^v?(\d+)\.(\d+)/', ContaoCoreBundle::getVersion(), $matches))
		{
			return false;
		}

		return version_compare($matches[1] . '.' . $matches[2], self::MIN_CONTAO, '>=');
	}

	/**
	 * @return string
	 */
	public function generate()
	{
		if (!BackendUser::getInstance()->isAdmin)
		{
			throw new AccessDeniedException('Only administrators may use the theme updater.');
		}

		if (!self::isEnvironmentSupported())
		{
			return $this->renderNotice('version_conflict');
		}

		$repair = $this->bootstrap();

		// Guard for partial copies during an old client's self-update (6.2): the
		// class map only registers files that exist. With the self-update classes
		// present the module offers to install the release again (repair), with
		// less than that it can only report the state.
		foreach (self::LOGIC_CLASSES as $class)
		{
			if (!class_exists($class))
			{
				$repair = true;
				break;
			}
		}

		foreach (self::ALL_TEMPLATES as $template)
		{
			if (!$this->hasTemplate($template))
			{
				$repair = true;
				break;
			}
		}

		if ($repair)
		{
			// Within opcache.revalidate_freq after an old client's copy the OPcache can
			// still serve old files and the old class map, so a complete copy looks
			// incomplete (#10). A real one stays so after the reload
			$this->reloadWithFreshOpcache();

			foreach (self::REPAIR_CLASSES as $class)
			{
				if (!$this->loadClass($class))
				{
					return $this->renderNotice('incomplete');
				}
			}
		}

		$controller = new ThemeUpdater\Controller($repair);

		return $controller->run();
	}

	/**
	 * Required by the parent class; the module renders through generate().
	 */
	protected function compile(): void
	{
	}

	/**
	 * First admin call after a self-update (specification 6.2/4): the cached
	 * config still defines the previous version, so the internal cache is
	 * purged and the page reloaded; with a current cache the files of earlier
	 * versions are removed, and the module's own public assets link is
	 * created when it is missing or leads nowhere. The documented exception from "mutation
	 * only per POST": all three only touch the module's own state.
	 *
	 * Returns true when the module files themselves are inconsistent, and when
	 * the class map did not know SelfUpdater before this method loaded it from
	 * its file - in both cases generate() renders the repair mode (6.2).
	 *
	 * @return bool
	 */
	protected function bootstrap()
	{
		$this->ensurePublicAssets();

		$container = System::getContainer();
		$cacheDir = $container->getParameter('kernel.cache_dir');
		$cachedConfig = $cacheDir . '/contao/config/config.php';
		$cachedLanguages = $cacheDir . '/contao/languages';

		// Aborted purge (6.2/4b, specification version 8, BUGS.md 29): Contao clears
		// config, dca, languages and sql in this order and writes the language cache
		// only in its warmer, after the config. A language cache without a cached
		// config is the rest of a purge that was cut off (the old client purges after
		// its copy); it lacks the keys of this module. Independent of the constant.
		// No loop: reload only when the purge really removed it; otherwise one error
		// line per call and the page is served with the texts that are there.
		if (!$this->cachedConfigExists($cachedConfig) && $this->cachedDirExists($cachedLanguages))
		{
			$failure = '';

			try
			{
				$this->purgeInternalCache();
			}
			catch (\Throwable $exception)
			{
				$failure = ' ' . $exception->getMessage();
			}

			if (!$this->cachedDirExists($cachedLanguages))
			{
				$this->reloadModulePage();
			}

			$this->logBootstrapError('A stale language cache without a cached config was found, and purging the internal cache did not remove it.' . $failure, __METHOD__);
		}

		$cachedVersion = $this->cachedVersion();

		if ($cachedVersion === null || $cachedVersion === self::VERSION)
		{
			// Read before this method loads anything itself: the require_once below
			// defines SelfUpdater, and generate() must still judge the repair mode by
			// the class map as it was. Read after ensurePublicAssets(), whose own
			// require_once is the side effect named in the repair mode of 6.2
			$known = $this->classIsKnown('PCT\ThemeUpdater\SelfUpdater');

			// Loaded from its file rather than guarded with class_exists() (6.2/2):
			// during the transition the class map can still be the old client's, and a
			// silent guard would leave the files of the previous version behind
			// The first call after an old client's self-update (#10): it copied the new
			// files without resetting the OPcache, so this request may run old and new
			// code side by side
			if ($this->loadClass('PCT\ThemeUpdater\SelfUpdater') && $this->cleanupLegacyFiles())
			{
				$this->reloadWithFreshOpcache();
			}

			// Not false: had the class map not known the class, generate() would have
			// started the repair mode over it, and the require_once above must not take
			// that away
			return !$known;
		}

		// A mismatch without a cached config comes from the files themselves (an old
		// config.php next to new classes, 6.2): a purge changes nothing, a reload would loop
		if (!$this->cachedConfigExists($cachedConfig))
		{
			// Unless this is the module's own self-update, which purges the cached config
			// itself: then the constant is newer than the running code, because the old
			// code can still come from the opcode cache until it revalidates (5.3). That
			// is told apart from an aborted copy by the VERSION literal on disk: equal to
			// the constant means only the opcode cache lags behind, older means the file
			// was not copied yet, which is the incomplete copy of 6.2 with its repair mode
			if (self::isVersionTransition($cachedVersion, self::VERSION) && $this->fileVersion() === $cachedVersion)
			{
				return false;
			}

			// Before the error line: within the OPcache window this is no incomplete copy (#10)
			$this->reloadWithFreshOpcache();

			$this->logBootstrapError(sprintf('The module files define version %s while the code is %s; the copy of the module seems incomplete.', $cachedVersion, self::VERSION), __METHOD__);

			return true;
		}

		try
		{
			$this->purgeInternalCache();
		}
		catch (\Throwable $exception)
		{
			$this->logBootstrapError('Could not purge the internal cache after the self-update: ' . $exception->getMessage(), __METHOD__);
		}

		// Reload only when the purge really removed the stale cache; the module works either way (5.3, VERSION constant)
		if ($this->cachedConfigExists($cachedConfig))
		{
			return false;
		}

		$this->reloadModulePage();
	}

	/**
	 * Contao's internal cache purge (config, dca, languages, sql). A method of its
	 * own so the decisions around it can be tested without the framework.
	 */
	protected function purgeInternalCache(): void
	{
		// The files leave the OPcache first: with enable_file_override it would still
		// report them as present, and Contao would include them (#10, as in #6)
		$this->invalidateOpcache((string) System::getContainer()->getParameter('kernel.cache_dir'));
		(new Automator())->purgeInternalCache();
	}

	/**
	 * Load the module page again, now without the stale cache. Ends the request
	 * (Contao's redirect throws); declared in the docblock only, the file must
	 * stay parseable by PHP 7.4 (4.1).
	 *
	 * The reload runs the module files from disk (#10): they are invalidated
	 * right away, as a reset only takes effect once no other request is
	 * running. It is marked for reloadWithFreshOpcache().
	 *
	 * @return never
	 */
	protected function reloadModulePage(): void
	{
		$this->invalidateOpcache($this->moduleDir());
		$this->resetOpcache();

		Controller::redirect(System::getContainer()->get('router')->generate('contao_backend', array('do' => 'pct_theme_updater', self::OPCACHE_RELOAD => '1')));
	}

	/**
	 * Load the page once more with a fresh OPcache (#10). Only on a rendering
	 * GET, and never on a request that already is a reload of this hull.
	 */
	protected function reloadWithFreshOpcache(): void
	{
		$request = System::getContainer()->get('request_stack')->getCurrentRequest();

		if ($request !== null && $request->isMethod('GET') && !$request->query->has(self::OPCACHE_RELOAD))
		{
			$this->reloadModulePage();
		}
	}

	/**
	 * Whether the version of the module files is newer than the version of the
	 * running code. Only then is a mismatch a transition that the next request
	 * resolves by itself; an older or unreadable version means the files are
	 * inconsistent and the repair mode belongs to it.
	 *
	 * @param string|null $cachedVersion
	 * @param string      $codeVersion
	 *
	 * @return bool
	 */
	public static function isVersionTransition($cachedVersion, $codeVersion)
	{
		// \z, not $: a trailing newline would otherwise pass the format check
		$pattern = '/^[0-9]+(?:\.[0-9]+)*(?:[.-][A-Za-z0-9]+)*\z/';

		if (!is_string($cachedVersion) || !preg_match($pattern, $cachedVersion) || !preg_match($pattern, $codeVersion))
		{
			return false;
		}

		return version_compare($cachedVersion, $codeVersion, '>');
	}

	/**
	 * The VERSION literal as this file carries it on disk, read without
	 * executing it: it names the version that was really copied, while
	 * self::VERSION names the one the runtime currently holds.
	 * Null when the file cannot be read or does not hold exactly one literal.
	 *
	 * @return string|null
	 */
	protected function fileVersion()
	{
		$source = @file_get_contents($this->moduleDir() . '/PCT/ThemeUpdater.php');

		if (!is_string($source) || !preg_match_all("/const\s+VERSION\s*=\s*'([^']*)'\s*;/", $source, $matches))
		{
			return null;
		}

		$versions = array_values(array_unique($matches[1]));

		return count($versions) === 1 ? $versions[0] : null;
	}

	/**
	 * Whether the class map resolves a class of this module. Read by the
	 * bootstrap before it loads anything itself: generate() decides the repair
	 * mode by this state, and that decision must not change just because the
	 * cleanup of 6.2/4 needed the class.
	 *
	 * @param string $class
	 *
	 * @return bool
	 */
	protected function classIsKnown($class)
	{
		return class_exists($class);
	}

	/**
	 * A class of this module, loaded from its file if the class map does not
	 * know it yet: after an interrupted copy the new classes may sit next to
	 * the old config/autoload.php (6.2), and the repair must still reach them.
	 * Only after the environment gate: the files are PHP 8.1.
	 *
	 * @param string $class
	 *
	 * @return bool
	 */
	protected function loadClass($class)
	{
		if (class_exists($class))
		{
			return true;
		}

		$file = $this->moduleDir() . '/' . str_replace('\\', '/', $class) . '.php';

		if (!is_file($file))
		{
			return false;
		}

		require_once $file;

		return class_exists($class, false);
	}

	/**
	 * Checked twice around the purge, with a fresh stat each time.
	 *
	 * @param string $path
	 *
	 * @return bool
	 */
	protected function cachedConfigExists($path)
	{
		clearstatcache(true, $path);

		return is_file($path);
	}

	/**
	 * Like cachedConfigExists() for a cache folder (6.2/4b, aborted purge).
	 *
	 * @param string $path
	 *
	 * @return bool
	 */
	protected function cachedDirExists($path)
	{
		clearstatcache(true, $path);

		return is_dir($path);
	}

	/**
	 * The version constant as the (possibly cached, 6.2) config defined it.
	 * Read dynamically: the constant is a runtime fact, not a compile-time one.
	 *
	 * @return string|null
	 */
	protected function cachedVersion()
	{
		$name = 'PCT_THEME_UPDATER';

		return defined($name) ? (string) constant($name) : null;
	}

	/**
	 * Link the module's own assets folder into the public directory when the
	 * link is missing or leads nowhere (6.2/4a). Contao creates it only in
	 * its symlink rebuild;
	 * after an old client has copied the new module the backend assets answer
	 * 404 and the ajax chain of 4.5 cannot start. This is the earliest moment
	 * the new code can repair it; the rebuild in clear_cache (4.5) comes
	 * several screens later. See SelfUpdater::ensurePublicAssetsLink().
	 */
	protected function ensurePublicAssets(): void
	{
		try
		{
			$container = System::getContainer();
			$request = $container->get('request_stack')->getCurrentRequest();

			// Only a rendering GET: the ajax steps post to this same back end URL, so a
			// failing link would otherwise be retried and logged on every step of a run
			if ($request === null || !$request->isMethod('GET'))
			{
				return;
			}

			// Not class_exists(): after an interrupted copy the new classes sit next to an
			// old config/autoload.php that does not know them (6.2), and the repair screen
			// needs its assets like any other screen. Side effect, deliberate: the
			// require_once makes this one class present for the repair check in
			// generate() as well, so a stale class map alone no longer starts the repair
			// mode for it - the file is there, only the map is old
			if (!$this->loadClass('PCT\ThemeUpdater\SelfUpdater'))
			{
				return;
			}

			$created = ThemeUpdater\SelfUpdater::ensurePublicAssetsLink(
				(string) $container->getParameter('kernel.project_dir'),
				(string) $container->getParameter('contao.web_dir')
			);

			if ($created)
			{
				$this->logBootstrapInfo('Linked the assets of the theme updater into the public directory.', __METHOD__);
			}
		}
		catch (\Throwable $exception)
		{
			// A failure leaves the screen unstyled but must never break the page. It is
			// logged on every module page until it is fixed: nothing of the module could
			// remember it before the controller runs
			$this->logBootstrapError('Could not link the assets of the theme updater into the public directory: ' . $exception->getMessage(), __METHOD__);
		}
	}

	/**
	 * @return bool whether files of an earlier version were removed, all of them without failure
	 */
	protected function cleanupLegacyFiles()
	{
		try
		{
			$removed = ThemeUpdater\SelfUpdater::cleanupLegacyFiles((string) System::getContainer()->getParameter('kernel.project_dir'));
		}
		catch (\Throwable $exception)
		{
			$this->logBootstrapError('Could not remove the files of the previous updater version: ' . $exception->getMessage(), __METHOD__);

			return false;
		}

		if ($removed === array())
		{
			return false;
		}

		$this->logBootstrapInfo('Removed the files of the previous updater version: ' . implode(', ', $removed), __METHOD__);

		return true;
	}

	/**
	 * Installer::resetOpcache() (#6), loaded from its file like SelfUpdater: the
	 * class map can still be the old client's. Without the right to reset the
	 * reload runs as before.
	 */
	protected function resetOpcache(): void
	{
		if ($this->loadClass('PCT\ThemeUpdater\Installer'))
		{
			ThemeUpdater\Installer::resetOpcache();
		}
	}

	/**
	 * Installer::invalidateOpcacheDirectory() (#6), loaded like resetOpcache()
	 *
	 * @param string $dir
	 */
	protected function invalidateOpcache($dir): void
	{
		if ($this->loadClass('PCT\ThemeUpdater\Installer'))
		{
			ThemeUpdater\Installer::invalidateOpcacheDirectory($dir);
		}
	}

	/**
	 * The reporting method is passed in, not taken from __METHOD__ here: it
	 * ends up in tl_log.func, where it names the cause (4.5, house style of
	 * PCT\ThemeUpdater\Controller). Logging never breaks the page.
	 *
	 * @param string $message
	 * @param string $method
	 */
	protected function logBootstrapInfo($message, $method): void
	{
		try
		{
			$logger = System::getContainer()->get('monolog.logger.contao.general');

			if ($logger instanceof \Psr\Log\LoggerInterface)
			{
				$logger->info($message, array('contao' => new \Contao\CoreBundle\Monolog\ContaoContext($method, \Contao\CoreBundle\Monolog\ContaoContext::GENERAL)));
			}
		}
		catch (\Throwable $exception)
		{
			// A missing or failing logger must not take the back end page with it
		}
	}

	/**
	 * @param string $message
	 * @param string $method
	 */
	protected function logBootstrapError($message, $method): void
	{
		try
		{
			$logger = System::getContainer()->get('monolog.logger.contao.error');

			if ($logger instanceof \Psr\Log\LoggerInterface)
			{
				$logger->error($message, array('contao' => new \Contao\CoreBundle\Monolog\ContaoContext($method, \Contao\CoreBundle\Monolog\ContaoContext::ERROR)));
			}
		}
		catch (\Throwable $exception)
		{
			// See logBootstrapInfo()
		}
	}

	/**
	 * @param string $key
	 *
	 * @return string
	 */
	protected function renderNotice($key)
	{
		System::loadLanguageFile('default');

		$lang = $GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['notice'][$key] ?? null;

		// The language files may be missing as well in a partial copy (6.2)
		if (!is_array($lang))
		{
			$lang = $key === 'incomplete'
				? array('Theme updater incomplete', 'The module files are incomplete. Please run the self-update again or reinstall the module.')
				: array('Contao version not supported', 'The theme updater requires Contao 5.3 or later and PHP 8.1 or later. Please update Contao first.');
		}

		$headline = (string) ($lang[0] ?? '');
		$message = (string) ($lang[1] ?? '');

		if (!$this->hasTemplate($this->strTemplate))
		{
			// Same markup as the template, without depending on it
			return '<div class="tl_theme_updater tl_theme_updater_notice"><h2 class="sub_headline">' . StringUtil::specialchars($headline) . '</h2><div class="tl_message"><p class="tl_info">' . StringUtil::specialchars($message) . '</p></div><p class="tl_theme_updater_version">' . StringUtil::specialchars(self::VERSION) . '</p></div>';
		}

		$template = new BackendTemplate($this->strTemplate);
		$template->headline = $headline;
		$template->message = $message;
		$template->version = self::VERSION;

		return $template->parse();
	}

	/**
	 * Whether a template of this module exists as a file; Contao throws for a
	 * missing one, so the hull checks first.
	 *
	 * @param string $name
	 *
	 * @return bool
	 */
	protected function hasTemplate($name)
	{
		return is_file($this->moduleDir() . '/templates/' . $name . '.html5');
	}

	/**
	 * @return string
	 */
	protected function moduleDir()
	{
		$path = defined('PCT_THEME_UPDATER_PATH') ? PCT_THEME_UPDATER_PATH : 'system/modules/pct_theme_updater';

		return System::getContainer()->getParameter('kernel.project_dir') . '/' . $path;
	}
}
