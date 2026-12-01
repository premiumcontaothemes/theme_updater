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

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Comparator;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Exception\DirectoryNotFoundException;
use Symfony\Component\Finder\Finder;

/**
 * Installation steps on file and schema level (specification 4.6, 5.3):
 * temp folder, unpacking, distributing the package, cache and the additive
 * schema update. Pure functions of their arguments; the Contao services are
 * wired in the Controller.
 */
final class Installer
{
	/**
	 * The module's own folder inside the package is never copied (4.6/4)
	 */
	public const OWN_MODULE = 'system/modules/pct_theme_updater';

	/**
	 * Customer files preserved across the update (4.6/1), relative to the upload path
	 */
	public const PRESERVED_FILES = ['cto_layout/css/customize.css', 'cto_layout/scripts/customize.js'];

	public const PRESERVED_FOLDER = 'cto_layout/img/favicon';

	/**
	 * Basenames ignored while copying (compared in lower case)
	 */
	public const IGNORED_NAMES = ['.ds_store', 'customize.css', 'customize.js'];

	public const INSTALLER_SKIP_FILE = 'system/modules/pct_theme_installer/.skip';

	/**
	 * Absolute, canonical path of the download/unpack folder. The value comes
	 * from localconfig.php, so it is only accepted strictly inside the
	 * project directory and never as a symlink: everything below it gets
	 * deleted on reset and after the update.
	 *
	 * @throws \InvalidArgumentException when the configured folder is unusable
	 */
	public static function resolveTmpFolder(string $projectDir, string $configured): string
	{
		$configured = trim($configured);
		$project = Path::canonicalize($projectDir);
		$realProject = is_dir($project) ? realpath($project) : false;

		if ($configured === '' || $project === '' || $project === '/' || $realProject === false)
		{
			throw new \InvalidArgumentException('The tmpFolder setting must not be empty and the project directory must exist.');
		}

		// Absolute values may name the project by its configured path or by its
		// real path (a symlinked project root is common on managed hosting)
		if (!Path::isAbsolute($configured))
		{
			$relative = Path::canonicalize($configured);
		}
		else
		{
			$relative = self::relativeToProject(Path::canonicalize($configured), $project, $realProject);

			if ($relative === null)
			{
				throw new \InvalidArgumentException(sprintf('The tmpFolder "%s" must lie inside the project directory.', $configured));
			}
		}

		if ($relative === '' || $relative === '.' || $relative === '..' || str_starts_with($relative, '../'))
		{
			throw new \InvalidArgumentException(sprintf('The tmpFolder "%s" must lie inside the project directory.', $configured));
		}

		self::assertPathStaysInsideProject($project, $realProject, $relative, false, 'tmpFolder "' . $configured . '"');

		return $project . '/' . $relative;
	}

	/**
	 * Every existing segment of $relative below the project root must be a
	 * real directory (the last one a regular file when $lastMayBeFile): a
	 * symlink anywhere on the way would let a deletion or write escape the
	 * project. Settings from localconfig.php get no more trust than that.
	 *
	 * @throws \InvalidArgumentException
	 */
	public static function assertPathStaysInsideProject(string $project, string $realProject, string $relative, bool $lastMayBeFile, string $label): void
	{
		$segments = explode('/', $relative);
		$last = \count($segments) - 1;
		$current = $project;

		foreach ($segments as $index => $segment)
		{
			$current .= '/' . $segment;

			if (is_link($current))
			{
				throw new \InvalidArgumentException(sprintf('The %s must not contain a symlink.', $label));
			}

			if (!file_exists($current))
			{
				break;
			}

			if ($index === $last && $lastMayBeFile)
			{
				if (!is_file($current))
				{
					throw new \InvalidArgumentException(sprintf('The %s is not a file.', $label));
				}

				break;
			}

			if (!is_dir($current))
			{
				throw new \InvalidArgumentException(sprintf('The %s is not a directory.', $label));
			}

			$real = realpath($current);

			if ($real === false || $real === $realProject || !Path::isBasePath($realProject, $real))
			{
				throw new \InvalidArgumentException(sprintf('The %s resolves outside the project directory.', $label));
			}
		}
	}

