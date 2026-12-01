<?php

/**
 * Eclipse X theme updater for Contao
 *
 * @copyright   Seamedia GmbH
 * @license     Proprietary. Use only as part of a licensed Eclipse X installation.
 * @author      Seamedia GmbH
 * @package     pct_theme_updater
 */

declare(strict_types=1);

namespace PCT\ThemeUpdater;

use Contao\Automator;
use Contao\BackendTemplate;
use Contao\BackendUser;
use Contao\Config;
use Contao\Controller as ContaoController;
use Contao\CoreBundle\ContaoCoreBundle;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\Exception\InvalidRequestTokenException;
use Contao\CoreBundle\Exception\ResponseException;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Migration\CommandCompiler;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\Date;
use Contao\Environment;
use Contao\Input;
use Contao\Message;
use Contao\StringUtil;
use Contao\System;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\ComparatorConfig;
use PCT\ThemeUpdater;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\CacheClearer\CacheClearerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Csrf\CsrfToken;

/**
 * The back end flow: pre-checks of 4.4 on every call, then one method per
 * status of the state machine in 4.5. GET renders, every mutation needs a
 * POST with a valid request token.
 */
final class Controller
{
	public const MODULE = 'pct_theme_updater';

	public const THEME_VERSION_FILE = 'var/pct_theme_version';

	public const CHANGELOG_FILE = 'templates/changelog.txt';

	/**
	 * Deleted by the final step so pct_theme_settings re-validates the license (4.3)
	 */
	public const VALIDATION_FILE = 'var/pct_validation';

	/**
	 * Session keys that survive the final step: the licenses (the next call
	 * reduces the state anyway) and the skipped modules for the done screen
	 */
	public const KEEP_AFTER_DONE = ['license', 'updater_license', 'key', 'license_type', 'products', 'skipped_modules', 'symlinks_failed'];

	/**
	 * Session keys of a previous run that "Update started" clears. The
	 * dropped new_module_dirs is not listed: only this module ever wrote it
	 * and it was never shipped. updater_status stays, because an old client's
	 * session can still carry it after the self-update (4.3).
	 */
	public const PROGRESS_KEYS = ['status', 'file', 'unzipped', 'errors', 'BREADCRUMB', 'skipped_modules', 'start_version', 'symlinks_failed', 'updater_status'];

	/**
	 * Progress steps in order (the last one is never marked completed)
	 */
	public const STEPS = ['loading', 'unzip', 'copy_files', 'clear_cache', 'db_update_modules', 'manual_adjustment'];

	/**
	 * Session status once the package has been downloaded (4.5)
	 */
	public const FILE_CREATED = 'FILE_CREATED';

	/**
	 * Session status once files and database are updated (4.5): the default
	 * path must not restart the installation
	 */
	public const INSTALLED = 'INSTALLED';

	/**
	 * Form id of the automatic step POST (5.2)
	 */
	public const STEP_FORM = 'theme_updater_step';

	/**
	 * Form id of the order number form (4.5)
	 */
	public const LICENSE_FORM = 'theme_updater_license';

	/**
	 * @var array<string, mixed>
	 */
	private readonly array $config;

	private readonly string $projectDir;

	private readonly Request $request;

	private readonly License $license;

	private readonly Api $api;

	/**
	 * Host as Contao sees it (without port), sent with the theme license
	 */
	private readonly string $rawHost;

	/**
	 * Normalised host (4.4/4): subdomain rule and updater license
	 */
	private readonly string $host;

	private ?Manifest $manifest = null;

	private string $localVersion = '';

	/**
	 * Pre-check 4.4/7 reached: show the "recommended start version" hint
	 */
	private bool $startVersionHint = false;

	/**
	 * @param bool $repair the module files are incomplete or inconsistent (6.2): only the
	 *                     self-update screen is served, and the current release may be
	 *                     installed again
	 */
	public function __construct(private readonly bool $repair = false)
	{
		$container = System::getContainer();
		$config = $GLOBALS['PCT_THEME_UPDATER'] ?? null;

		$this->config = \is_array($config) ? $config : [];
		$this->projectDir = (string) $container->getParameter('kernel.project_dir');

		$requestStack = $container->get('request_stack');

		if (!$requestStack instanceof RequestStack || $requestStack->getCurrentRequest() === null)
		{
			throw new \RuntimeException('The theme updater needs a request.');
		}

		$this->request = $requestStack->getCurrentRequest();

		if (!$this->request->hasSession())
		{
			throw new \RuntimeException('The theme updater needs a session.');
		}

		// The state lives in the session attributes, not in Contao's back end bag (4.3)
		$this->license = new License($this->projectDir, $this->request->getSession());
		$this->api = Api::create($this->config, ThemeUpdater::VERSION, $this->debugEnabled() ? fn (string $url) => $this->log('API request: ' . $url, Api::class . '::request') : null);
		$this->rawHost = (string) Environment::get('host');
		$this->host = Preflight::normalizeHost($this->rawHost);
	}

	public function run(): string
	{
		System::loadLanguageFile('default');

		$status = Input::get('status');
		$status = \is_string($status) ? $status : '';

		// Reset only touches the module's own state, so the error and subdomain
		// screens rendered before the pre-checks must be able to reach it
		if ($status === 'reset')
		{
			$this->statusReset();
		}

		try
		{
			return $this->dispatch($status);
		}
		catch (IOExceptionInterface $exception)
		{
			// Expected on read-only hosting; the state machine ends on the error screen, not in a 500
			$this->log('File system error: ' . $exception->getMessage(), __METHOD__, true);
			$this->license->addError($this->lang('error', 'filesystem'));
			$this->redirect(['status' => 'error']);
		}
		catch (\InvalidArgumentException $exception)
		{
			// A rejected customer setting (tmpFolder, logFile), already logged with its reason
			$this->license->addError($exception->getMessage());
			$this->redirect(['status' => 'error']);
		}
	}

	private function dispatch(string $status): string
	{
		$this->manifest = $this->api->fetchManifest();

		if ($this->manifest === null)
		{
			if ($this->request->isMethod('POST') && $this->isAjaxRun())
			{
				// The error screen of the following GET must be able to explain the abort (5.2)
				$this->license->addError($this->lang('error', 'manifest'));
				$this->respondJson(false, $this->lang('error', 'manifest'), $this->url(['status' => 'error']));
			}

			return $this->render('error', ['errors' => [$this->lang('error', 'manifest')], 'showLog' => false]);
		}

		$this->localVersion = $this->readLocalThemeVersion();

		// Repair (6.2) or forced self-update (4.4/3): nothing else runs before the module is complete
		if ($this->repair || ($status !== 'self_update' && Preflight::needsSelfUpdate(ThemeUpdater::VERSION, $this->manifest->minClientVersion())))
		{
			return $this->screenSelfUpdate();
		}

		if ($status !== 'self_update' && Preflight::isSubdomain($this->host) && !$this->configFlag('subdomain_is_registration_domain'))
		{
			return $this->render('subdomain_error', ['host' => $this->host]);
		}

		$themeKey = License::themeKeyOf($this->license->license());
		$this->startVersionHint = !\in_array($status, ['done', 'reset'], true) && $this->localVersion !== '' && Preflight::isBelowRecommendedStart($this->localVersion);

		// The self-update screen stays reachable ahead of every later pre-check (4.4/3)
		if ($status !== 'self_update' && $themeKey !== null && !Preflight::isContaoAllowedByManifest(ContaoCoreBundle::getVersion(), $this->manifest->themeContaoVersions($themeKey)))
		{
			return $this->render('version_conflict', [
				'installed' => ContaoCoreBundle::getVersion(),
				'allowed' => $this->manifest->themeContaoVersions($themeKey),
			]);
		}

		return match ($status)
		{
			'' => $this->statusDefault(true),
			'enter_theme_license' => $this->statusEnterThemeLicense(),
			'choose_product' => $this->statusChooseProduct(),
			'enter_updater_license' => $this->statusEnterUpdaterLicense(),
			'ready' => $this->statusReady(),
			'loading' => $this->statusLoading(),
			'installation' => $this->statusInstallation(),
			'manual_adjustment' => $this->statusManualAdjustment(),
			'done' => $this->statusDone(),
			'error' => $this->render('error', ['errors' => self::errorScreenMessages($this->license->errors(), Input::get('reason'), ['session' => $this->lang('error', 'session_failed'), 'prepare' => $this->lang('error', 'prepare_failed')]), 'showLog' => true]),
			'access_denied' => $this->render('access_denied', ['errors' => $this->license->errors()]),
			'subdomain_error' => $this->render('subdomain_error', ['host' => $this->host]),
			'version_conflict' => $this->render('version_conflict', [
				'installed' => ContaoCoreBundle::getVersion(),
				'allowed' => $themeKey === null ? [] : $this->manifest->themeContaoVersions($themeKey),
			]),
			'self_update' => $this->screenSelfUpdate(),
			default => $this->statusDefault(false),
		};
	}

