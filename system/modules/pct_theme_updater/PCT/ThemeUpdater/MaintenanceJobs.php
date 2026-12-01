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

use Contao\BackendTemplate;
use Contao\Controller as ContaoController;
use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\Exception\InvalidRequestTokenException;
use Contao\CoreBundle\Monolog\ContaoContext;
use Contao\Environment;
use Contao\Input;
use Contao\Message;
use Contao\StringUtil;
use Contao\System;
use Doctrine\DBAL\Connection;
use PCT\ThemeUpdater;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\CsrfToken;

/**
 * The three maintenance jobs (specification 4.11): their transformation
 * rules as pure functions, their database runs on a DBAL connection and the
 * maintenance screen that offers them to administrators only, per POST with
 * a valid request token.
 */
final class MaintenanceJobs
{
	public const FORM_ID = 'pct_themeupdater_jobs';

	public const JOB_NEWS_ORDER = 'news_order';

	public const JOB_CROP = 'center_center_to_crop';

	public const JOB_FORM_TEXT = 'form_textfield_form_text';

	public const JOBS = [self::JOB_NEWS_ORDER, self::JOB_CROP, self::JOB_FORM_TEXT];

	public const NEWS_ORDER_OLD = 'date DESC';

	public const NEWS_ORDER_NEW = 'order_date_desc';

	public const CROP_OLD = 'center_center';

	public const CROP_NEW = 'crop';

	/**
	 * Columns holding serialised image size arrays: table => columns. The
	 * customcatalog column only exists when CustomCatalog is installed.
	 */
	public const SIZE_COLUMNS = [
		'tl_module' => ['imgSize', 'customcatalog_imgSize'],
		'tl_content' => ['size'],
		'tl_pct_customelement_attribute' => ['size'],
	];

	/**
	 * Tables whose pct_customelement column carries attribute values with
	 * image sizes ("<alias>_size").
	 */
	public const CUSTOMELEMENT_TABLES = ['tl_content', 'tl_module'];

	public const CUSTOMELEMENT_COLUMN = 'pct_customelement';

	/**
	 * news_order: the removed sort value becomes the current one; null when
	 * the value is not the old one.
	 */
	public static function convertNewsOrder(string $value): ?string
	{
		return $value === self::NEWS_ORDER_OLD ? self::NEWS_ORDER_NEW : null;
	}

	/**
	 * form_textfield_form_text: the five tl_form_field renames of 4.7b; null
	 * when the template is not one of the old names.
	 */
	public static function convertFormTemplate(string $customTpl): ?string
	{
		return Migrations::TEMPLATE_RENAMES['tl_form_field'][$customTpl] ?? null;
	}

	/**
	 * Replace "center_center" at index 2 of a serialised size array. Returns
	 * null when nothing changes (invalid input, fewer than three entries or a
	 * different crop mode).
	 */
	public static function convertSizeArray(string $serialized): ?string
	{
		$size = self::unserializeArray($serialized);

		if ($size === null || !self::replaceCropMode($size))
		{
			return null;
		}

		return serialize($size);
	}

	/**
	 * Same rule for every "*_size" value inside a serialised pct_customelement
	 * array (values may be arrays or serialised strings). Null when unchanged.
	 */
	public static function convertCustomElementSizes(string $serialized): ?string
	{
		$data = self::unserializeArray($serialized);

		if ($data === null || !\is_array($data['values'] ?? null))
		{
			return null;
		}

		$changed = false;

		foreach ($data['values'] as $key => $value)
		{
			if (!str_ends_with((string) $key, '_size'))
			{
				continue;
			}

			if (\is_array($value))
			{
				if (self::replaceCropMode($value))
				{
					$data['values'][$key] = $value;
					$changed = true;
				}

				continue;
			}

			if (\is_string($value))
			{
				$converted = self::convertSizeArray($value);

				if ($converted !== null)
				{
					$data['values'][$key] = $converted;
					$changed = true;
				}
			}
		}

		return $changed ? serialize($data) : null;
	}

	/**
	 * Rows tl_module.news_order still holds the removed sort value for; 0
	 * without the news bundle (no such column).
	 */
	public static function countNewsOrderRows(Connection $connection): int
	{
		if (!self::hasColumn($connection, 'tl_module', 'news_order'))
		{
			return 0;
		}

		return (int) $connection->fetchOne('SELECT COUNT(*) FROM tl_module WHERE news_order = ?', [self::NEWS_ORDER_OLD]);
	}

