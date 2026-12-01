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

use Contao\CoreBundle\Analyzer\HtaccessAnalyzer;
use Contao\CoreBundle\Util\SymlinkUtil;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

/**
 * Self-update of the module (specification 4.10, 3.6) and the cleanup of
 * files an earlier version left behind (6.2). Pure functions of their
 * arguments; download and unpacking are shared with the theme update.
 */
final class SelfUpdater
{
	public const MODULE_DIR = 'system/modules/pct_theme_updater';

	public const VENDOR_DIR = 'vendor/premium-contao-themes/theme_updater';

	/**
	 * The module folder Contao links into the public directory
	 * (SymlinksCommand::symlinkModules())
	 */
	public const ASSETS_DIR = 'assets';

	/**
	 * Asset that tells a folder serving the assets from one that hides them
	 * (kept registered by a test)
	 */
	public const ASSETS_PROBE = 'backend.js';

	/**
	 * Root folder inside the self-update package: theme_updater-<version>
	 */
	public const PACKAGE_FOLDER_PREFIX = 'theme_updater-';

	/**
	 * Files an old client leaves next to the module in the module folder;
	 * they are removed after the copy (4.10).
	 */
	public const STRAY_FILES = ['composer.json', 'README.md'];

	/**
	 * Files of earlier versions the new module does not use, relative to
	 * the module folder (6.2/4). The new template and asset names differ on
	 * purpose so this list is unambiguous.
	 * The two exception.php language files belong here because Contao takes
	 * every language file of a module into its language cache, so a leftover
	 * would keep being loaded.
	 */
	public const LEGACY_FILES = [
		'PCT/ThemeUpdater/InstallerHelper.php',
		'PCT/ThemeUpdater/Maintenance/Jobs.php',
		'templates/be_pct_theme_updater.html5',
		'templates/be_js_pct_theme_updater.html5',
		'templates/pct_theme_updater_breadcrumb.html5',
		'templates/be_maintenance_theme_updater.html5',
		'assets/css/be_styles.css',
		'config/autoload.ini',
		'languages/de/exception.php',
		'languages/en/exception.php',
	];

	/**
	 * Legacy folders whose files are all removed (assets/img/*)
	 */
	public const LEGACY_FOLDERS = ['assets/img'];

	/**
	 * Folders that are removed once the cleanup has emptied them
	 */
	public const LEGACY_EMPTY_FOLDERS = ['PCT/ThemeUpdater/Maintenance', 'assets/css', 'assets/img'];

	/**
	 * A symlinked module folder or the vendor package means Composer manages
	 * the module; then only the Contao Manager may update it.
	 */
	public static function isManagerInstallation(string $projectDir): bool
	{
		return is_link($projectDir . '/' . self::MODULE_DIR) || file_exists($projectDir . '/' . self::VENDOR_DIR);
	}

	/**
	 * File name of the self-update package from the manifest URL: the last
	 * path segment (a query string is ignored), accepted only as a plain
	 * ".zip" name because it becomes a path inside tmpFolder.
	 */
	public static function packageFileName(string $url): ?string
	{
		$path = parse_url(trim($url), PHP_URL_PATH);

		if (!\is_string($path) || $path === '')
		{
			return null;
		}

		$name = rawurldecode(basename($path));

		// Lower-case ".zip" only: the unpack folder name is derived case-sensitively
		return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.zip$/', $name) && !str_contains($name, '..') ? $name : null;
	}