	/**
	 * Where the bare module call goes (4.5, first row). Pure so the state
	 * machine's entry can be tested: an installation state is only honoured
	 * with a known theme, otherwise the task page would bounce back here
	 * for ever; the license flow comes first then.
	 *
	 * @param array<string, mixed>|null $license
	 * @param array<string, mixed>|null $updaterLicense
	 * @param mixed                     $status         the session status, null for an unknown status parameter
	 *
	 * @return 'installation'|'manual_adjustment'|'license'|'error'|'ready'
	 */
	public static function defaultTarget(?array $license, ?array $updaterLicense, mixed $status): string
	{
		$themeKey = License::themeKeyOf($license);

		if ($themeKey !== null && $status === self::FILE_CREATED)
		{
			return 'installation';
		}

		if ($themeKey !== null && $status === self::INSTALLED)
		{
			return 'manual_adjustment';
		}

		if ($license === null || $updaterLicense === null || $themeKey === null)
		{
			return 'license';
		}

		if (!License::isOk($license) || !License::isOk($updaterLicense))
		{
			return 'error';
		}

		return 'ready';
	}

	/**
	 * The bare module call (4.5, first row) and, without the session status
	 * checks, every unknown status.
	 */
	private function statusDefault(bool $bare): never
	{
		$license = $this->license->license();
		$updaterLicense = $this->license->updaterLicense();

		switch (self::defaultTarget($license, $updaterLicense, $bare ? $this->license->get('status') : null))
		{
			// A downloaded package waits for the installation (4.5, session FILE_CREATED without status)
			case 'installation':
				if ($this->packageFile() === null)
				{
					$this->license->addError($this->lang('error', 'file_missing'));
					$this->redirect(['status' => 'error']);
				}

				$this->redirect(['status' => 'installation', 'step' => 'unzip']);

			// Files and database are done: the manual tasks remain (never back into the installation)
			case 'manual_adjustment':
				$this->redirect(['status' => 'manual_adjustment']);

			case 'license':
				// An installation state without a theme cannot be resumed (see defaultTarget())
				$this->license->remove('status');
				$this->redirect(['status' => 'enter_theme_license']);

			case 'error':
				$this->license->addError($this->lang('error', 'license_invalid'));
				$this->redirect(['status' => 'error']);
		}

		$this->license->replaceState(['license' => $license, 'updater_license' => $updaterLicense]);
		$this->redirect(['status' => 'ready']);
	}

	private function statusEnterThemeLicense(): string
	{
		$key = $this->license->themeLicenseKey();

		if ($key === null)
		{
			return $this->enterOrderNumber();
		}

		$response = $this->api->checkLicense($this->rawHost, $key);
		$this->assertLicenseAccepted($response, 'license_invalid');

		$this->license->set('key', $key);
		$this->license->set('license', $response);

		$this->requestProduct($response, null);
	}

	/**
	 * Updater API step 1 for the theme license; resolves a mixed order through
	 * the configured overrides once before showing the choice screen.
	 *
	 * @param array<string, mixed> $license
	 */
	private function requestProduct(array $license, ?string $productId): never
	{
		$answer = $this->api->requestProduct(
			(string) ($license['key'] ?? $this->license->themeLicenseKey()),
			(string) ($license['email'] ?? ''),
			$this->rawHost,
			$productId,
		);
		$this->assertLicenseAccepted($answer, 'license_invalid');

		if (License::hasDownloadData($answer))
		{
			$this->license->set('license', array_merge($license, $answer));
			$this->license->set('license_type', License::themeKeyOf($answer));
			$this->license->remove('products');
			$this->redirect(['status' => 'enter_updater_license']);
		}

		$products = $answer['products'] ?? null;

		if (\is_array($products) && $products !== [])
		{
			$this->license->set('products', array_values($products));

			if ($productId === null)
			{
				$override = License::resolveProductChoice(null, $this->configString('product'), $this->configString('test_product'), array_values($products), $this->themes());

				if ($override !== null)
				{
					$this->requestProduct($license, $override);
				}
			}

			$this->redirect(['status' => 'choose_product']);
		}

		$this->license->addError($this->lang('error', 'no_file'));
		$this->log('Updater API returned neither a file nor products.', __METHOD__, true);
		$this->redirect(['status' => 'error']);
	}

	private function statusChooseProduct(): string
	{
		$products = $this->license->get('products');
		$license = $this->license->license();

		if (!\is_array($products) || $products === [] || $license === null)
		{
			$this->redirect(['status' => 'enter_theme_license']);
		}

		if ($this->isFormSubmitted('theme_updater_product'))
		{
			$posted = Input::post('product');
			$choice = License::resolveProductChoice(\is_string($posted) ? $posted : null, null, null, array_values($products), $this->themes());

			if ($choice === null)
			{
				Message::addError($this->lang('error', 'product_invalid'));
			}
			else
			{
				// A new choice discards the download data of a previous one, also in the session
				unset($license['file'], $license['hash']);
				$this->license->set('license', $license);
				$this->requestProduct($license, $choice);
			}
		}

		$options = [];

		foreach ($products as $product)
		{
			if (\is_array($product) && isset($product['value']) && \is_scalar($product['value']))
			{
				$options[] = ['value' => (string) $product['value'], 'name' => (string) ($product['name'] ?? $product['value'])];
			}
		}

		return $this->render('choose_product', ['products' => $options]);
	}

	/**
	 * Order number form when var/pct_license is missing or empty (4.5)
	 */
	private function enterOrderNumber(): string
	{
		if ($this->license->themeLicenseFileUnusable())
		{
			$this->license->addError($this->lang('error', 'license_file_unreadable'));
			$this->redirect(['status' => 'error']);
		}

		$values = ['order_number' => '', 'email' => ''];
		$fieldErrors = [];

		if ($this->isFormSubmitted(self::LICENSE_FORM))
		{
			foreach ($values as $name => $value)
			{
				$posted = $this->request->request->get($name);
				$values[$name] = \is_string($posted) ? trim($posted) : '';
			}

			$fieldErrors = array_map(fn (string $key): string => $this->lang('error', $key), License::orderInputErrors($values['order_number'], $values['email']));

			if ($fieldErrors === [])
			{
				$outcome = $this->license->confirmThemeLicense($this->api, $this->rawHost, $values['order_number'], $values['email']);

				// No order number or e-mail address in the log; every refusal reads the same
				if ($outcome === License::ORDER_UNREACHABLE)
				{
					$this->log('License server not reachable.', __METHOD__, true);
					Message::addError($this->lang('error', 'api'));
				}
				elseif ($outcome === License::ORDER_REJECTED)
				{
					$this->log('Order number not confirmed.', __METHOD__);
					Message::addError($this->lang('error', 'license_not_confirmed'));
				}
				else
				{
					$this->log('Order number stored in the theme updater.', __METHOD__);
					$this->redirect(['status' => 'enter_theme_license']);
				}
			}
		}

		return $this->render('enter_theme_license', ['values' => $values, 'fieldErrors' => $fieldErrors]);
	}

	private function statusEnterUpdaterLicense(): never
	{
		$themeKey = $this->license->themeLicenseKey();
		$updaterKey = $themeKey === null ? null : $this->license->updaterLicenseKey();

		// Without an order number the customer enters it first (4.5)
		if ($themeKey === null || $updaterKey === null)
		{
			$this->redirect(['status' => 'enter_theme_license']);
		}

		$response = $this->api->checkLicense(License::updaterDomain($themeKey, $this->host), $updaterKey);
		$this->assertLicenseAccepted($response, 'updater_license_invalid');

		$this->license->set('updater_license', $response);
		$this->redirect(['status' => 'ready']);
	}