	/**
	 * @return int affected rows
	 */
	public static function runNewsOrder(Connection $connection): int
	{
		if (!self::hasColumn($connection, 'tl_module', 'news_order'))
		{
			return 0;
		}

		return (int) $connection->executeStatement('UPDATE tl_module SET news_order = ? WHERE news_order = ?', [self::NEWS_ORDER_NEW, self::NEWS_ORDER_OLD]);
	}

	/**
	 * Index 2 of the size arrays and of the "*_size" values inside
	 * pct_customelement: center_center becomes crop. Row by row, because the
	 * values are serialised.
	 *
	 * @return int changed rows
	 */
	public static function runCropMode(Connection $connection): int
	{
		$changed = 0;

		foreach (self::SIZE_COLUMNS as $table => $columns)
		{
			foreach ($columns as $column)
			{
				$changed += self::convertColumn($connection, $table, $column, [self::class, 'convertSizeArray']);
			}
		}

		foreach (self::CUSTOMELEMENT_TABLES as $table)
		{
			$changed += self::convertColumn($connection, $table, self::CUSTOMELEMENT_COLUMN, [self::class, 'convertCustomElementSizes']);
		}

		return $changed;
	}

	/**
	 * @return int affected rows
	 */
	public static function runFormTemplates(Connection $connection): int
	{
		if (!self::hasColumn($connection, 'tl_form_field', 'customTpl'))
		{
			return 0;
		}

		$affected = 0;

		foreach (Migrations::templateRenameStatements('tl_form_field') as $statement)
		{
			$affected += (int) $connection->executeStatement($statement['sql'], $statement['params']);
		}

		return $affected;
	}

	/**
	 * @return int affected or changed rows
	 *
	 * @throws \InvalidArgumentException for an unknown job
	 */
	public static function runJob(Connection $connection, string $job): int
	{
		return match ($job)
		{
			self::JOB_NEWS_ORDER => self::runNewsOrder($connection),
			self::JOB_CROP => self::runCropMode($connection),
			self::JOB_FORM_TEXT => self::runFormTemplates($connection),
			default => throw new \InvalidArgumentException(sprintf('Unknown maintenance job "%s".', $job)),
		};
	}

	/**
	 * Jobs offered on the screen: news_order only while rows match (4.11).
	 *
	 * @return list<string>
	 */
	public static function offeredJobs(Connection $connection): array
	{
		$jobs = [];

		foreach (self::JOBS as $job)
		{
			if ($job === self::JOB_NEWS_ORDER && self::countNewsOrderRows($connection) === 0)
			{
				continue;
			}

			$jobs[] = $job;
		}

		return $jobs;
	}

	/**
	 * Selected job ids from a posted value, limited to the offered ones.
	 *
	 * @param list<string> $offered
	 *
	 * @return list<string>
	 */
	public static function selectedJobs(mixed $posted, array $offered): array
	{
		if (!\is_array($posted))
		{
			return [];
		}

		$selected = [];

		foreach ($posted as $job)
		{
			if (\is_string($job) && \in_array($job, $offered, true) && !\in_array($job, $selected, true))
			{
				$selected[] = $job;
			}
		}

		return $selected;
	}

