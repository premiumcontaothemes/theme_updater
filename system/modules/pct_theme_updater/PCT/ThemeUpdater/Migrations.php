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

use Doctrine\DBAL\Connection;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Data migrations of the database step (specification 4.7b) and the
 * template file operations with their backup naming rule (4.7c).
 */
final class Migrations
{
	public const TEMPLATES_DIR = 'templates';

	public const DEPRECATED_FE_PAGE = 'system/modules/pct_theme_templates/deprecated/theme/fe_page.html5';

	/**
	 * Start versions below this get the deprecated fe_page.html5 restored
	 */
	public const FE_PAGE_RESTORE_BELOW = '6.0';

	/**
	 * Template renames per table: old customTpl => new customTpl
	 */
	public const TEMPLATE_RENAMES = [
		'tl_module' => [
			'mod_phone' => 'mod_html_phone',
			'mod_email' => 'mod_html_email',
			'mod_mobilenav_trigger' => 'mod_html_mobilenav_trigger',
			'mod_socials' => 'mod_html_socials',
			'mod_offcanvas_top' => 'mod_html_offcanvas_top',
			'mod_offcanvas_top_trigger' => 'mod_html_offcanvas_top_trigger',
			'mod_search_trigger' => 'mod_html_search_trigger',
			'mod_smartmenu_trigger' => 'mod_html_smartmenu_trigger',
			'mod_totop_link' => 'mod_html_totop_link',
			'mod_cookiebar' => 'mod_html_cookiebar',
			'mod_cookiebar_medium' => 'mod_html_cookiebar_medium',
			'mod_cookiebar_slim' => 'mod_html_cookiebar_slim',
			'mod_customcatalog_view_switch' => 'mod_html_customcatalog_view_switch',
			'mod_eventteaser_v1' => 'mod_eventlist_teaser_v1',
			'mod_newsteaser' => 'mod_newslist_teaser',
			'mod_newsteaser_v6' => 'mod_newslist_teaser_v6',
			'mod_navigation_mobile' => 'mod_navigation_mobile_vertical',
		],
		'tl_content' => [
			'ce_accordion_v2' => 'ce_accordionStart_v2',
			'ce_accordion_single_v2' => 'ce_accordionSingle_v2',
		],
		'tl_form_field' => [
			'form_textfield_datepicker_short' => 'form_text_datepicker_short',
			'form_textfield_datepicker' => 'form_text_datepicker',
			'form_textfield_floatlabel' => 'form_text_floatlabel',
			'form_textfield_timepicker' => 'form_text_timepicker',
			'form_textfield' => 'form_text',
		],
	];

	/**
	 * HTML modules that used an insert tag on the old templates/layout folder
	 * become plain modules with the matching mod_html_* template.
	 */
	public const HTML_MODULE_TEMPLATES = [
		'mobilenav_trigger',
		'totop_link',
		'offcanvas_top_trigger',
		'search_trigger',
		'smartmenu_trigger',
	];

	/**
	 * @return list<array{sql: string, params: list<string>}>
	 */
	public static function templateRenameStatements(string $table): array
	{
		$statements = [];

		foreach (self::TEMPLATE_RENAMES[$table] ?? [] as $old => $new)
		{
			$statements[] = [
				'sql' => sprintf('UPDATE %s SET customTpl = ? WHERE customTpl = ?', $table),
				'params' => [$new, $old],
			];
		}

		return $statements;
	}

	/**
	 * @return list<array{sql: string, params: list<string>}>
	 */
	public static function htmlModuleStatements(): array
	{
		$statements = [];

		foreach (self::HTML_MODULE_TEMPLATES as $name)
		{
			foreach (['mod_' . $name, 'mod_html_' . $name] as $template)
			{
				$statements[] = [
					'sql' => "UPDATE tl_module SET customTpl = ?, html = '' WHERE html LIKE ?",
					'params' => ['mod_html_' . $name, '%layout/' . $template . '%'],
				];
			}
		}

		return $statements;
	}

	/**
	 * All statement-only migrations of 4.7b in execution order (tl_page needs
	 * row processing, see stripFontIconClass()).
	 *
	 * @return list<array{sql: string, params: list<string>}>
	 */
	public static function dataStatements(): array
	{
		return array_merge(
			self::templateRenameStatements('tl_module'),
			self::htmlModuleStatements(),
			self::templateRenameStatements('tl_content'),
			self::templateRenameStatements('tl_form_field')
		);
	}