	private function statusReady(): string
	{
		$license = $this->license->license();
		$updaterLicense = $this->license->updaterLicense();
		$themeKey = License::themeKeyOf($license);

		if ($license === null || $updaterLicense === null || $themeKey === null || !License::isOk($license) || !License::isOk($updaterLicense))
		{
			$this->redirect([]);
		}

		$manifest = $this->manifest();
		$canStart = true;
		$memoryLimit = (string) ini_get('memory_limit');
		$minMemory = (int) ($this->config['min_memory_limit'] ?? 0);

		if (!Preflight::isMemoryLimitSufficient($memoryLimit, $minMemory))
		{
			Message::addError(StringUtil::specialchars(sprintf($this->lang('error', 'memory_limit'), $memoryLimit, (string) $minMemory)));
			$canStart = false;
		}

		if ($this->localVersion === '')
		{
			Message::addError($this->lang('error', 'changelog_missing'));
			$canStart = false;
		}

		if ($canStart && $this->isFormSubmitted('theme_updater_ready'))
		{
			if (!Input::post('backup_confirmed'))
			{
				Message::addError($this->lang('error', 'backup_required'));
			}
			elseif ($this->license->themeLicenseKey() === null)
			{
				// The session license outlives var/pct_license; a run without the file locks Eclipse X (4.13/36)
				$this->redirect(['status' => 'enter_theme_license']);
			}
			else
			{
				// A new run starts clean; the start version steers the task filter and 4.7c
				// even if var/pct_theme_version vanishes
				foreach (self::PROGRESS_KEYS as $key)
				{
					$this->license->remove($key);
				}

				$this->license->set('start_version', $this->localVersion);
				$this->log('Update started', __METHOD__);
				$this->redirect(['status' => 'loading']);
			}
		}

		$upToDate = !$manifest->hasTheme($themeKey) || Preflight::isUpToDate($this->localVersion, $manifest->themeVersion($themeKey));

		return $this->render('ready', [
			'themeLabel' => $this->themeLabel($themeKey, $manifest),
			'installedVersion' => $this->localVersion,
			'availableVersion' => $manifest->themeVersion($themeKey),
			'releaseDate' => Manifest::formatReleaseDate($manifest->themeReleaseDate($themeKey)),
			'changelogUrl' => $manifest->themeChangelogUrl($themeKey),
			'hasManifestEntry' => $manifest->hasTheme($themeKey),
			'registrationMismatch' => License::registrationHasError($license) || License::registrationHasError($updaterLicense),
			'upToDate' => $upToDate,
			'canStart' => $canStart,
		]);
	}

	/**
	 * Download of the theme package (4.5 "loading", 3.3 step 2)
	 */
	private function statusLoading(): string
	{
		$license = $this->license->license();

		// Only a run the user started with "Update starten" may download (4.5)
		$this->requireStepReached('start');

		if ($license === null || !License::isOk($license))
		{
			$this->failStep($this->lang('error', 'license_invalid'));
		}

		if (!License::hasDownloadData($license))
		{
			$this->failStep($this->lang('error', 'no_file'));
		}

		$method = __METHOD__;

		return $this->runStep('loading', function () use ($license, $method): void
		{
			$tmpFolder = $this->tmpFolder();
			$fileName = (string) License::packageFileName($license);
			$target = $tmpFolder . '/' . $fileName;

			$result = $this->api->downloadTheme(
				(string) ($license['key'] ?? $this->license->themeLicenseKey()),
				(string) ($license['email'] ?? ''),
				$this->rawHost,
				(string) $license['hash'],
				(string) ($license['file']['id'] ?? ''),
				$target,
			);

			if (!License::isOk($result))
			{
				$detail = License::errorMessage($result);
				throw new \RuntimeException($this->lang('error', 'download_failed') . ($detail !== '' ? ' (' . $detail . ')' : ''));
			}

			$this->license->set('file', $target);
			$this->license->set('status', self::FILE_CREATED);
			$this->license->remove('unzipped');
			$this->log(sprintf('Downloaded %s (%d bytes)', $fileName, (int) filesize($target)), $method);
		}, ['status' => 'installation', 'step' => 'unzip']);
	}

	/**
	 * The installation steps (4.5 "installation"); without a known step the
	 * state is reset as specified.
	 */
	private function statusInstallation(): string
	{
		$step = Input::get('step');

		return match (\is_string($step) ? $step : '')
		{
			'unzip' => $this->stepUnzip(),
			'copy_files' => $this->stepCopyFiles(),
			'clear_cache' => $this->stepClearCache(),
			'db_update_modules' => $this->stepDatabase(),
			default => $this->statusReset(),
		};
	}

	private function stepUnzip(): string
	{
		$this->requireStepReached('loading');
		$file = $this->packageFile();

		if ($file === null)
		{
			$this->failStep($this->lang('error', 'file_missing'));
		}

		$method = __METHOD__;

		return $this->runStep('unzip', function () use ($file, $method): void
		{
			$target = Installer::unzipTarget($file);

			// Only once: a reload of the step must not unpack again
			if ($this->license->get('unzipped') === true && is_dir($target))
			{
				return;
			}

			try
			{
				Installer::unzip($file, $target);
			}
			catch (\RuntimeException $exception)
			{
				throw new \RuntimeException($this->lang('error', 'unzip_failed') . ' (' . $exception->getMessage() . ')', 0, $exception);
			}

			$this->license->set('unzipped', true);
			$this->log('Unpacked ' . basename($file), $method);
		}, ['status' => 'installation', 'step' => 'copy_files']);
	}

	private function stepCopyFiles(): string
	{
		$this->requireStepReached('unzip');
		$file = $this->packageFile();

		if ($file === null)
		{
			$this->failStep($this->lang('error', 'file_missing'));
		}

		$cacheDir = (string) System::getContainer()->getParameter('kernel.cache_dir');
		$method = __METHOD__;

		return $this->runStep('copy_files', function () use ($file, $cacheDir, $method): void
		{
			$unzipped = Installer::unzipTarget($file);

			if ($this->license->get('unzipped') !== true || !is_dir($unzipped))
			{
				throw new \RuntimeException($this->lang('error', 'unpacked_missing'));
			}

			$container = System::getContainer();
			$bundles = $container->getParameter('kernel.bundles');
			$installerActive = \is_array($bundles) && isset($bundles['pct_theme_installer']);

			// The cached Contao config and DCA name hooks and callbacks of the old code.
			// Removed before the first file is replaced, so that a request killed during
			// the copy at least leaves no such entries behind; container and bundle list
			// stay until the finalizer removes the whole directory
			$clearer = $container->get('contao.cache.clearer');

			if (!$clearer instanceof CacheClearerInterface)
			{
				throw new \RuntimeException('The Contao cache clearer is not available.');
			}

			Installer::invalidateOpcacheDirectory($cacheDir);
			$clearer->clear($cacheDir);

			$result = Installer::distributeFiles(
				$unzipped,
				$this->projectDir,
				(string) $container->getParameter('contao.upload_path'),
				$this->tmpFolder(),
				$installerActive,
				fn (string $line) => $this->log($line, $method),
				// Persisted before the first deletion and cumulative over retries: a module
				// skipped by a failed earlier attempt stays on the list of the next one
				function (array $skippedModules): void
				{
					$this->license->set('skipped_modules', $this->mergedList('skipped_modules', $skippedModules));
				},
			);

			// One path per direct entry below the package's files/ (4.6); folder entries
			// are covered recursively, including the customer's own files in them, file
			// entries such as tinymce.css on their own. Without a path nothing is synced:
			// sync() with no argument would cover the whole DBAFS
			if ($result['synced_paths'] !== [])
			{
				$dbafs = $container->get('contao.filesystem.dbafs_manager');

				if ($dbafs instanceof DbafsManager)
				{
					$dbafs->sync(...$result['synced_paths']);
				}
			}

			$this->log('Copying completed', $method);
		}, ['status' => 'installation', 'step' => 'clear_cache'], function () use ($cacheDir): void
		{
			// The next request must not boot with the container and config of the old
			// code: it would fail inside Contao before clear_cache is reached. Also runs
			// after a failed copy, see handleStepPost(); clear_cache removes it again
			Installer::clearCacheDirectory($cacheDir, $this->projectDir);
		});
	}

	private function stepClearCache(): string
	{
		$this->requireStepReached('copy_files');
		$container = System::getContainer();
		$cacheDir = (string) $container->getParameter('kernel.cache_dir');

		$method = __METHOD__;

		return $this->runStep('clear_cache', function () use ($container, $method): void
		{
			// The command is run directly, as Automator::generateSymlinks() does,
			// because the Automator only logs its exit status (4.13/7)
			self::rebuildSymlinks(
				$this->license,
				function () use ($container): int
				{
					$command = $container->get('contao.command.symlinks');

					if (!$command instanceof Command)
					{
						throw new \RuntimeException('The Contao symlinks command is not available.');
					}

					$webDir = Path::makeRelative((string) $container->getParameter('contao.web_dir'), $this->projectDir);

					return $command->run(new ArgvInput(['', $webDir]), new NullOutput());
				},
				fn (string $line, bool $error) => $this->log($line, $method, $error),
			);
		}, ['status' => 'installation', 'step' => 'db_update_modules'], function () use ($cacheDir): void
		{
			// Last action of the step, see runStep(): nothing lazy may run after this
			Installer::clearCacheDirectory($cacheDir, $this->projectDir);
		});
	}