	/**
	 * The maintenance screen (4.11): empty unless the updater license is
	 * valid; jobs run only per POST with a valid request token.
	 */
	public function render(): string
	{
		System::loadLanguageFile('tl_maintenance');

		$container = System::getContainer();
		$projectDir = (string) $container->getParameter('kernel.project_dir');
		$requestStack = $container->get('request_stack');

		if (!$requestStack instanceof RequestStack || $requestStack->getCurrentRequest() === null)
		{
			return '';
		}

		$request = $requestStack->getCurrentRequest();

		// The state lives in the session attributes (4.3); without a session
		// the maintenance screen simply stays empty
		if (!$request->hasSession())
		{
			return '';
		}

		$session = $request->getSession();

		$config = $GLOBALS['PCT_THEME_UPDATER'] ?? null;
		$config = \is_array($config) ? $config : [];
		$license = new License($projectDir, $session);
		$api = Api::create($config, ThemeUpdater::VERSION, ($config['debug'] ?? false) ? fn (string $url) => $this->log('API request: ' . $url, Api::class . '::request') : null);

		if (!$license->validateUpdaterLicense($api, Preflight::normalizeHost((string) Environment::get('host'))))
		{
			return '';
		}

		$connection = $container->get('database_connection');

		if (!$connection instanceof Connection)
		{
			return '';
		}

		$offered = self::offeredJobs($connection);

		if ($request->isMethod('POST') && Input::post('FORM_SUBMIT') === self::FORM_ID)
		{
			if (!$this->hasValidRequestToken())
			{
				throw new InvalidRequestTokenException('Invalid request token.');
			}

			$selected = self::selectedJobs(Input::post('jobs'), $offered);
			$results = [];

			foreach ($selected as $job)
			{
				$rows = self::runJob($connection, $job);
				$this->log(sprintf('Maintenance job %s: %d row(s)', $job, $rows), __METHOD__);
				$results[] = sprintf('%s: %d', $this->lang('jobs', $job), $rows);
			}

			if ($results === [])
			{
				Message::addInfo($this->lang('maintenance', 'nothing_selected'), self::class);
			}
			else
			{
				Message::addConfirmation(StringUtil::specialchars($this->lang('maintenance', 'done') . ' ' . implode(', ', $results)), self::class);
			}

			ContaoController::reload();
		}

		$jobs = [];

		foreach ($offered as $job)
		{
			$jobs[] = [
				'id' => $job,
				'title' => $this->lang('jobs', $job),
				'description' => $this->lang('jobs_help', $job),
			];
		}

		// The module stylesheet is bound to the updater module (BE_MOD), not to do=maintenance
		$GLOBALS['TL_CSS'][] = SelfUpdater::MODULE_DIR . '/assets/backend.css';

		$template = new BackendTemplate('be_themeupdater_maintenance');
		$template->formId = self::FORM_ID;
		$template->jobs = $jobs;
		$template->message = Message::generateUnwrapped(self::class);
		$template->version = ThemeUpdater::VERSION;

		return $template->parse();
	}

	/**
	 * @param callable(string): (string|null) $convert
	 *
	 * @return int changed rows
	 */
	private static function convertColumn(Connection $connection, string $table, string $column, callable $convert): int
	{
		if (!self::hasColumn($connection, $table, $column))
		{
			return 0;
		}

		$rows = $connection->fetchAllAssociative(sprintf('SELECT id, %s AS value FROM %s WHERE %s LIKE ?', $column, $table, $column), ['%' . self::CROP_OLD . '%']);
		$changed = 0;

		foreach ($rows as $row)
		{
			$converted = $convert((string) ($row['value'] ?? ''));

			if ($converted === null)
			{
				continue;
			}

			$connection->executeStatement(sprintf('UPDATE %s SET %s = ? WHERE id = ?', $table, $column), [$converted, $row['id']]);
			$changed++;
		}

		return $changed;
	}

	private static function hasColumn(Connection $connection, string $table, string $column): bool
	{
		$schemaManager = $connection->createSchemaManager();

		if (!$schemaManager->tablesExist([$table]))
		{
			return false;
		}

		$columns = array_map('strtolower', array_keys($schemaManager->listTableColumns($table)));

		return \in_array(strtolower($column), $columns, true);
	}

	/**
	 * @param array<int|string, mixed> $size
	 */
	private static function replaceCropMode(array &$size): bool
	{
		if (($size[2] ?? null) !== self::CROP_OLD)
		{
			return false;
		}

		$size[2] = self::CROP_NEW;

		return true;
	}

	/**
	 * Same rules as Contao's StringUtil::deserialize(): only serialised
	 * arrays, and none that embed objects (they would come back as
	 * __PHP_Incomplete_Class and be re-serialised). Not the Contao method
	 * itself, because it raises a warning per affected row.
	 *
	 * @return array<int|string, mixed>|null
	 */
	private static function unserializeArray(string $serialized): ?array
	{
		if ($serialized === '' || !str_starts_with($serialized, 'a:') || preg_match('/[OoC]:\+?[0-9]+:"/', $serialized))
		{
			return null;
		}

		$data = @unserialize($serialized, ['allowed_classes' => false]);

		return \is_array($data) ? $data : null;
	}

	/**
	 * Contao skips its own token check for requests carrying the XHR header,
	 * so the module verifies every mutation itself (specification 5.2).
	 */
	private function hasValidRequestToken(): bool
	{
		$container = System::getContainer();
		$manager = $container->get('contao.csrf.token_manager');
		$tokenName = (string) $container->getParameter('contao.csrf_token_name');
		$token = Input::post('REQUEST_TOKEN');

		return $manager instanceof ContaoCsrfTokenManager && \is_string($token) && $manager->isTokenValid(new CsrfToken($tokenName, $token));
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

	private function lang(string $group, string $key): string
	{
		$value = $GLOBALS['TL_LANG']['PCT_THEME_UPDATER'][$group][$key] ?? null;

		return \is_string($value) ? $value : $group . '.' . $key;
	}
}