	/**
	 * Express an absolute path relative to the project root, whether it names
	 * the root by its configured path, by its real path or through an OS alias
	 * such as /var -> /private/var on macOS. The remainder stays lexical, so
	 * symlinks below the root are still visible to the segment check.
	 */
	public static function relativeToProject(string $absolute, string $project, string $realProject): ?string
	{
		if (Path::isBasePath($project, $absolute))
		{
			return Path::makeRelative($absolute, $project);
		}

		$ancestors = [];

		for ($ancestor = $absolute; $ancestor !== \dirname($ancestor); $ancestor = \dirname($ancestor))
		{
			$ancestors[] = $ancestor;
		}

		// Shortest first: an internal symlink pointing back at the root must stay
		// part of the remainder so the segment check rejects it
		foreach (array_reverse($ancestors) as $ancestor)
		{
			if (is_dir($ancestor) && realpath($ancestor) === $realProject)
			{
				return Path::makeRelative($absolute, $ancestor);
			}
		}

		return null;
	}

	/**
	 * Empty the download/unpack folder but keep the folder itself.
	 *
	 * @throws \InvalidArgumentException                              see resolveTmpFolder()
	 * @throws \Symfony\Component\Filesystem\Exception\IOException when an entry cannot be removed
	 */
	public static function clearTmpFolder(string $projectDir, string $configured): void
	{
		self::emptyDirectory(self::resolveTmpFolder($projectDir, $configured));
	}

	/**
	 * Remove everything inside $dir but keep the directory; a missing
	 * directory is fine, a symlink is not followed.
	 *
	 * @throws \Symfony\Component\Filesystem\Exception\IOException when an entry cannot be removed
	 */
	public static function emptyDirectory(string $dir): void
	{
		if (is_link($dir) || !is_dir($dir))
		{
			return;
		}

		$filesystem = new Filesystem();

		foreach ((new Finder())->in($dir)->depth(0)->ignoreDotFiles(false)->ignoreVCS(false) as $entry)
		{
			$filesystem->remove($entry->getPathname());
		}
	}

	/**
	 * Unpack folder of a package: tmpFolder/<name>_zip
	 */
	public static function unzipTarget(string $zipFile): string
	{
		return \dirname($zipFile) . '/' . Path::getFilenameWithoutExtension($zipFile, '.zip') . '_zip';
	}

	/**
	 * Archive entries that could escape the target folder: ".." segments,
	 * absolute paths, drive letters, backslashes or control characters.
	 *
	 * @param list<string> $names
	 *
	 * @return list<string> the offending entries
	 */
	public static function unsafeArchiveEntries(array $names): array
	{
		$unsafe = [];

		foreach ($names as $name)
		{
			if (
				$name === ''
				|| str_starts_with($name, '/')
				|| str_contains($name, '\\')
				|| preg_match('/^[a-z]:/i', $name)
				|| preg_match('/[\x00-\x1f]/', $name)
				|| \in_array('..', explode('/', $name), true)
			) {
				$unsafe[] = $name;
			}
		}

		return $unsafe;
	}