	/**
	 * tl_page: remove the fontIcon classes from cssClass token by token, so a
	 * longer class name that merely contains the icon name survives; then
	 * normalise whitespace (4.7b).
	 */
	public static function stripFontIconClass(string $cssClass, string $fontIcon): string
	{
		$iconTokens = preg_split('/\s+/', trim($fontIcon), -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$classTokens = preg_split('/\s+/', trim($cssClass), -1, PREG_SPLIT_NO_EMPTY) ?: [];

		if ($iconTokens !== [])
		{
			$classTokens = array_values(array_diff($classTokens, $iconTokens));
		}

		return implode(' ', $classTokens);
	}

	/**
	 * Backup targets are never overwritten: an existing target gets a
	 * timestamp suffix, a second collision within the same second a counter.
	 *
	 * @param callable(string): bool $exists
	 */
	public static function backupName(string $path, bool $isDirectory, callable $exists, int $time): string
	{
		if (!$exists($path))
		{
			return $path;
		}

		$extension = '';
		$base = $path;

		if (!$isDirectory)
		{
			$extension = pathinfo($path, PATHINFO_EXTENSION);
			$extension = $extension === '' ? '' : '.' . $extension;
			$base = substr($path, 0, \strlen($path) - \strlen($extension));
		}

		$stamped = $base . '_' . date('Ymd_His', $time);

		if (!$exists($stamped . $extension))
		{
			return $stamped . $extension;
		}

		for ($counter = 2; ; $counter++)
		{
			$candidate = $stamped . '_' . $counter . $extension;

			if (!$exists($candidate))
			{
				return $candidate;
			}
		}
	}

	/**
	 * Run the data migrations of 4.7b on the connection. Every statement is
	 * reported through $log with its affected rows.
	 *
	 * @param callable(string): void $log
	 *
	 * @throws \Doctrine\DBAL\Exception
	 */
	public static function runDataMigrations(Connection $connection, callable $log): void
	{
		$failure = null;

		try
		{
			foreach (self::dataStatements() as $statement)
			{
				$affected = $connection->executeStatement($statement['sql'], $statement['params']);
				$log(sprintf('%s [%s]: %d row(s)', $statement['sql'], implode(', ', $statement['params']), $affected));
			}

			self::stripFontIconClasses($connection, $log);
		}
		catch (\Throwable $exception)
		{
			$failure = $exception;
		}

		// The slider part runs whatever happened before it (4.7b); an earlier
		// failure is still reported afterwards, never swallowed
		try
		{
			self::replaceRevolutionSliderTemplate($connection, $log);
		}
		catch (\Throwable $exception)
		{
			if ($failure === null)
			{
				throw $exception;
			}

			throw new \RuntimeException($failure->getMessage() . '; ' . $exception->getMessage(), 0, $failure);
		}

		if ($failure !== null)
		{
			throw $failure;
		}
	}

	/**
	 * tl_revolutionslider: the opt-in variant of the slider script template is
	 * no longer shipped, and the slider loads its template by the stored name,
	 * so a page with the old value cannot be rendered. Only the exact old value
	 * changes; the comparison runs in PHP because the usual case-insensitive
	 * collation would also match a customer template that differs in case.
	 * Runs independently of the tl_page part.
	 *
	 * @param callable(string): void $log
	 */
	public static function replaceRevolutionSliderTemplate(Connection $connection, callable $log): void
	{
		$schemaManager = $connection->createSchemaManager();

		if (!$schemaManager->tablesExist(['tl_revolutionslider']) || !\in_array('jstemplate', array_map('strtolower', array_keys($schemaManager->listTableColumns('tl_revolutionslider'))), true))
		{
			$log('tl_revolutionslider has no jsTemplate column, nothing to migrate.');

			return;
		}

		$rows = $connection->fetchAllAssociative('SELECT id, jsTemplate FROM tl_revolutionslider WHERE jsTemplate = ?', ['js_revoslider_default_optin']);
		$changed = 0;

		foreach ($rows as $row)
		{
			if (($row['jsTemplate'] ?? null) !== 'js_revoslider_default_optin')
			{
				continue;
			}

			$connection->executeStatement('UPDATE tl_revolutionslider SET jsTemplate = ? WHERE id = ?', ['js_revoslider_default', $row['id']]);
			$changed++;
		}

		$log(sprintf('tl_revolutionslider.jsTemplate js_revoslider_default_optin -> js_revoslider_default: %d row(s)', $changed));
	}

	/**
	 * tl_page: remove the font icon class from cssClass and normalise its
	 * whitespace where addFontIcon is set. Row by row, as the rule is token
	 * based (see stripFontIconClass()).
	 *
	 * @param callable(string): void $log
	 */
	public static function stripFontIconClasses(Connection $connection, callable $log): void
	{
		$columns = array_map('strtolower', array_keys($connection->createSchemaManager()->listTableColumns('tl_page')));

		if (!\in_array('addfonticon', $columns, true) || !\in_array('fonticon', $columns, true) || !\in_array('cssclass', $columns, true))
		{
			$log('tl_page has no font icon columns, nothing to migrate.');

			return;
		}

		// Every row with addFontIcon: the removal is a no-op for an empty icon, the whitespace rule still applies (4.7b wording)
		$rows = $connection->fetchAllAssociative("SELECT id, cssClass, fontIcon FROM tl_page WHERE addFontIcon = '1'");
		$changed = 0;

		foreach ($rows as $row)
		{
			$cssClass = (string) ($row['cssClass'] ?? '');
			$stripped = self::stripFontIconClass($cssClass, (string) ($row['fontIcon'] ?? ''));

			if ($stripped === $cssClass)
			{
				continue;
			}

			$connection->executeStatement('UPDATE tl_page SET cssClass = ? WHERE id = ?', [$stripped, $row['id']]);
			$changed++;
		}

		$log(sprintf('tl_page.cssClass without fontIcon: %d row(s)', $changed));
	}

	/**
	 * Template file operations of 4.7c in the specified order. Backups never
	 * overwrite an existing backup (see backupName()); every backup and every
	 * deletion is reported through $log.
	 *
	 * @param callable(string): void $log
	 *
	 * @throws \Symfony\Component\Filesystem\Exception\IOException
	 */
	public static function runTemplateOperations(string $projectDir, string $startVersion, callable $log, ?int $time = null): void
	{
		$filesystem = new Filesystem();
		$templates = rtrim($projectDir, '/') . '/' . self::TEMPLATES_DIR;
		$time ??= time();
		$exists = static fn (string $path): bool => file_exists($path) || is_link($path);

		Installer::invalidateOpcacheDirectory($templates);

		// templates/layout/ -> templates/layout_backup/
		self::moveToBackup($filesystem, $projectDir, $templates . '/layout', $templates . '/layout_backup', true, $exists, $time, $log);

		// templates/be_tinyMCE.html5 -> be_tinyMCE_backup.html5
		self::moveToBackup($filesystem, $projectDir, $templates . '/be_tinyMCE.html5', $templates . '/be_tinyMCE_backup.html5', false, $exists, $time, $log);

		// set_* and import_* files -> templates/theme_updater_backup/
		$backupDir = $templates . '/theme_updater_backup';
		$filesystem->mkdir($backupDir);

		foreach (self::rootFiles($templates, ['set_*', 'import_*']) as $file)
		{
			self::moveToBackup($filesystem, $projectDir, $file, $backupDir . '/' . basename($file), false, $exists, $time, $log);
		}

		// demo_* files in the templates root are deleted
		foreach (self::rootFiles($templates, ['demo_*']) as $file)
		{
			$filesystem->remove($file);
			$log(sprintf('Deleted %s', self::relative($projectDir, $file)));
		}

		// Older start versions get the deprecated fe_page.html5 back; without the
		// replacement the active template is left in place and the step fails
		if ($startVersion !== '' && version_compare($startVersion, self::FE_PAGE_RESTORE_BELOW, '<'))
		{
			$deprecated = rtrim($projectDir, '/') . '/' . self::DEPRECATED_FE_PAGE;

			if (!is_file($deprecated) || !is_readable($deprecated))
			{
				throw new \RuntimeException(sprintf('%s is missing, fe_page.html5 was left untouched.', self::DEPRECATED_FE_PAGE));
			}

			self::moveToBackup($filesystem, $projectDir, $templates . '/fe_page.html5', $templates . '/fe_page_backup_themeupdater.html5', false, $exists, $time, $log);
			$filesystem->copy($deprecated, $templates . '/fe_page.html5', true);
			$log(sprintf('Restored %s from %s', self::TEMPLATES_DIR . '/fe_page.html5', self::DEPRECATED_FE_PAGE));
		}
	}

	/**
	 * Move $source to $target or, when $target exists, to a stamped name; the
	 * chosen name is checked once more right before the move. The log line
	 * names source and chosen target relative to the project (4.7c).
	 *
	 * @param callable(string): bool $exists
	 * @param callable(string): void $log
	 */
	private static function moveToBackup(Filesystem $filesystem, string $projectDir, string $source, string $target, bool $isDirectory, callable $exists, int $time, callable $log): void
	{
		if (!$exists($source))
		{
			return;
		}

		$name = self::backupName($target, $isDirectory, $exists, $time);

		if ($exists($name))
		{
			throw new \RuntimeException(sprintf('Backup target "%s" appeared before the move.', basename($name)));
		}

		$filesystem->rename($source, $name);
		$log(sprintf('Moved %s to %s', self::relative($projectDir, $source), self::relative($projectDir, $name)));
	}

	/**
	 * Files (not folders) directly in $dir matching one of the glob patterns
	 *
	 * @param list<string> $patterns
	 *
	 * @return list<string> absolute paths, sorted
	 */
	private static function rootFiles(string $dir, array $patterns): array
	{
		$files = [];

		// scandir plus fnmatch: glob() would misread metacharacters in the project path
		foreach (Installer::childEntries($dir) as $name)
		{
			foreach ($patterns as $pattern)
			{
				if (fnmatch($pattern, $name) && is_file($dir . '/' . $name))
				{
					$files[] = $dir . '/' . $name;
					break;
				}
			}
		}

		return $files;
	}

	private static function relative(string $projectDir, string $path): string
	{
		return ltrim(substr($path, \strlen(rtrim($projectDir, '/'))), '/');
	}
}