	/**
	 * Schema (additive), data migrations and template operations (4.7), each
	 * block in its own try/catch; every error is collected before the step fails.
	 */
	private function stepDatabase(): string
	{
		$this->requireStepReached('clear_cache');
		$method = __METHOD__;

		return $this->runStep('db_update_modules', function () use ($method): void
		{
			$errors = [];
			$log = fn (string $line) => $this->log($line, $method);

			try
			{
				$this->runSchemaUpdate($log);
			}
			catch (\Throwable $exception)
			{
				$errors[] = $this->lang('error', 'schema_failed') . ' (' . $exception->getMessage() . ')';
			}

			try
			{
				Migrations::runDataMigrations($this->connection(), $log);
			}
			catch (\Throwable $exception)
			{
				$errors[] = $this->lang('error', 'data_migration_failed') . ' (' . $exception->getMessage() . ')';
			}

			try
			{
				Migrations::runTemplateOperations($this->projectDir, $this->startVersion(), $log);
			}
			catch (\Throwable $exception)
			{
				$errors[] = $this->lang('error', 'template_operations_failed') . ' (' . $exception->getMessage() . ')';
			}

			// clear_cache ran before the template operations: rebuild the hierarchy on every run (4.7)
			try
			{
				System::getContainer()->get('contao.twig.filesystem_loader')->warmUp(true);
			}
			catch (\Throwable $exception)
			{
				$errors[] = $this->lang('error', 'template_hierarchy_failed') . ' (' . $exception->getMessage() . ')';
			}

			if ($errors !== [])
			{
				foreach ($errors as $error)
				{
					$this->log($error, $method, true);
					$this->license->addError($error);
				}

				throw new \RuntimeException($this->lang('error', 'database_step_failed'));
			}

			$this->license->set('status', self::INSTALLED);
			$this->log('Database and migration step completed', $method);
		}, ['status' => 'manual_adjustment']);
	}

	/**
	 * Manual tasks page (4.8): the manifest tasks left after the start version
	 * filter, their documentation from the update server, the completion state
	 * of the log file; "commit" stores an interim state, "done" finishes the
	 * update.
	 */
	private function statusManualAdjustment(): string
	{
		$themeKey = License::themeKeyOf($this->license->license());

		// Without a known theme the tasks cannot be determined: the license flow comes first
		// (the installation state is dropped, or the bare call would lead straight back here)
		if ($themeKey === null)
		{
			$this->license->remove('status');
			$this->redirect([]);
		}

		System::loadLanguageFile('pct_theme_updater');

		$categories = $this->manifest()->themeTasks($themeKey, $this->startVersion());
		$taskIds = Tasks::taskIds($categories);
		$logFile = $this->logFile();
		$installed = $this->license->get('status') === self::INSTALLED;

		if ($this->isFormSubmitted(Tasks::FORM_ID))
		{
			$final = Input::post('theme_updater_action') === Tasks::ACTION_DONE;

			// The final step follows the database step (4.5); the page itself is linked from every screen
			if ($final && !$installed)
			{
				Message::addError($this->lang('manual_adjustment', 'not_installed'));
				$this->redirect(['status' => 'manual_adjustment']);
			}
			$checked = Tasks::sanitizeTaskIds(Input::post('tasks'), $taskIds);
			$userId = (int) BackendUser::getInstance()->id;

			Tasks::updateLogFile($logFile, static fn (array $log): array => Tasks::appendEntry($log, Tasks::createEntry($checked, $userId, Tasks::nextEntryTime($log, time()), $final)));
			$this->log(sprintf('%s: %d task(s) marked as done', $final ? 'Update completion' : 'Task state saved', \count($checked)), __METHOD__);

			if (!$final)
			{
				Message::addConfirmation($this->lang('manual_adjustment', 'saved'));
				$this->redirect(['status' => 'manual_adjustment']);
			}

			$this->finishUpdate();
		}

		$completed = Tasks::completedTasks(Tasks::readLogFile($logFile));
		$updaterKey = $this->license->updaterLicenseKey();
		$userNames = $this->userNames(array_values(array_filter(array_column($completed, 'user'), 'is_int')));
		// One unreachable documentation server must not cost 15 s per task: stop after the first failure
		$docsReachable = $updaterKey !== null;
		$view = [];

		foreach ($categories as $key => $category)
		{
			$title = $GLOBALS['TL_LANG']['PCT_THEME_UPDATER']['CATEGORIES'][$key] ?? null;
			$tasks = [];

			foreach ($category['tasks'] as $task)
			{
				$id = trim((string) $task['id']);
				$template = trim((string) ($task['template'] ?? ''));
				$done = $completed[$id] ?? null;

				$doc = '';

				if ($template !== '' && $docsReachable)
				{
					$doc = $this->api->fetchTaskDoc($template, (string) $updaterKey);

					if ($doc === null)
					{
						$this->log('The task documentation server did not answer; further fragments are skipped for this page.', __METHOD__, true);
						$docsReachable = false;
						$doc = '';
					}
				}

				$tasks[] = [
					'id' => $id,
					'title' => (string) ($task['title'] ?? $id),
					'description' => (string) ($task['description'] ?? ''),
					'link' => Manifest::safeUrl($task['link'] ?? null),
					'mandatory' => (bool) ($task['mandatory'] ?? false),
					'doc' => $doc,
					'completed' => $done !== null,
					'completedBy' => $done === null ? '' : $this->completionText($done, $userNames),
				];
			}

			$view[] = [
				'title' => \is_string($title) && $title !== '' ? $title : (string) $key,
				'description' => $category['description'],
				'tasks' => $tasks,
			];
		}

		return $this->render('manual_adjustment', [
			'categories' => $view,
			'hasTasks' => $taskIds !== [],
			'formId' => Tasks::FORM_ID,
			'actionCommit' => Tasks::ACTION_COMMIT,
			'actionDone' => Tasks::ACTION_DONE,
			'installed' => $installed,
			'startVersion' => $this->startVersion(),
			'skippedModules' => $this->mergedList('skipped_modules', []),
			'symlinksFailed' => $this->symlinksFailed(),
		]);
	}

	/**
	 * The final POST (4.8 "done"): the cached version and validation files, the
	 * log line, the temp folder, the session progress; then the done screen.
	 * There is no demo deletion (4.8, 4.13/18).
	 */
	private function finishUpdate(): never
	{
		$filesystem = new Filesystem();

		$filesystem->remove([$this->projectDir . '/' . self::THEME_VERSION_FILE, $this->projectDir . '/' . self::VALIDATION_FILE]);
		$this->log('Update completed', __METHOD__);

		try
		{
			Installer::clearTmpFolder($this->projectDir, $this->configString('tmpFolder'));
		}
		catch (\InvalidArgumentException | IOExceptionInterface $exception)
		{
			$this->log('The tmp folder could not be emptied after the update: ' . $exception->getMessage(), __METHOD__, true);
			Message::addError($this->lang('error', 'tmp_folder'));
		}

		$this->license->replaceState(array_intersect_key($this->license->state(), array_flip(self::KEEP_AFTER_DONE)));
		$this->redirect(['status' => 'done']);
	}

	/**
	 * Summary after the update (4.5 "done"); the version file was deleted by
	 * the final step, so the local version now comes from the new changelog.
	 */
	private function statusDone(): string
	{
		$manifest = $this->manifest();
		$themeKey = License::themeKeyOf($this->license->license());
		$hasEntry = $themeKey !== null && $manifest->hasTheme($themeKey);

		return $this->render('done', [
			'hasManifestEntry' => $hasEntry,
			'themeLabel' => $themeKey === null ? '' : $this->themeLabel($themeKey, $manifest),
			'installedVersion' => $this->localVersion,
			'availableVersion' => $hasEntry ? $manifest->themeVersion($themeKey) : '',
			'releaseDate' => $hasEntry ? Manifest::formatReleaseDate($manifest->themeReleaseDate($themeKey)) : '',
			'changelogUrl' => $hasEntry ? $manifest->themeChangelogUrl($themeKey) : '',
			'upToDate' => $hasEntry && $this->localVersion !== '' && Preflight::isUpToDate($this->localVersion, $manifest->themeVersion($themeKey)),
			'skippedModules' => $this->mergedList('skipped_modules', []),
			'symlinksFailed' => $this->symlinksFailed(),
			'moduleUrl' => $this->url([]),
		]);
	}

	/**
	 * @throws \InvalidArgumentException when the logFile setting is unusable
	 */
	private function logFile(): string
	{
		try
		{
			return Tasks::resolveLogFile($this->projectDir, $this->configString('logFile'));
		}
		catch (\InvalidArgumentException $exception)
		{
			$this->log('logFile rejected: ' . $exception->getMessage(), __METHOD__, true);

			throw new \InvalidArgumentException($this->lang('error', 'log_file'), 0, $exception);
		}
	}

	/**
	 * @param list<int> $userIds
	 *
	 * @return array<int, string>
	 */
	private function userNames(array $userIds): array
	{
		$names = [];

		try
		{
			$connection = $this->connection();

			foreach (array_unique($userIds) as $id)
			{
				$name = $connection->fetchOne('SELECT name FROM tl_user WHERE id = ?', [$id]);
				$names[$id] = \is_string($name) && $name !== '' ? $name : '#' . $id;
			}
		}
		catch (\Throwable)
		{
			// Names are a courtesy; the completion state does not depend on them
		}

		return $names;
	}