	/**
	 * Extract a ZIP archive into $targetDir after checking every entry.
	 *
	 * @throws \RuntimeException when the archive cannot be opened, contains unsafe entries or fails to extract
	 */
	public static function unzip(string $zipFile, string $targetDir): void
	{
		if (!is_file($zipFile))
		{
			throw new \RuntimeException(sprintf('The package "%s" does not exist.', basename($zipFile)));
		}

		$archive = new \ZipArchive();
		$result = $archive->open($zipFile, \ZipArchive::RDONLY);

		if ($result !== true)
		{
			throw new \RuntimeException(sprintf('The package "%s" cannot be opened (%s).', basename($zipFile), self::zipErrorText($result)));
		}

		try
		{
			$names = [];

			for ($index = 0; $index < $archive->numFiles; $index++)
			{
				$name = $archive->getNameIndex($index);

				if ($name === false)
				{
					throw new \RuntimeException(sprintf('The package "%s" has an unreadable entry.', basename($zipFile)));
				}

				$names[] = $name;
			}

			$unsafe = self::unsafeArchiveEntries($names);

			if ($unsafe !== [])
			{
				throw new \RuntimeException(sprintf('The package "%s" contains an unsafe path: "%s".', basename($zipFile), $unsafe[0]));
			}

			$filesystem = new Filesystem();
			$filesystem->remove($targetDir);
			$filesystem->mkdir($targetDir);

			if (!$archive->extractTo($targetDir))
			{
				throw new \RuntimeException(sprintf('The package "%s" could not be extracted (%s).', basename($zipFile), $archive->getStatusString()));
			}
		}
		finally
		{
			$archive->close();
		}
	}

	private static function zipErrorText(int $code): string
	{
		$texts = [
			\ZipArchive::ER_NOZIP => 'not a ZIP archive',
			\ZipArchive::ER_INCONS => 'archive inconsistent',
			\ZipArchive::ER_CRC => 'CRC error',
			\ZipArchive::ER_OPEN => 'cannot open file',
			\ZipArchive::ER_READ => 'read error',
			\ZipArchive::ER_NOENT => 'file not found',
			\ZipArchive::ER_MEMORY => 'out of memory',
		];

		return $texts[$code] ?? 'error ' . $code;
	}