	/**
	 * Version the package's config.php defines (PCT_THEME_UPDATER), read from
	 * the PHP tokens without executing the file: comments and strings are
	 * skipped, and only one unambiguous definition counts. Null otherwise; a
	 * package without a version is never installed.
	 *
	 * This judges the packages of the own update server (the manifest names
	 * them, fetched over verified TLS) so that an older release is never
	 * copied over a newer one; it is not a sandbox against hostile PHP. Any
	 * construct that could define the constant another way (a function
	 * alias, a dynamic call through the string "define") refuses the package.
	 */
	public static function packageVersion(string $sourceDir): ?string
	{
		$config = @file_get_contents(rtrim($sourceDir, '/') . '/config/config.php');

		if (!\is_string($config))
		{
			return null;
		}

		$tokens = array_values(array_filter(token_get_all($config), static fn (mixed $token): bool => !\is_array($token) || !\in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
		$versions = [];

		foreach ($tokens as $index => $token)
		{
			// "use function …" could alias define(), and the string "define" a dynamic call
			if (\is_array($token) && (($token[0] === T_USE && \is_array($tokens[$index + 1] ?? null) && $tokens[$index + 1][0] === T_FUNCTION) || ($token[0] === T_CONSTANT_ENCAPSED_STRING && strcasecmp((string) self::unquote($token[1]), 'define') === 0)))
			{
				return null;
			}

			if (!\is_array($token) || !\in_array(strtolower(ltrim($token[1], '\\')), ['define'], true) || !\in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true))
			{
				continue;
			}

			// A method or static call named define() is not the global function
			$previous = $tokens[$index - 1] ?? null;

			if (\is_array($previous) && \in_array($previous[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true))
			{
				continue;
			}

			// Exactly define ( 'NAME' , 'VALUE' ) with two plain literals; every other
			// define() call is one that cannot be judged, so the package is refused
			$name = $tokens[$index + 2] ?? null;
			$value = $tokens[$index + 4] ?? null;

			// The name literal must be the whole first argument ("," follows it) before it is compared:
			// a composed name could still denote this constant
			if (($tokens[$index + 1] ?? null) !== '(' || !\is_array($name) || $name[0] !== T_CONSTANT_ENCAPSED_STRING || ($tokens[$index + 3] ?? null) !== ',')
			{
				return null;
			}

			$constant = self::unquote($name[1]);

			if ($constant === null)
			{
				return null;
			}

			if ($constant !== 'PCT_THEME_UPDATER')
			{
				continue;
			}

			// The value literal must be the whole second argument: ")" has to follow it
			if (!\is_array($value) || $value[0] !== T_CONSTANT_ENCAPSED_STRING || ($tokens[$index + 5] ?? null) !== ')')
			{
				return null;
			}

			$version = self::unquote($value[1]);

			if ($version === null)
			{
				return null;
			}

			$versions[] = $version;
		}

		$versions = array_values(array_unique($versions));

		if (\count($versions) !== 1 || !preg_match('/^[0-9]+(?:\\.[0-9]+)*(?:[.-][A-Za-z0-9]+)*$/', $versions[0]))
		{
			return null;
		}

		return $versions[0];
	}

	/**
	 * Plain single- or double-quoted PHP string literal without escapes or
	 * interpolation; null for anything else.
	 */
	private static function unquote(string $literal): ?string
	{
		if (\strlen($literal) < 2 || !\in_array($literal[0], ["'", '"'], true) || $literal[0] !== substr($literal, -1) || str_contains($literal, '\\') || str_contains($literal, '$'))
		{
			return null;
		}

		return substr($literal, 1, -1);
	}

	/**
	 * The module folder inside the unpacked package. Expected is
	 * theme_updater-<name without .zip>/system/modules/pct_theme_updater/
	 * (3.6); when that folder is missing, a single other theme_updater-*
	 * folder carrying the module is accepted. Null when there is none or the
	 * choice is ambiguous.
	 */
	public static function locateModuleSource(string $unzippedDir, string $packageFileName): ?string
	{
		$unzippedDir = rtrim($unzippedDir, '/');
		$expected = $unzippedDir . '/' . self::PACKAGE_FOLDER_PREFIX . Path::getFilenameWithoutExtension($packageFileName, '.zip') . '/' . self::MODULE_DIR;

		if (self::isModuleFolder($expected))
		{
			return $expected;
		}

		$candidates = [];

		foreach (Installer::childDirectories($unzippedDir) as $folder)
		{
			$candidate = $unzippedDir . '/' . $folder . '/' . self::MODULE_DIR;

			if (str_starts_with($folder, self::PACKAGE_FOLDER_PREFIX) && self::isModuleFolder($candidate))
			{
				$candidates[] = $candidate;
			}
		}

		return \count($candidates) === 1 ? $candidates[0] : null;
	}

	/**
	 * Copy the unpacked module over the installed one in place (4.10): no
	 * deletion of existing files, then the stray package files are removed.
	 * Every file is written next to its target and renamed into place, so a
	 * parallel request never sees a truncated class file (6.2).
	 *
	 * @param callable(string): void $log
	 *
	 * @return list<string> the removed stray files, relative to the module folder
	 *
	 * @throws \RuntimeException when the source or target is not usable
	 * @throws IOException       when a file operation fails
	 */
	public static function install(string $sourceDir, string $projectDir, callable $log): array
	{
		$target = rtrim($projectDir, '/') . '/' . self::MODULE_DIR;

		if (!self::isModuleFolder($sourceDir))
		{
			throw new \RuntimeException('The self-update package does not contain the module.');
		}

		if (is_link($target) || file_exists(rtrim($projectDir, '/') . '/' . self::VENDOR_DIR))
		{
			throw new \RuntimeException('The module is managed by Composer; the self-update must not touch it.');
		}

		$filesystem = new Filesystem();
		self::copyTreeAtomically($sourceDir, $target, $filesystem);
		$log(sprintf('Copied the self-update package over %s', self::MODULE_DIR));

		$removed = [];

		foreach (self::STRAY_FILES as $file)
		{
			if (is_file($target . '/' . $file))
			{
				$filesystem->remove($target . '/' . $file);
				$removed[] = $file;
			}
		}

		if ($removed !== [])
		{
			$log('Removed from the module folder: ' . implode(', ', $removed));
		}

		return $removed;
	}

	/**
	 * Link the module's own assets folder into the public directory when the
	 * link is missing or leads nowhere (6.2/4a). Contao creates the link only
	 * in its symlink rebuild, and only when .htaccess grants access; after an
	 * old client has copied the new module the backend assets answer 404 and
	 * the ajax chain of 4.5 cannot start. Only this one link is created: the
	 * site-wide rebuild of 4.5 removes public/files, public/system/modules
	 * and public/vendor first, which is no allowed side effect of a GET.
	 *
	 * @return bool whether the link was created; false when it already leads
	 *              to the assets, when a folder in its place serves them
	 *              itself, when Composer manages the module, or when the
	 *              module has no .htaccess granting access
	 *
	 * @throws \RuntimeException                                     when the path is occupied by something that does not
	 *                                                              serve the assets, or when the new link does not lead to them
	 * @throws \InvalidArgumentException|\LogicException|IOException from the link itself
	 */
	public static function ensurePublicAssetsLink(string $projectDir, string $webDir): bool
	{
		$projectDir = rtrim($projectDir, '/');

		// Composer owns such an installation; nothing of the module may change it (4.10, 6.1)
		if (self::isManagerInstallation($projectDir))
		{
			return false;
		}

		$assets = $projectDir . '/' . self::MODULE_DIR . '/' . self::ASSETS_DIR;
		$htaccess = $assets . '/.htaccess';

		if (!is_dir($assets) || !is_file($htaccess) || !HtaccessAnalyzer::create(new \SplFileInfo($htaccess))->grantsAccess())
		{
			return false;
		}

		$link = Path::makeRelative($webDir, $projectDir) . '/' . self::MODULE_DIR . '/' . self::ASSETS_DIR;
		$path = $projectDir . '/' . $link;
		$target = realpath($assets);

		if (is_link($path))
		{
			// Only a link that really leads to the assets is left alone; one that leads
			// nowhere or elsewhere is replaced. An unresolvable target (false) never
			// counts as a match, or two false values would let a dead link stay forever
			if (self::resolvesTo(realpath($path), $target))
			{
				return false;
			}
		}
		elseif (file_exists($path))
		{
			// Foreign content is never removed: a folder carrying the assets serves them
			// itself, anything else hides them - and that cause is reported instead of
			// leaving the 404 without an explanation
			if (is_file($path . '/' . self::ASSETS_PROBE))
			{
				return false;
			}

			throw new \RuntimeException(sprintf('The path "%s" is occupied by something that does not serve the module assets.', $link));
		}

		SymlinkUtil::symlink(self::MODULE_DIR . '/' . self::ASSETS_DIR, $link, $projectDir);

		// A symlinked parent below the public path can place the link outside the
		// public directory, where the relative target resolves elsewhere. Instead of
		// a rule about acceptable parents the result is checked: success is claimed
		// only for a link that leads to the assets, anything else is taken back
		if (!self::resolvesTo(realpath($path), $target))
		{
			(new Filesystem())->remove($path);

			throw new \RuntimeException(sprintf('The link "%s" did not resolve to the module assets and was removed again.', $link));
		}

		return true;
	}

	/**
	 * Whether a resolved path and the resolved assets folder are the same
	 * file. Both arguments are realpath() results, so both can be false; two
	 * unresolvable paths are never "the same", or a dead link would count as
	 * current and stay forever.
	 *
	 * Kept apart from ensurePublicAssetsLink() so the failing case (an
	 * inaccessible path) is testable without depending on the user the suite
	 * runs as.
	 *
	 * @internal public for the unit tests only
	 *
	 * @param string|false $resolved
	 * @param string|false $target
	 */
	public static function resolvesTo($resolved, $target): bool
	{
		return $target !== false && $resolved === $target;
	}

	/**
	 * Remove the files of earlier versions, if present (6.2/4). A symlinked
	 * module folder (Composer) is left alone: the package there is clean.
	 *
	 * Runs in the first admin request after the transition (6.2/4), where
	 * Contao's class map can still be the old client's and knows none of the
	 * new classes; the hull loads this class from its file. Every other class
	 * of the module would be "class not found" here, so this method uses none:
	 * childEntries() below is its own listing instead of the Installer's.
	 *
	 * @return list<string> the removed entries, relative to the module folder
	 *
	 * @throws IOException when an entry cannot be removed
	 */
	public static function cleanupLegacyFiles(string $projectDir): array
	{
		$moduleDir = rtrim($projectDir, '/') . '/' . self::MODULE_DIR;

		// Not just the symlinked module folder: a vendor package next to a real folder
		// is a manager installation as well (4.10), and nothing may be removed there
		if (self::isManagerInstallation($projectDir) || !is_dir($moduleDir))
		{
			return [];
		}

		$root = realpath($moduleDir);

		if ($root === false)
		{
			return [];
		}

		$filesystem = new Filesystem();
		$removed = [];

		foreach (self::LEGACY_FILES as $file)
		{
			$path = $moduleDir . '/' . $file;

			if (!self::insideModule($root, $path))
			{
				continue;
			}

			// Asks the disk: with opcache.enable_file_override, is_file() answers from
			// the OPcache and still finds a cached file that is already gone (#9). The
			// folder loop below is safe, its entries come from the real listing
			if (\in_array(@filetype($path), ['file', 'link'], true))
			{
				$filesystem->remove($path);
				$removed[] = $file;
			}
		}

		foreach (self::LEGACY_FOLDERS as $folder)
		{
			$path = $moduleDir . '/' . $folder;

			if (is_link($path) || !is_dir($path) || !self::insideModule($root, $path))
			{
				continue;
			}

			foreach (self::childEntries($path) as $entry)
			{
				if (is_file($path . '/' . $entry) || is_link($path . '/' . $entry))
				{
					$filesystem->remove($path . '/' . $entry);
					$removed[] = $folder . '/' . $entry;
				}
			}
		}

		foreach (self::LEGACY_EMPTY_FOLDERS as $folder)
		{
			$path = $moduleDir . '/' . $folder;

			if (!is_link($path) && is_dir($path) && self::insideModule($root, $path) && self::childEntries($path) === [])
			{
				$filesystem->remove($path);
				$removed[] = $folder . '/';
			}
		}

		return $removed;
	}

	/**
	 * Whether the entry sits physically inside the module folder. Only the
	 * parent is resolved, so a symlinked entry is still removed as a link -
	 * but a symlinked parent folder (languages/de pointing at a shared
	 * customer folder, for example) never lets the cleanup reach the files
	 * behind it: Filesystem::remove() would delete the real target there.
	 */
	private static function insideModule(string $root, string $path): bool
	{
		$parent = realpath(\dirname($path));

		return $parent !== false && ($parent === $root || str_starts_with($parent, $root . '/'));
	}

	/**
	 * Sorted names of the entries directly below $dir. Deliberately a copy of
	 * Installer::childEntries(): the cleanup runs before the class map is
	 * current and must not load another class of this module (see
	 * cleanupLegacyFiles()). A test holds both listings to the same rule.
	 *
	 * @return list<string>
	 */
	private static function childEntries(string $dir): array
	{
		if (!is_dir($dir))
		{
			return [];
		}

		$entries = scandir($dir, SCANDIR_SORT_NONE);

		if ($entries === false)
		{
			return [];
		}

		// Byte order, independent of the locale (scandir sorts with strcoll)
		$entries = array_values(array_diff($entries, ['.', '..']));
		usort($entries, 'strcmp');

		return $entries;
	}

	/**
	 * Recursive copy where each file replaces its target through a temporary
	 * file and a native rename (atomic on the same file system); symlinks in
	 * the package are copied as the files they point to, never as links.
	 *
	 * @throws IOException
	 */
	private static function copyTreeAtomically(string $sourceDir, string $targetDir, Filesystem $filesystem): void
	{
		$sourceDir = rtrim($sourceDir, '/');
		$targetDir = rtrim($targetDir, '/');
		$filesystem->mkdir($targetDir);

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($sourceDir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ($iterator as $entry)
		{
			if (!$entry instanceof \SplFileInfo)
			{
				continue;
			}

			$relative = substr($entry->getPathname(), \strlen($sourceDir) + 1);
			$target = $targetDir . '/' . $relative;

			if ($entry->isDir())
			{
				$filesystem->mkdir($target);
				continue;
			}

			$temporary = $target . '.tmp-' . bin2hex(random_bytes(4));

			try
			{
				$filesystem->copy($entry->getPathname(), $temporary, true);

				if (!@rename($temporary, $target))
				{
					throw new IOException(sprintf('Could not rename "%s" to "%s".', $temporary, $target), 0, null, $target);
				}
			}
			finally
			{
				$filesystem->remove($temporary);
			}
		}
	}

	private static function isModuleFolder(string $dir): bool
	{
		return !is_link($dir) && is_dir($dir) && is_file($dir . '/config/config.php');
	}
}