	/**
	 * @param array{user: int|null, tstamp: int|null} $done
	 * @param array<int, string>                     $userNames
	 */
	private function completionText(array $done, array $userNames): string
	{
		$user = $done['user'] === null ? '' : ($userNames[$done['user']] ?? '#' . $done['user']);
		$date = $done['tstamp'] === null ? '' : Date::parse((string) Config::get('datimFormat'), $done['tstamp']);

		return trim(sprintf($this->lang('manual_adjustment', 'completed_by'), $user, $date));
	}

	/**
	 * @param list<string> $additions
	 *
	 * @return list<string>
	 */
	private function mergedList(string $key, array $additions): array
	{
		$existing = $this->license->get($key);
		$existing = \is_array($existing) ? array_map('strval', $existing) : [];

		return array_values(array_unique(array_merge($existing, $additions)));
	}

	/**
	 * @param callable(string): void $log
	 */
	private function runSchemaUpdate(callable $log): void
	{
		$connection = $this->connection();
		$compiler = System::getContainer()->get('contao.migration.command_compiler');

		if (!$compiler instanceof CommandCompiler)
		{
			throw new \RuntimeException('The Contao command compiler is not available.');
		}

		$schemaManager = $connection->createSchemaManager();
		$from = $schemaManager->introspectSchema();
		$target = $compiler->compileTargetSchema(false);

		// DBAL 4 detects renames unless told otherwise; DBAL 3 (Contao 5.3) takes no argument
		$comparator = class_exists(ComparatorConfig::class)
			? $schemaManager->createComparator(new ComparatorConfig(false, false))
			: $schemaManager->createComparator();

		$result = Installer::additiveSchemaSql($from, $target, $comparator, $connection->getDatabasePlatform());
		$failed = [];

		// Cannot happen with the additive schema; if it does, the step must not claim success
		foreach ($result['rejected'] as $sql)
		{
			$this->log('Refused a non-additive statement: ' . $sql, __METHOD__, true);
			$failed[] = 'refused: ' . $sql;
		}

		foreach ($result['statements'] as $sql)
		{
			try
			{
				$connection->executeStatement($sql);
				$log($sql);
			}
			catch (\Throwable $exception)
			{
				$failed[] = $sql . ' (' . $exception->getMessage() . ')';
			}
		}

		$log(sprintf('Schema update: %d new table(s), %d table(s) with new columns, %d statement(s)', \count($result['new_tables']), \count($result['new_columns']), \count($result['statements'])));

		if ($failed !== [])
		{
			throw new \RuntimeException(implode('; ', $failed));
		}
	}

	/**
	 * Version the update started from: remembered in the session by "Update
	 * started", otherwise the cached local version.
	 */
	private function startVersion(): string
	{
		$version = $this->license->get('start_version');

		return \is_string($version) && $version !== '' ? $version : $this->localVersion;
	}

	private function connection(): Connection
	{
		$connection = System::getContainer()->get('database_connection');

		if (!$connection instanceof Connection)
		{
			throw new \RuntimeException('The database connection is not available.');
		}

		return $connection;
	}

	/**
	 * One installation step (5.2): GET renders the progress screen that posts
	 * automatically; the POST runs $work behind the token check and answers
	 * JSON for the ajax client or redirects for a plain form submit.
	 *
	 * @param array<string, string> $next
	 */
	private function runStep(string $step, \Closure $work, array $next, ?\Closure $finalizer = null): string
	{
		$stepUrl = $step === 'loading' ? ['status' => 'loading'] : ['status' => 'installation', 'step' => $step];

		$this->handleStepPost($step, $work, $next, ['status' => 'error'], $finalizer, true);

		return $this->render('progress', [
			'step' => $step,
			'stepForm' => self::STEP_FORM,
			'stepLabel' => $this->lang('steps', $step),
			'formUrl' => $this->url($stepUrl),
			'ajaxUrl' => $this->url($stepUrl + ['action' => 'run', 'ajax' => '1']),
			'errorUrl' => $this->url(['status' => 'error']),
		]);
	}

	/**
	 * The POST half of a step; returns when the request is not the step form.
	 *
	 * A $finalizer runs after the step is recorded, or after its work failed,
	 * and is meant for the cache
	 * removal: the compiled container loads its service factories lazily from
	 * the cache directory, so after the finalizer nothing may be loaded any
	 * more. The response is therefore prepared before, the session is saved
	 * and the response is sent directly; the request ends right there.
	 *
	 * @param array<string, string> $next      target after success
	 * @param array<string, string> $errorNext target after a failure (the message is in the session)
	 * @param bool                  $record    whether the step counts for the progress display
	 */
	private function handleStepPost(string $step, \Closure $work, array $next, array $errorNext, ?\Closure $finalizer, bool $record): void
	{
		if (!$this->request->isMethod('POST') || Input::post('FORM_SUBMIT') !== self::STEP_FORM)
		{
			return;
		}

		$ajax = $this->isAjaxRun();

		if (!$this->hasValidRequestToken())
		{
			if ($ajax)
			{
				$this->respondJson(false, $this->lang('error', 'token_invalid'), null);
			}

			throw new InvalidRequestTokenException('Invalid request token.');
		}

		$nextUrl = $this->url($next);
		$errorUrl = $this->url($errorNext);

		// Download, unpacking and copying may take minutes; the http client caps the download itself
		if (\function_exists('set_time_limit'))
		{
			@set_time_limit(0);
		}

		// A repeated step must not leave the results of its earlier run (or of the
		// steps after it, up to INSTALLED) standing while it runs again
		if ($record)
		{
			$this->license->invalidateStepsFrom($step, self::STEPS);
		}

		try
		{
			$work();

			if ($finalizer === null && $record)
			{
				$this->license->markStepCompleted($step);
			}
		}
		catch (\Throwable $exception)
		{
			$this->log(sprintf('Step %s failed: %s', $step, $exception->getMessage()), __METHOD__, true);
			$this->license->addError($exception->getMessage());

			// A failed copy may already have replaced part of the code: the cache
			// goes as well, and the error is answered directly
			if ($finalizer !== null)
			{
				$this->finishStepDirectly($step, $finalizer, $ajax, $nextUrl, $errorUrl, $exception->getMessage());
			}

			if ($ajax)
			{
				$this->respondJson(false, $exception->getMessage(), $errorUrl);
			}

			ContaoController::redirect($errorUrl);
		}

		if ($finalizer === null)
		{
			if ($ajax)
			{
				$this->respondJson(true, '', $nextUrl);
			}

			ContaoController::redirect($nextUrl);
		}

		$this->finishStepDirectly($step, $finalizer, $ajax, $nextUrl, $errorUrl);
	}

	/**
	 * Run the finalizer with everything it might need already resolved, then
	 * save the session and send the prepared response without the kernel's
	 * remaining pipeline (see runStep()).
	 *
	 * After the exit neither the response listeners nor kernel.terminate run,
	 * so nothing would write the session by itself. The state lives in the
	 * session attributes (4.3), so Session::save() carries every outcome to
	 * the next request; Contao's back end bag is never touched and nothing is
	 * written to tl_user.session (5.3).
	 */
	private function finishStepDirectly(string $step, \Closure $finalizer, bool $ajax, string $nextUrl, string $errorUrl, ?string $workError = null): never
	{
		$method = __METHOD__;

		$stage = 'prepare';

		try
		{
			// After the finalizer no service factory may be loaded: the loggers and
			// an open connection with its platform are resolved now. The connection
			// matters because the session save handler may be database backed, and
			// the session is written twice below
			$container = System::getContainer();
			$container->get('monolog.logger.contao.general');
			$container->get('monolog.logger.contao.error');

			$connection = $this->connection();
			$connection->fetchOne('SELECT 1');
			$connection->getDatabasePlatform();

			$session = $this->request->getSession();

			// The invalidation of a repeated step is saved before anything is
			// deleted, so a failing write afterwards cannot bring back an older
			// state. Symfony starts the saved session again on the next access
			// within this request (NativeSessionStorage::getBag() calls start()),
			// so the outcome below can be saved a second time
			$stage = 'store';
			$session->save();
		}
		catch (\Throwable $exception)
		{
			// Nothing is deleted yet, so the regular answer through the kernel is safe.
			// State and answer first: the logger itself may be what failed.
			$message = $this->lang('error', $stage === 'store' ? 'session_failed' : 'prepare_failed');
			$target = self::errorUrlWithReason($errorUrl, $stage === 'store' ? 'session' : 'prepare');
			$this->license->addError($message);

			try
			{
				$this->log(sprintf('Step %s could not be prepared: %s', $step, $exception->getMessage()), $method, true);
			}
			catch (\Throwable)
			{
				// The logger may be what failed; the message on the error screen does not depend on it
			}

			if ($ajax)
			{
				$this->respondJson(false, $message, $target);
			}

			ContaoController::redirect($target);
		}

		// Both answers only use classes that are loaded by now
		$success = $ajax ? $this->jsonResponse(true, '', $nextUrl) : new RedirectResponse($nextUrl, 303);
		// Without a stored session the redirect has to carry the reason itself
		$failure = fn (string $message, bool $stored): Response => $ajax ? $this->jsonResponse(false, $message, $stored ? $errorUrl : self::errorUrlWithReason($errorUrl, 'session')) : new RedirectResponse($stored ? $errorUrl : self::errorUrlWithReason($errorUrl, 'session'), 303);

		$result = self::completeDirectStep(
			$this->license,
			$step,
			$finalizer,
			static fn () => $session->save(),
			$success,
			$failure,
			$this->lang('error', 'cache_failed'),
			$this->lang('error', 'session_failed'),
			$workError
		);

		// Before the answer: it starts the next request, which must not get the removed container or replaced code from the OPcache
		$opcacheProblem = Installer::resetOpcache();

		if ($opcacheProblem !== null)
		{
			$result['problems'][] = $opcacheProblem;
		}

		$result['response']->send();

		// Logging comes after the answer: a logger that needs a removed factory fails fatally
		foreach ($result['problems'] as $problem)
		{
			try
			{
				$this->log($problem, $method, true);
			}
			catch (\Throwable)
			{
				// The session error is what the user sees
			}
		}

		exit;
	}