	/**
	 * Whether a path relative to the package's upload folder is skipped while
	 * copying: ignored basenames, the module's own folder and modules whose
	 * target is a symlink (4.6/2, 4.6/4).
	 *
	 * @param list<string> $skippedModules module names not to be copied
	 */
	public static function isSkippedPath(string $relativePath, array $skippedModules): bool
	{
		$relativePath = trim(str_replace('\\', '/', $relativePath), '/');

		if (\in_array(strtolower(basename($relativePath)), self::IGNORED_NAMES, true))
		{
			return true;
		}

		if ($relativePath === self::OWN_MODULE || str_starts_with($relativePath, self::OWN_MODULE . '/'))
		{
			return true;
		}

		foreach ($skippedModules as $module)
		{
			$prefix = 'system/modules/' . $module;

			if ($relativePath === $prefix || str_starts_with($relativePath, $prefix . '/'))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Distribute the unpacked package (4.6/1 to 4.6/5). $log receives one
	 * line per notable event. Returns the symlinked module folders left
	 * alone, whether the package carried a copy of this module and the direct
	 * entries below the package's files/ that may be handed to the DBAFS
	 * (without the ignored names of 4.6/4, without skipped modules and
	 * without entries starting with a dot). The customer's files are restored
	 * even when copying fails half way.
	 *
	 * @param callable(string): void          $log
	 * @param callable(list<string>): void|null $modulesPlanned receives the skipped module names before anything is
	 *                                                          deleted, so the caller can persist them even if copying fails
	 *
	 * @return array{skipped_modules: list<string>, own_module_skipped: bool, synced_paths: list<string>}
	 *
	 * @throws \RuntimeException when the package has no upload folder
	 * @throws IOException       when a file operation fails
	 */
	public static function distributeFiles(string $unzippedDir, string $projectDir, string $uploadPath, string $tmpFolder, bool $installerActive, callable $log, ?callable $modulesPlanned = null): array
	{
		$filesystem = new Filesystem();
		$source = rtrim($unzippedDir, '/') . '/upload';
		$projectDir = rtrim($projectDir, '/');
		$uploadPath = trim($uploadPath, '/');
		$uploadDir = $projectDir . '/' . $uploadPath;

		if (!is_dir($source))
		{
			throw new \RuntimeException('The package has no "upload" folder.');
		}

		// 1. Preserve the customer's own files (a backup from a failed earlier
		// attempt of this update is the original state and must survive)
		self::backupCustomerFiles($uploadDir, $tmpFolder, $filesystem, $log);

		try
		{
			// 2. Replace packaged modules completely, except symlinked (Composer managed) ones
			$skippedModules = [];
			$replacedModules = [];

			foreach (self::childDirectories($source . '/system/modules') as $module)
			{
				if ($module === basename(self::OWN_MODULE))
				{
					continue;
				}

				$target = $projectDir . '/system/modules/' . $module;

				if (is_link($target))
				{
					$skippedModules[] = $module;
					$log(sprintf('Module "%s" is a symlink and was left to the Contao Manager.', $module));
				}
				elseif (file_exists($target))
				{
					$replacedModules[] = $module;
				}

				// A module folder that does not exist yet is simply created by step 4
			}

			// Persist the plan first: a failure below must not lose the skipped modules of this attempt
			if ($modulesPlanned !== null)
			{
				$modulesPlanned($skippedModules);
			}

			// Emptied rather than deleted: the folder keeps its permissions like
			// every overwritten path, its content is replaced completely
			foreach ($replacedModules as $module)
			{
				$moduleDir = $projectDir . '/system/modules/' . $module;

				if (is_dir($moduleDir))
				{
					self::invalidateOpcacheDirectory($moduleDir);
					self::emptyDirectory($moduleDir);
				}
				else
				{
					$filesystem->remove($moduleDir);
				}
			}

			// 3. Tell the theme installer to stay quiet after the update; never
			// through a symlink into a Composer managed folder
			if ($installerActive)
			{
				$installerDir = $projectDir . '/' . \dirname(self::INSTALLER_SKIP_FILE);

				if (is_link($installerDir))
				{
					$log('The theme installer is a symlink; the .skip marker was not written.');
				}
				else
				{
					$filesystem->dumpFile($projectDir . '/' . self::INSTALLER_SKIP_FILE, '');
				}
			}

			// 4. Copy every top-level entry; "files" goes to the upload path
			$ownModuleSkipped = is_dir($source . '/' . self::OWN_MODULE);
			$syncedPaths = [];

			foreach (self::childEntries($source) as $entry)
			{
				$origin = $source . '/' . $entry;
				$target = $entry === 'files' ? $uploadDir : $projectDir . '/' . $entry;

				if (self::isSkippedPath($entry, $skippedModules))
				{
					continue;
				}

				if (is_dir($origin))
				{
					self::mirrorKeepingModes($filesystem, $origin, $target, self::copyIterator($origin, $source, $skippedModules));
				}
				else
				{
					self::copyKeepingMode($filesystem, $origin, $target);
				}

				if ($entry === 'files')
				{
					foreach (self::childEntries($origin) as $child)
					{
						// Contao rejects a path that starts with a dot relative to the upload
						// folder (Dbafs::getNormalizedSearchPaths()), so such an entry must not
						// be handed over even though it was copied (4.6)
						if (!str_starts_with($child, '.') && !self::isSkippedPath('files/' . $child, $skippedModules))
						{
							$syncedPaths[] = $uploadPath . '/' . $child;
						}
					}
				}
			}

			if ($ownModuleSkipped)
			{
				$log('The updater shipped inside the package was skipped.');
			}
		}
		catch (\Throwable $exception)
		{
			// 5. also on failure: the customer's files must not stay overwritten
			try
			{
				self::restoreCustomerFiles($uploadDir, $tmpFolder, $filesystem);
			}
			catch (\Throwable $restoreFailure)
			{
				$log('Restoring the customer files after the failed copy failed too: ' . $restoreFailure->getMessage());
			}

			throw $exception;
		}

		// 5. Restore the customer's own files
		self::restoreCustomerFiles($uploadDir, $tmpFolder, $filesystem);

		return [
			'skipped_modules' => $skippedModules,
			'own_module_skipped' => $ownModuleSkipped,
			'synced_paths' => $syncedPaths,
		];
	}

	/**
	 * Recursive iterator over $origin that leaves out the skipped paths and
	 * everything below them; paths are judged relative to the package root.
	 *
	 * @param list<string> $skippedModules
	 *
	 * @return \Traversable<\SplFileInfo>
	 */
	private static function copyIterator(string $origin, string $packageRoot, array $skippedModules): \Traversable
	{
		$filter = static fn (\SplFileInfo $file): bool => !self::isSkippedPath(Path::makeRelative($file->getPathname(), $packageRoot), $skippedModules);

		return new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator($origin, \FilesystemIterator::SKIP_DOTS), $filter),
			\RecursiveIteratorIterator::SELF_FIRST
		);
	}