	/**
	 * State handling of a step that answers directly: the finalizer's outcome
	 * decides between recording the step and recording the error, then the
	 * session is saved. The step only counts once it is saved, because the
	 * next request reads nothing else; a failed write therefore answers with
	 * the failure too. Problems are returned for logging after the answer.
	 *
	 * This method never throws: once the first save has closed the session
	 * and the cache directory is gone, an escaping error would leave the
	 * request without an answer. Session::save() reports no success value,
	 * so only an error it raises reaches the failure branch (5.3).
	 *
	 * @internal public for the unit tests only
	 *
	 * @param \Closure(): void                 $finalizer
	 * @param \Closure(): void                 $persist   saves the session so the next request reads this state
	 * @param \Closure(string, bool): Response $failure   builds the failure answer for a message; the flag tells whether the session was stored
	 * @param string|null                      $workError the error of the step's failed work, already recorded by the caller;
	 *                                                    the step is then not recorded, but the finalizer still runs
	 *
	 * @return array{response: Response, problems: list<string>}
	 */
	public static function completeDirectStep(License $license, string $step, \Closure $finalizer, \Closure $persist, Response $success, \Closure $failure, string $finalizerMessage, string $persistMessage, ?string $workError = null): array
	{
		$messages = [];
		$problems = [];
		$stored = true;

		// Every state change touches the session, which the first save closed and
		// which is started again on the next access (5.3). A handler failing there
		// must not escape: the cache is already gone, so the request would end
		// without any answer and without reaching the exit
		$change = static function (\Closure $mutation) use (&$problems, $step): bool
		{
			try
			{
				$mutation();

				return true;
			}
			catch (\Throwable $exception)
			{
				$problems[] = sprintf('The session could not be changed after step %s: %s', $step, $exception->getMessage());

				return false;
			}
		};

		try
		{
			$finalizer();
		}
		catch (\Throwable $exception)
		{
			$messages[] = $finalizerMessage . ' (' . $exception->getMessage() . ')';
			$problems[] = sprintf('Step %s could not be finished: %s', $step, $exception->getMessage());
		}

		// Recording the step is a session write, so its failure is a session failure
		// and not a cache failure: the advice on the error screen has to match
		if ($messages === [] && $workError === null && !$change(static fn () => $license->markStepCompleted($step)))
		{
			$stored = false;
		}

		foreach ($messages as $message)
		{
			// The error screen reads the session: a message that never got there
			// leaves the next request without a reason, so this counts as unsaved
			if (!$change(static fn () => $license->addError($message)))
			{
				$stored = false;
			}
		}

		// A state that could not be recorded must not be saved as if it were complete
		if ($stored)
		{
			try
			{
				$persist();
			}
			catch (\Throwable $exception)
			{
				$stored = false;
				$problems[] = sprintf('The session could not be saved after step %s: %s', $step, $exception->getMessage());
			}
		}

		if (!$stored)
		{
			$messages[] = $persistMessage;
			$change(static fn () => $license->addError($persistMessage));
		}

		// Without a saved session only a new start helps, whatever else failed
		$failures = $workError === null ? $messages : [$workError, ...$messages];

		return ['response' => $failures === [] ? $success : $failure($stored ? implode(' ', $failures) : $persistMessage, $stored), 'problems' => $problems];
	}

	/**
	 * Rebuild of the public symlinks in every run of clear_cache (4.5): a
	 * package may add, change or remove a .public or an access granting
	 * .htaccess without bringing a new module folder, and only a rebuild
	 * publishes that.
	 *
	 * A failure is a hint, never an abort: stopping would repair neither the
	 * copied files nor half removed links, and would additionally leave the
	 * site with a stale container and bundle list. A successful rebuild, also
	 * in a repetition of the step, clears the hint again.
	 *
	 * @internal public for the unit tests only
	 *
	 * @param \Closure(): int             $rebuild returns the exit status; throws when the service cannot be
	 *                                             resolved or the command itself fails
	 * @param \Closure(string, bool): void $log     receives the line and whether it is an error
	 */
	public static function rebuildSymlinks(License $license, \Closure $rebuild, \Closure $log): void
	{
		try
		{
			$status = $rebuild();

			if ($status !== 0)
			{
				throw new \RuntimeException(sprintf('The Contao symlinks command answered with status %d.', $status));
			}
		}
		catch (\Throwable $exception)
		{
			$license->set('symlinks_failed', true);
			$log('The public symlinks could not be rebuilt: ' . $exception->getMessage(), true);

			return;
		}

		$license->remove('symlinks_failed');
		$log('Rebuilt the public symlinks.', false);
	}

	/**
	 * The symlink rebuild of clear_cache failed and has not succeeded since
	 * (4.5): the task page and the done screen say so.
	 */
	private function symlinksFailed(): bool
	{
		return $this->license->get('symlinks_failed') === true;
	}

	/**
	 * Error screen URL for a step whose message may not reach the stored
	 * session (the next request reads the older stored state), so the reason
	 * travels in the URL instead.
	 *
	 * @internal public for the unit tests only
	 */
	public static function errorUrlWithReason(string $errorUrl, string $reason): string
	{
		return $errorUrl . (str_contains($errorUrl, '?') ? '&' : '?') . 'reason=' . rawurlencode($reason);
	}

	/**
	 * Every successful form submit redirects, so a POST that renders is a form
	 * error. Contao's own signal turns it into HTTP 422; Turbo (backend of
	 * Contao 5.7) discards a 200 answer to a form and would show nothing.
	 *
	 * @internal public for the unit tests only
	 */
	public static function flagFormError(mixed $requestStack): void
	{
		$main = $requestStack instanceof RequestStack ? $requestStack->getMainRequest() : null;

		if ($main !== null && $main->isMethod('POST'))
		{
			$main->attributes->set('_contao_widget_error', true);
		}
	}

	/**
	 * Messages of the error screen: the session errors plus the failure
	 * named by the URL (display only, nothing is stored; unknown reasons are
	 * ignored).
	 *
	 * @internal public for the unit tests only
	 *
	 * @param list<string>          $errors
	 * @param array<string, string> $reasonMessages
	 *
	 * @return list<string>
	 */
	public static function errorScreenMessages(array $errors, mixed $reason, array $reasonMessages): array
	{
		$message = \is_string($reason) ? ($reasonMessages[$reason] ?? null) : null;

		if ($message !== null && !\in_array($message, $errors, true))
		{
			$errors[] = $message;
		}

		return $errors;
	}

	private function isAjaxRun(): bool
	{
		return Input::get('ajax') === '1' && Input::get('action') === 'run';
	}

	/**
	 * The steps run in the specified order only (4.5): each one needs its
	 * predecessor recorded in the session ("start" is "Update starten"). A
	 * step page called out of order, by a bookmark or by hand, must not run
	 * migrations or copies on their own.
	 */
	private function requireStepReached(string $previous): void
	{
		$reached = $previous === 'start'
			? \is_string($this->license->get('start_version')) && $this->license->get('start_version') !== ''
			: \in_array($previous, $this->license->completedSteps(), true);

		if (!$reached)
		{
			$this->failStep(sprintf($this->lang('error', 'step_order'), $this->lang('steps', $previous === 'start' ? 'loading' : $previous)));
		}
	}