	/**
	 * Filesystem::mirror() with "override", except that files which already
	 * exist keep their permissions (see copyKeepingMode()); existing folders
	 * keep theirs anyway, mkdir() leaves them alone.
	 *
	 * @param \Traversable<\SplFileInfo> $iterator
	 *
	 * @throws IOException
	 */
	private static function mirrorKeepingModes(Filesystem $filesystem, string $originDir, string $targetDir, \Traversable $iterator): void
	{
		$filesystem->mkdir($targetDir);
		$originLength = \strlen($originDir);
		$created = [];

		foreach ($iterator as $file)
		{
			$path = $file->getPathname();

			// Like mirror(): never copy the target into itself or what this loop has just written
			if ($path === $targetDir || $file->getRealPath() === $targetDir || isset($created[(string) $file->getRealPath()]))
			{
				continue;
			}

			$target = $targetDir . substr($path, $originLength);
			$created[$target] = true;

			if (is_link($path))
			{
				$filesystem->symlink($file->getLinkTarget(), $target);
			}
			elseif (is_dir($path))
			{
				$filesystem->mkdir($target);
			}
			elseif (is_file($path))
			{
				self::copyKeepingMode($filesystem, $path, $target);
			}
			else
			{
				throw new IOException(sprintf('Unable to guess the file type of "%s".', $path), 0, null, $path);
			}
		}
	}

	/**
	 * Filesystem::copy() that always overwrites, but an existing target keeps
	 * its permissions. Symfony applies the mode of the unpacked source, and
	 * ZipArchive ignores the permissions stored in the archive, so an update
	 * would otherwise strip execute and group bits from the installation.
	 *
	 * @throws IOException
	 */
	private static function copyKeepingMode(Filesystem $filesystem, string $origin, string $target): void
	{
		$mode = is_file($target) ? fileperms($target) : false;

		try
		{
			$filesystem->copy($origin, $target, true);
		}
		finally
		{
			// Also when copy() fails after its own chmod, or a retry would keep the wrong mode.
			// Best effort like Symfony's chmod: whoever may change the mode got it changed there already
			if ($mode !== false)
			{
				@chmod($target, $mode & 0777);
			}
		}
	}

	/**
	 * Backups are written under a temporary name and renamed once complete,
	 * so a backup interrupted half way is never mistaken for the original
	 * state on the next attempt.
	 *
	 * @param callable(string): void $log
	 */
	private static function backupCustomerFiles(string $uploadDir, string $tmpFolder, Filesystem $filesystem, callable $log): void
	{
		foreach (self::PRESERVED_FILES as $file)
		{
			$backup = $tmpFolder . '/' . basename($file);
			$filesystem->remove($backup . '.partial');

			if (file_exists($backup))
			{
				$log(sprintf('Kept the existing backup of %s from an earlier attempt.', basename($file)));
				continue;
			}

			if (is_file($uploadDir . '/' . $file))
			{
				$filesystem->copy($uploadDir . '/' . $file, $backup . '.partial', true);
				self::renameAtomically($backup . '.partial', $backup);
			}
		}

		$folder = $uploadDir . '/' . self::PRESERVED_FOLDER;
		$backup = $tmpFolder . '/' . basename(self::PRESERVED_FOLDER);
		$filesystem->remove($backup . '.partial');

		if (file_exists($backup))
		{
			$log(sprintf('Kept the existing backup of %s from an earlier attempt.', basename(self::PRESERVED_FOLDER)));
		}
		elseif (is_dir($folder))
		{
			$filesystem->mirror($folder, $backup . '.partial', null, ['override' => true]);
			self::renameAtomically($backup . '.partial', $backup);
		}
	}