	/**
	 * Report a failed precondition of a step: JSON for the ajax POST (5.2),
	 * otherwise the error screen.
	 */
	private function failStep(string $message): never
	{
		$this->license->addError($message);

		if ($this->request->isMethod('POST') && Input::post('FORM_SUBMIT') === self::STEP_FORM && $this->isAjaxRun())
		{
			$this->respondJson(false, $message, $this->url(['status' => 'error']));
		}

		$this->redirect(['status' => 'error']);
	}

	private function jsonResponse(bool $ok, string $message, ?string $next): Response
	{
		return new JsonResponse(['ok' => $ok, 'message' => self::jsonSafe($message), 'next' => $next]);
	}

	/**
	 * JsonResponse throws on a payload that is not valid UTF-8, and the
	 * answer of a direct step is built after the cache directory is already
	 * gone (5.3): such a throw would leave the request without any answer.
	 * Exception messages can carry raw path bytes from the file system, so
	 * invalid input is substituted; valid UTF-8, umlauts included, is kept.
	 * The message is the only part of the body that is not built here: "ok"
	 * is a boolean and "next" comes from the router.
	 *
	 * @internal public for the unit tests only
	 */
	public static function jsonSafe(string $message): string
	{
		if (preg_match('//u', $message) === 1)
		{
			return $message;
		}

		return (string) preg_replace('/[^\x09\x0a\x0d\x20-\x7e]/', '?', $message);
	}

	private function respondJson(bool $ok, string $message, ?string $next): never
	{
		throw new ResponseException($this->jsonResponse($ok, $message, $next));
	}

	/**
	 * Path of the downloaded package from the session, when it exists inside
	 * the temp folder.
	 */
	private function packageFile(): ?string
	{
		$file = $this->license->get('file');

		if (!\is_string($file) || $file === '' || !is_file($file))
		{
			return null;
		}

		try
		{
			$tmpFolder = $this->tmpFolder();
		}
		catch (\InvalidArgumentException)
		{
			return null;
		}

		return Path::isBasePath($tmpFolder, Path::canonicalize($file)) ? $file : null;
	}

	/**
	 * @throws \InvalidArgumentException when the configured tmpFolder is unusable
	 */
	private function tmpFolder(): string
	{
		try
		{
			return Installer::resolveTmpFolder($this->projectDir, $this->configString('tmpFolder'));
		}
		catch (\InvalidArgumentException $exception)
		{
			$this->log('tmpFolder rejected: ' . $exception->getMessage(), __METHOD__, true);

			throw new \InvalidArgumentException($this->lang('error', 'tmp_folder'), 0, $exception);
		}
	}

	private function statusReset(): never
	{
		$this->license->clear();

		try
		{
			Installer::clearTmpFolder($this->projectDir, $this->configString('tmpFolder'));
		}
		catch (\InvalidArgumentException | IOExceptionInterface $exception)
		{
			$this->log('Reset could not empty the tmp folder: ' . $exception->getMessage(), __METHOD__, true);
			Message::addError($this->lang('error', 'tmp_folder'));
		}

		$this->redirect([]);
	}

	/**
	 * Self-update screen (4.10): the Contao Manager hint for Composer
	 * installations, otherwise the install button whose POST downloads the
	 * package from the manifest, unpacks it and copies the module over itself
	 * in place. Failures are shown on this screen: while the module is
	 * outdated every other status leads back here.
	 */
	private function screenSelfUpdate(): string
	{
		$manifest = $this->manifest();
		$packageUrl = Manifest::safeUrl($manifest->selfUpdateUrl());
		$fileName = $packageUrl === '' ? null : SelfUpdater::packageFileName($packageUrl);
		$managerInstallation = SelfUpdater::isManagerInstallation($this->projectDir);
		$outdated = Preflight::needsSelfUpdate(ThemeUpdater::VERSION, $manifest->minClientVersion());
		// Only an outdated or incomplete module installs; the package version is checked as well
		$canInstall = ($outdated || $this->repair) && !$managerInstallation && $fileName !== null;
		$method = __METHOD__;

		if ($canInstall)
		{
			$this->handleStepPost('self_update', function () use ($packageUrl, $fileName, $method): void
			{
				$this->runSelfUpdate($packageUrl, $fileName, $method);
			}, [], ['status' => 'self_update'], null, false);
		}

		return $this->render('self_update', [
			'currentVersion' => ThemeUpdater::VERSION,
			'requiredVersion' => $manifest->minClientVersion(),
			'outdated' => $outdated,
			'repair' => $this->repair,
			'managerInstallation' => $managerInstallation,
			'hasPackage' => $fileName !== null,
			'canInstall' => $canInstall,
			'errors' => $this->license->errors(),
			'stepForm' => self::STEP_FORM,
			'formUrl' => $this->url(['status' => 'self_update']),
			'ajaxUrl' => $this->url(['status' => 'self_update', 'action' => 'run', 'ajax' => '1']),
			'errorUrl' => $this->url(['status' => 'self_update']),
		]);
	}

	/**
	 * Download, unpack and install the self-update package (4.10, 3.6), then
	 * purge Contao's internal cache so the next request registers the new
	 * version; the package files are removed again on success.
	 */
	private function runSelfUpdate(string $packageUrl, string $fileName, string $method): void
	{
		// Each attempt starts with a clean screen, so a second failed attempt never
		// shows the message of the first one next to its own. Here and not before
		// handleStepPost(), which returns on the GET that has to show the message
		$this->license->remove('errors');

		$target = $this->tmpFolder() . '/' . $fileName;
		$result = $this->api->downloadToFile($packageUrl, [], $target);

		if (!License::isOk($result))
		{
			$detail = License::errorMessage($result);

			throw new \RuntimeException($this->lang('error', 'self_update_download') . ($detail !== '' ? ' (' . $detail . ')' : ''));
		}

		$unzipped = Installer::unzipTarget($target);

		try
		{
			Installer::unzip($target, $unzipped);
		}
		catch (\RuntimeException $exception)
		{
			throw new \RuntimeException($this->lang('error', 'unzip_failed') . ' (' . $exception->getMessage() . ')', 0, $exception);
		}

		$source = SelfUpdater::locateModuleSource($unzipped, $fileName);

		if ($source === null)
		{
			throw new \RuntimeException($this->lang('error', 'self_update_layout'));
		}

		// Never a downgrade, and a reinstall of the same release only to repair a partial
		// copy: the manifest may still name an older package during a rollout (6.4)
		$packageVersion = SelfUpdater::packageVersion($source);

		if ($packageVersion === null || version_compare($packageVersion, ThemeUpdater::VERSION, $this->repair ? '<' : '<='))
		{
			throw new \RuntimeException(sprintf($this->lang('error', 'self_update_not_newer'), $packageVersion ?? '?', ThemeUpdater::VERSION));
		}

		try
		{
			SelfUpdater::install($source, $this->projectDir, fn (string $line) => $this->log($line, $method));
		}
		finally
		{
			// Also after a partial copy, which already replaced files
			$opcacheProblem = Installer::resetOpcache();
		}

		$this->log(sprintf('Self-update: replaced version %s with version %s (%s)', ThemeUpdater::VERSION, $packageVersion, $fileName), $method);

		// The cached config still names the old version; the bootstrap of the next call needs it gone
		Installer::invalidateOpcacheDirectory((string) System::getContainer()->getParameter('kernel.cache_dir'));
		(new Automator())->purgeInternalCache();

		if ($opcacheProblem !== null)
		{
			$this->log($opcacheProblem, $method, true);
		}

		(new Filesystem())->remove([$target, $unzipped]);
	}

	/**
	 * Redirects to the matching error screen unless the answer is OK.
	 *
	 * @param array<string, mixed> $response
	 */
	private function assertLicenseAccepted(array $response, string $invalidKey): void
	{
		if (License::isOk($response))
		{
			return;
		}

		$status = License::status($response);
		$detail = License::errorMessage($response);
		$this->log(sprintf('License check failed (%s): %s', $status, $detail), __METHOD__, true);

		if ($status === Api::STATUS_ACCESS_DENIED)
		{
			$this->license->addError($detail !== '' ? $detail : $this->lang('error', 'access_denied'));
			$this->redirect(['status' => 'access_denied']);
		}

		$message = match ($status)
		{
			Api::STATUS_ELAPSED => $this->lang('error', 'elapsed'),
			Api::STATUS_ERROR => $this->lang('error', 'api'),
			default => $this->lang('error', $invalidKey),
		};

		$this->license->addError($detail !== '' ? $message . ' (' . $detail . ')' : $message);
		$this->redirect(['status' => 'error']);
	}