	/**
	 * Native rename only: Symfony's Filesystem::rename() falls back to copy
	 * and delete for directories, which could leave a half-copied backup
	 * under the final name.
	 *
	 * @throws IOException
	 */
	private static function renameAtomically(string $from, string $to): void
	{
		if (!@rename($from, $to))
		{
			throw new IOException(sprintf('Could not rename "%s" to "%s".', $from, $to), 0, null, $to);
		}
	}

	private static function restoreCustomerFiles(string $uploadDir, string $tmpFolder, Filesystem $filesystem): void
	{
		foreach (self::PRESERVED_FILES as $file)
		{
			if (is_file($tmpFolder . '/' . basename($file)))
			{
				self::copyKeepingMode($filesystem, $tmpFolder . '/' . basename($file), $uploadDir . '/' . $file);
			}
		}

		$backup = $tmpFolder . '/' . basename(self::PRESERVED_FOLDER);

		if (is_dir($backup))
		{
			$folder = $uploadDir . '/' . self::PRESERVED_FOLDER;
			// Empty the target, then copy (4.6/5); the folder itself keeps its permissions
			if (is_dir($folder) && !is_link($folder))
			{
				self::emptyDirectory($folder);
			}
			else
			{
				$filesystem->remove($folder);
			}

			$filesystem->mirror($backup, $folder, null, ['override' => true]);
		}
	}

	/**
	 * @return list<string> sorted names of the directories directly below $dir
	 */
	public static function childDirectories(string $dir): array
	{
		return array_values(array_filter(self::childEntries($dir), static fn (string $name): bool => is_dir($dir . '/' . $name)));
	}

	/**
	 * @return list<string> sorted names of the entries directly below $dir
	 */
	public static function childEntries(string $dir): array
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
	 * Remove the whole cache directory of the environment (4.5 clear_cache,
	 * 5.3); the kernel rebuilds it on the next request. The directory is
	 * renamed first (atomic), so a request arriving meanwhile either finds
	 * the complete old cache or none at all, never a half-deleted one; the
	 * caller runs it as the very last action of its request (5.3).
	 *
	 * @throws \InvalidArgumentException when the directory is not a cache directory below var/
	 * @throws IOException
	 */
	public static function clearCacheDirectory(string $cacheDir, string $projectDir): void
	{
		$cacheDir = Path::canonicalize($cacheDir);
		$projectDir = Path::canonicalize($projectDir);

		// Only a cache directory below the project may be deleted, whatever the container says
		if ($cacheDir === '' || $cacheDir === '/' || !Path::isBasePath($projectDir . '/var', $cacheDir) || $cacheDir === $projectDir . '/var')
		{
			throw new \InvalidArgumentException(sprintf('Refusing to delete "%s" as cache directory.', $cacheDir));
		}

		if (!is_dir($cacheDir))
		{
			return;
		}

		self::invalidateOpcacheDirectory($cacheDir);
		$stale = $cacheDir . '.stale-' . bin2hex(random_bytes(4));

		// PHP's rename() is atomic on the same file system; Symfony's wrapper would
		// fall back to copy and delete, which is not. Without the rename the
		// deletion could not be made safe for concurrent requests, so it is
		// refused and reported instead.
		if (!@rename($cacheDir, $stale))
		{
			throw new IOException(sprintf('The cache directory "%s" could not be renamed for removal.', $cacheDir), 0, null, $cacheDir);
		}

		(new Filesystem())->remove($stale);
	}

	/**
	 * After the cache was removed or code was replaced: within
	 * opcache.revalidate_freq, or for good with validate_timestamps=0, the
	 * next request would still run the cached files. Contao and Symfony
	 * only invalidate the single files they write themselves.
	 *
	 * @return string|null a problem for the log, null if done or OPcache is not active
	 */
	public static function resetOpcache(): ?string
	{
		// A disabled opcache_reset() leaves the OPcache active and is a problem below
		if (!self::opcacheActive())
		{
			return null;
		}

		// A reset still pending from an earlier step returns false as well, but has the same effect
		if ((\function_exists('opcache_reset') && @opcache_reset()) || (\function_exists('opcache_get_status') && ((@opcache_get_status(false))['restart_pending'] ?? false) === true))
		{
			return null;
		}

		return sprintf('The OPcache could not be reset (opcache_reset() disabled, opcache.restrict_api "%s", or a reset already pending); requests may run the old code until the OPcache revalidates the files or PHP is restarted.', (string) \ini_get('opcache.restrict_api'));
	}

	/**
	 * Before compiled files are removed, as Symfony's PhpFilesAdapter does:
	 * with enable_file_override, is_file() answers from the OPcache, also
	 * while a reset is pending. Not only *.php, as templates (.html5) are
	 * compiled too; a linked $dir is followed: no file changes, only recompiles.
	 */
	public static function invalidateOpcacheDirectory(string $dir): void
	{
		if (!\function_exists('opcache_invalidate') || !self::opcacheActive())
		{
			return;
		}

		try
		{
			foreach ((new Finder())->files()->in($dir)->ignoreUnreadableDirs() as $file)
			{
				@opcache_invalidate($file->getPathname(), true);
			}
		}
		catch (DirectoryNotFoundException|\UnexpectedValueException)
		{
			// Missing, unreadable or vanished meanwhile: nothing to drop
		}
	}

	// The activity check Symfony uses before its own opcache_invalidate() calls
	private static function opcacheActive(): bool
	{
		return filter_var(\ini_get('opcache.enable'), \FILTER_VALIDATE_BOOL) && (!\in_array(\PHP_SAPI, ['cli', 'phpdbg', 'embed'], true) || filter_var(\ini_get('opcache.enable_cli'), \FILTER_VALIDATE_BOOL));
	}

	/**
	 * Additive target schema (4.7a, 5.3): the introspected schema plus every
	 * table and column that only the target schema knows. Nothing existing is
	 * modified, so the diff against $from can only create.
	 *
	 * @return array{schema: Schema, new_tables: list<string>, new_columns: array<string, list<string>>}
	 */
	public static function additiveSchema(Schema $from, Schema $target): array
	{
		$reduced = clone $from;
		$newTables = [];
		$newColumns = [];

		foreach ($target->getTables() as $table)
		{
			$tableName = $table->getName();

			if (!$reduced->hasTable($tableName))
			{
				// Same reflection route as Contao's CommandCompiler, keeps keys and foreign keys of the new table
				(new \ReflectionClass(Schema::class))->getMethod('_addTable')->invoke($reduced, clone $table);
				$newTables[] = $tableName;
				continue;
			}

			$reducedTable = $reduced->getTable($tableName);

			foreach ($table->getColumns() as $column)
			{
				if ($reducedTable->hasColumn($column->getName()))
				{
					continue;
				}

				(new \ReflectionClass(Table::class))->getMethod('_addColumn')->invoke($reducedTable, clone $column);
				$newColumns[$tableName][] = $column->getName();
			}
		}

		return ['schema' => $reduced, 'new_tables' => $newTables, 'new_columns' => $newColumns];
	}