	/**
	 * Installed theme version: cached in var/pct_theme_version, otherwise the
	 * first line of templates/changelog.txt (then cached). Deleted only by
	 * the final step so the start version stays known during the update.
	 */
	private function readLocalThemeVersion(): string
	{
		$cacheFile = $this->projectDir . '/' . self::THEME_VERSION_FILE;

		if (is_file($cacheFile))
		{
			return trim((string) file_get_contents($cacheFile));
		}

		$changelog = $this->projectDir . '/' . self::CHANGELOG_FILE;

		if (!is_file($changelog))
		{
			return '';
		}

		$version = Preflight::themeVersionFromChangelog((string) file_get_contents($changelog));

		if ($version === null)
		{
			return '';
		}

		// Caching is a convenience: a read-only var/ must not block every screen (the error screen included)
		try
		{
			(new Filesystem())->dumpFile($cacheFile, $version);
		}
		catch (IOExceptionInterface $exception)
		{
			$this->log('Could not cache the theme version in ' . self::THEME_VERSION_FILE . ': ' . $exception->getMessage(), __METHOD__, true);
		}

		return $version;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function render(string $screen, array $data): string
	{
		// First, so that the repair fallback carries the signal as well
		self::flagFormError(System::getContainer()->get('request_stack'));

		// A partial copy (6.2) may lack the templates: the repair screen still has to render
		if ($this->repair && ($screen === 'self_update' || $screen === 'error') && !$this->hasTemplates(['be_themeupdater', 'be_themeupdater_' . $screen]))
		{
			return $this->renderRepairFallback($data);
		}

		// Added when rendering, not per request: redirect chains would stack the flash message
		if ($this->startVersionHint)
		{
			Message::addInfo(StringUtil::specialchars(sprintf($this->lang('hint', 'recommended_start'), $this->localVersion)));
		}

		$inner = new BackendTemplate('be_themeupdater_' . $screen);
		$inner->setData($data);
		$inner->screen = $screen;
		$inner->resetUrl = $this->url(['status' => 'reset']);
		$inner->logUrl = $this->url(['do' => 'log']);
		$inner->settingsUrl = $this->url(['do' => 'settings']);

		$frame = new BackendTemplate('be_themeupdater');
		$frame->screen = $screen;
		$frame->version = ThemeUpdater::VERSION;
		$frame->overviewUrl = $this->url(['status' => 'ready']);
		$frame->content = $inner->parse();
		$frame->steps = $this->progressSteps(\is_string($data['step'] ?? null) ? $data['step'] : $screen);
		$frame->messages = Message::generate();

		return $frame->parse();
	}

	/**
	 * @param list<string> $names
	 */
	private function hasTemplates(array $names): bool
	{
		foreach ($names as $name)
		{
			if (!is_file($this->projectDir . '/' . SelfUpdater::MODULE_DIR . '/templates/' . $name . '.html5'))
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * Minimal repair screen without any module template or language file
	 * (6.2, "Kopie abgebrochen"): fixed English markup, a plain POST form the
	 * step handler accepts with or without backend.js.
	 *
	 * @param array<string, mixed> $data
	 */
	private function renderRepairFallback(array $data): string
	{
		$container = System::getContainer();
		$tokenManager = $container->get('contao.csrf.token_manager');
		$token = $tokenManager instanceof ContaoCsrfTokenManager ? $tokenManager->getDefaultTokenValue() : '';
		$errors = \is_array($data['errors'] ?? null) ? $data['errors'] : [];
		$html = '<div class="tl_theme_updater tl_theme_updater_notice"><h2 class="sub_headline">Theme updater incomplete</h2>';
		$html .= '<div class="tl_message"><p class="tl_info">' . StringUtil::specialchars(sprintf('The files of theme updater %s are incomplete (for example after an interrupted self-update). Please install the current package again.', ThemeUpdater::VERSION)) . '</p>';

		foreach ($errors as $error)
		{
			$html .= '<p class="tl_error">' . StringUtil::specialchars((string) $error) . '</p>';
		}

		$html .= '</div>';

		if (($data['canInstall'] ?? false) === true && \is_string($data['formUrl'] ?? null))
		{
			$html .= '<form method="post" action="' . StringUtil::specialcharsAttribute($data['formUrl']) . '" class="tl_form">';
			$html .= '<input type="hidden" name="FORM_SUBMIT" value="' . StringUtil::specialcharsAttribute(self::STEP_FORM) . '">';
			$html .= '<input type="hidden" name="REQUEST_TOKEN" value="' . StringUtil::specialcharsAttribute($token) . '">';
			$html .= '<div class="tl_submit_container"><button type="submit" class="tl_submit">Reinstall the theme updater</button></div></form>';
		}
		elseif (($data['managerInstallation'] ?? false) === true)
		{
			$html .= '<p class="tl_help">This module is managed by Composer. Please update it through the Contao Manager.</p>';
		}
		else
		{
			$html .= '<p class="tl_error">The update server does not name a package for the self-update.</p>';
		}

		return $html . '</div>';
	}

	/**
	 * @return list<array{key: string, label: string, completed: bool, current: bool, url: string}>
	 */
	private function progressSteps(string $screen): array
	{
		$completed = $this->license->completedSteps();
		$current = (string) Input::get('step') ?: $screen;
		$steps = [];

		foreach (self::STEPS as $step)
		{
			$steps[] = [
				'key' => $step,
				'label' => $this->lang('steps', $step),
				'completed' => $step !== 'manual_adjustment' && \in_array($step, $completed, true),
				'current' => $step === $current,
				'url' => $step === 'manual_adjustment' ? $this->url(['status' => 'manual_adjustment']) : '',
			];
		}

		return $steps;
	}

	private function isFormSubmitted(string $formId): bool
	{
		if (!$this->request->isMethod('POST') || Input::post('FORM_SUBMIT') !== $formId)
		{
			return false;
		}

		$this->assertRequestToken();

		return true;
	}

	/**
	 * Contao skips its own token check for requests carrying the XHR header,
	 * so every mutation is verified here as well (specification 5.2).
	 */
	private function assertRequestToken(): void
	{
		if (!$this->hasValidRequestToken())
		{
			throw new InvalidRequestTokenException('Invalid request token.');
		}
	}

	private function hasValidRequestToken(): bool
	{
		$container = System::getContainer();
		$manager = $container->get('contao.csrf.token_manager');
		$tokenName = (string) $container->getParameter('contao.csrf_token_name');

		$token = Input::post('REQUEST_TOKEN');

		return $manager instanceof ContaoCsrfTokenManager && \is_string($token) && $manager->isTokenValid(new CsrfToken($tokenName, $token));
	}

	/**
	 * @param array<string, string> $params
	 */
	private function redirect(array $params): never
	{
		ContaoController::redirect($this->url($params));
	}

	/**
	 * @param array<string, string> $params
	 */
	private function url(array $params): string
	{
		$router = System::getContainer()->get('router');

		if (!$router instanceof RouterInterface)
		{
			throw new \RuntimeException('The router is not available.');
		}

		return $router->generate('contao_backend', array_merge(['do' => self::MODULE], $params));
	}

	private function log(string $message, string $method, bool $error = false): void
	{
		$logger = System::getContainer()->get($error ? 'monolog.logger.contao.error' : 'monolog.logger.contao.general');

		if (!$logger instanceof LoggerInterface)
		{
			return;
		}

		$logger->log($error ? LogLevel::ERROR : LogLevel::INFO, $message, ['contao' => new ContaoContext($method, $error ? ContaoContext::ERROR : ContaoContext::GENERAL)]);
	}

	private function manifest(): Manifest
	{
		if ($this->manifest === null)
		{
			throw new \LogicException('The manifest is loaded in run() before any screen.');
		}

		return $this->manifest;
	}

	private function themeLabel(string $themeKey, Manifest $manifest): string
	{
		foreach ($this->themes() as $key => $theme)
		{
			if (strtolower((string) $key) === $themeKey && \is_array($theme) && \is_string($theme['label'] ?? null))
			{
				return $theme['label'];
			}
		}

		return $manifest->themeName($themeKey) !== '' ? $manifest->themeName($themeKey) : $themeKey;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function themes(): array
	{
		$themes = $this->config['THEMES'] ?? null;

		return \is_array($themes) ? $themes : [];
	}

	private function configString(string $key): string
	{
		$value = $this->config[$key] ?? null;

		return \is_scalar($value) ? trim((string) $value) : '';
	}

	private function configFlag(string $key): bool
	{
		return (bool) ($this->config[$key] ?? false);
	}

	private function debugEnabled(): bool
	{
		return $this->configFlag('debug');
	}

	private function lang(string $group, string $key): string
	{
		$value = $GLOBALS['TL_LANG']['PCT_THEME_UPDATER'][$group][$key] ?? null;

		return \is_string($value) ? $value : $group . '.' . $key;
	}
}