	/**
	 * SQL of the additive schema update. The comparator comes from the schema
	 * manager (with rename detection off under DBAL 4), the platform from the
	 * connection. Statements that are not purely additive are reported
	 * instead of executed: a last line of defence, not the expected case.
	 *
	 * @return array{statements: list<string>, rejected: list<string>, new_tables: list<string>, new_columns: array<string, list<string>>}
	 */
	public static function additiveSchemaSql(Schema $from, Schema $target, Comparator $comparator, AbstractPlatform $platform): array
	{
		$additive = self::additiveSchema($from, $target);
		$diff = $comparator->compareSchemas($from, $additive['schema']);
		$statements = [];
		$rejected = [];

		foreach ($platform->getAlterSchemaSQL($diff) as $sql)
		{
			if (self::isAdditiveStatement($sql, $additive['new_tables']))
			{
				$statements[] = $sql;
			}
			else
			{
				$rejected[] = $sql;
			}
		}

		return ['statements' => $statements, 'rejected' => $rejected, 'new_tables' => $additive['new_tables'], 'new_columns' => $additive['new_columns']];
	}

	/**
	 * CREATE TABLE, ALTER TABLE with nothing but ADD <column> clauses and, for
	 * tables created in the same run, ADD CONSTRAINT. Clauses are split at
	 * top-level commas with string literals removed, so a column named
	 * "engine" or a default value "DROP" cannot trigger a rejection.
	 *
	 * @param list<string> $newTables
	 */
	public static function isAdditiveStatement(string $sql, array $newTables): bool
	{
		// Blank the string literals but keep quoted identifiers intact: a name may hold a quote character
		$bare = (string) preg_replace_callback(
			"/`(?:[^`]|``)+`|'(?:[^'\\\\]|\\\\.)*'|\"(?:[^\"\\\\]|\\\\.)*\"/",
			static fn (array $match): string => str_starts_with($match[0], '`') ? $match[0] : "''",
			trim($sql)
		);

		if (preg_match('/^CREATE TABLE\s/i', $bare))
		{
			return true;
		}

		if (!preg_match('/^ALTER TABLE\s+(?:`((?:[^`]|``)+)`|([^`\s]+))\s+(.*)$/is', $bare, $match))
		{
			return false;
		}

		// DBAL doubles a backtick inside a quoted name; the list holds the plain names
		$tableName = $match[1] !== '' ? str_replace('``', '`', $match[1]) : $match[2];
		$isNewTable = \in_array($tableName, $newTables, true);
		$match[2] = $match[3];

		foreach (self::splitClauses($match[2]) as $clause)
		{
			// A quoted identifier may hold any character (DBAL quotes names such as "custom-label"), a backtick doubled
			if (!preg_match('/^ADD\s+(?:COLUMN\s+)?(?:(`)((?:[^`]|``)+)`|()([A-Za-z0-9_]+))\s/i', $clause, $column))
			{
				return false;
			}

			$column = [$column[0], $column[1] !== '' ? $column[1] : $column[3], $column[1] !== '' ? $column[2] : $column[4]];

			// A backtick-quoted word is a column name, never a key or constraint clause
			if ($column[1] === '' && preg_match('/^(INDEX|KEY|UNIQUE|PRIMARY|CONSTRAINT|FOREIGN|FULLTEXT|SPATIAL)$/i', $column[2]) && !$isNewTable)
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * Split ALTER TABLE clauses at commas outside parentheses and outside
	 * backtick-quoted identifiers (a quoted name may contain a comma).
	 *
	 * @return list<string>
	 */
	private static function splitClauses(string $clauses): array
	{
		$parts = [];
		$current = '';
		$depth = 0;
		$quoted = false;

		foreach (str_split($clauses) as $char)
		{
			// A doubled backtick inside a name toggles twice and stays quoted
			if ($char === '`')
			{
				$quoted = !$quoted;
			}
			elseif ($quoted)
			{
				// Everything inside a quoted identifier is part of the name
			}
			elseif ($char === '(')
			{
				$depth++;
			}
			elseif ($char === ')')
			{
				$depth = max(0, $depth - 1);
			}
			elseif ($char === ',' && $depth === 0)
			{
				$parts[] = trim($current);
				$current = '';
				continue;
			}

			$current .= $char;
		}

		$parts[] = trim($current);

		return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
	}
}
