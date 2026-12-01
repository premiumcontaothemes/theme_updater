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

use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

/**
 * Task log file var/pct_themeupdater_log.json (specification 4.9). Reads the
 * legacy format tolerantly (12-hour keys, "final" never set) and writes the
 * corrected one.
 */
final class Tasks
{
	public const DATE_FORMAT = 'Y-m-d H:i:s';

	public const FORM_ID = 'theme_updater_tasks';

	public const ACTION_COMMIT = 'commit';

	public const ACTION_DONE = 'done';

	/**
	 * Absolute path of the log file from the logFile setting: relative to
	 * the project directory (or absolute inside it), never outside.
	 *
	 * @throws \InvalidArgumentException when the setting is unusable
	 */
	public static function resolveLogFile(string $projectDir, string $configured): string
	{
		$configured = trim($configured);
		$project = Path::canonicalize($projectDir);
		$realProject = is_dir($project) ? realpath($project) : false;

		if ($configured === '' || $project === '' || $project === '/' || $realProject === false)
		{
			throw new \InvalidArgumentException('The logFile setting must not be empty and the project directory must exist.');
		}

		$relative = Path::isAbsolute($configured)
			? Installer::relativeToProject(Path::canonicalize($configured), $project, $realProject)
			: Path::canonicalize($configured);

		if ($relative === null || $relative === '' || $relative === '.' || $relative === '..' || str_starts_with($relative, '../'))
		{
			throw new \InvalidArgumentException(sprintf('The logFile "%s" must lie inside the project directory.', $configured));
		}

		// Same trust level as tmpFolder: no symlink on the way, the target a plain file
		Installer::assertPathStaysInsideProject($project, $realProject, $relative, true, 'logFile "' . $configured . '"');

		return $project . '/' . $relative;
	}

	/**
	 * Ids of every task in the filtered categories of Manifest::themeTasks().
	 *
	 * @param array<string, array{description: string, tasks: list<array<string, mixed>>}> $categories
	 *
	 * @return list<string>
	 */
	public static function taskIds(array $categories): array
	{
		$ids = [];

		foreach ($categories as $category)
		{
			foreach ($category['tasks'] as $task)
			{
				$id = trim((string) ($task['id'] ?? ''));

				if ($id !== '' && !\in_array($id, $ids, true))
				{
					$ids[] = $id;
				}
			}
		}

		return $ids;
	}

	/**
	 * Posted task ids limited to the ones on the page, in page order.
	 *
	 * @param list<string> $allowed
	 *
	 * @return list<string>
	 */
	public static function sanitizeTaskIds(mixed $posted, array $allowed): array
	{
		if (!\is_array($posted))
		{
			return [];
		}

		$posted = array_map(static fn (mixed $id): string => \is_scalar($id) ? trim((string) $id) : '', $posted);

		return array_values(array_filter($allowed, static fn (string $id): bool => \in_array($id, $posted, true)));
	}

	/**
	 * Entries in file order (4.9). Only a JSON object is a log; its entries
	 * are kept as decoded, invalid ones included, so the last entry of the
	 * file stays the last one and rewriting such a log drops no entry. A file
	 * that is no JSON object reads as empty and the next save replaces it.
	 *
	 * @return array<string, mixed> log entries keyed by date, invalid input yields []
	 */
	public static function decodeLog(string $json): array
	{
		if (!json_decode($json) instanceof \stdClass)
		{
			return [];
		}

		$data = json_decode($json, true);

		if (!\is_array($data))
		{
			return [];
		}

		$log = [];

		foreach ($data as $key => $entry)
		{
			$log[(string) $key] = $entry;
		}

		return $log;
	}

	/**
	 * The last entry in file order (4.9): no key sorting, no timestamp
	 * comparison and no fallback to an older entry when the last one is not
	 * an object.
	 *
	 * @param array<string, mixed> $log
	 *
	 * @return array<mixed>|null
	 */
	public static function latestEntry(array $log): ?array
	{
		if ($log === [])
		{
			return null;
		}

		$entry = end($log);

		return \is_array($entry) ? $entry : null;
	}

	/**
	 * Completed tasks according to the latest entry only.
	 *
	 * @param array<string, mixed> $log
	 *
	 * @return array<string, array{user: int|null, tstamp: int|null}> keyed by task id
	 */
	public static function completedTasks(array $log): array
	{
		$entry = self::latestEntry($log);

		if ($entry === null || !\is_array($entry['tasks'] ?? null))
		{
			return [];
		}

		$completed = [];

		foreach ($entry['tasks'] as $key => $task)
		{
			if (!\is_array($task))
			{
				continue;
			}

			if (isset($task['status']) && $task['status'] !== 'done')
			{
				continue;
			}

			$id = (string) ($task['id'] ?? $key);

			$completed[$id] = [
				'user' => is_numeric($task['user'] ?? null) ? (int) $task['user'] : null,
				'tstamp' => is_numeric($task['tstamp'] ?? null) ? (int) $task['tstamp'] : null,
			];
		}

		return $completed;
	}

	/**
	 * @param array<string, mixed> $entry
	 */
	public static function isFinal(array $entry): bool
	{
		$final = $entry['final'] ?? null;

		return $final === true || $final === 'true' || $final === 1 || $final === '1';
	}

	/**
	 * @param list<string> $taskIds
	 *
	 * @return array<string, mixed>
	 */
	public static function createEntry(array $taskIds, int $userId, int $time, bool $final): array
	{
		$date = date(self::DATE_FORMAT, $time);
		$tasks = [];

		foreach ($taskIds as $id)
		{
			$id = trim($id);

			if ($id === '')
			{
				continue;
			}

			$tasks[$id] = [
				'id' => $id,
				'tstamp' => $time,
				'user' => $userId,
				'status' => 'done',
			];
		}

		$entry = [
			'tstamp' => $time,
			'date' => $date,
			'user' => $userId,
			'tasks' => $tasks,
		];

		if ($final)
		{
			$entry['final'] = 'true';
		}

		return $entry;
	}

	/**
	 * Every save gets its own entry (4.9): a second save within the same
	 * second moves to the next free second, so nothing is overwritten.
	 *
	 * @param array<string, mixed> $log
	 */
	public static function nextEntryTime(array $log, int $time): int
	{
		// An entry kept as null occupies its second as well
		while (\array_key_exists(date(self::DATE_FORMAT, $time), $log))
		{
			$time++;
		}

		return $time;
	}

	/**
	 * The key is the entry's date; callers pick it through nextEntryTime().
	 *
	 * @param array<string, mixed> $log
	 * @param array<string, mixed> $entry
	 *
	 * @return array<string, mixed>
	 */
	public static function appendEntry(array $log, array $entry): array
	{
		$log[(string) $entry['date']] = $entry;

		return $log;
	}

	/**
	 * @param array<string, mixed> $log
	 *
	 * @throws \JsonException for every encoding error except INF/NAN (invalid UTF-8, depth, recursion)
	 */
	public static function encodeLog(array $log): string
	{
		// An empty log must stay a JSON object, not "[]". A number that decodes to INF (such as
		// 1e400 in the file) is written as 0: dropping the log or refusing every later save,
		// including the completion, would both be worse. Every other error could lose entries
		// and throws; partial output is not used, it would let INF hide such an error.
		return json_encode($log === [] ? new \stdClass() : self::finiteNumbers($log), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
	}

	/**
	 * INF and NAN anywhere in the log become 0; keys, order and all other values stay.
	 *
	 * @param array<mixed> $value
	 *
	 * @return array<mixed>
	 */
	private static function finiteNumbers(array $value): array
	{
		array_walk_recursive($value, static function (mixed &$item): void {
			if (\is_float($item) && !is_finite($item))
			{
				$item = 0;
			}
		});

		return $value;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function readLogFile(string $path): array
	{
		if (!is_file($path))
		{
			return [];
		}

		$content = file_get_contents($path);

		return $content === false ? [] : self::decodeLog($content);
	}

	/**
	 * Read, change and write the log under an exclusive lock, so two
	 * back end sessions saving at the same moment cannot lose an entry
	 * (4.9: every save is a new entry). The lock file stays next to the log
	 * because the log itself is replaced atomically on every write.
	 *
	 * @param callable(array<string, mixed>): array<string, mixed> $mutate
	 *
	 * @throws IOException when the lock or the file cannot be written
	 */
	public static function updateLogFile(string $path, callable $mutate): void
	{
		(new Filesystem())->mkdir(\dirname($path));
		$handle = @fopen($path . '.lock', 'c');

		if ($handle === false || !flock($handle, LOCK_EX))
		{
			throw new IOException(sprintf('Could not lock "%s".', $path), 0, null, $path);
		}

		try
		{
			self::writeLogFile($path, $mutate(self::readLogFile($path)));
		}
		finally
		{
			flock($handle, LOCK_UN);
			fclose($handle);
		}
	}

	/**
	 * Atomic write (temp file plus rename), so a crash never leaves a
	 * truncated log behind.
	 *
	 * @param array<string, mixed> $log
	 *
	 * @throws IOException when the file cannot be written
	 */
	public static function writeLogFile(string $path, array $log): void
	{
		try
		{
			$json = self::encodeLog($log);
		}
		catch (\JsonException $exception)
		{
			// Never write a replacement: the existing file stays as it is
			throw new IOException(sprintf('The log "%s" cannot be encoded: %s', $path, $exception->getMessage()), 0, $exception, $path);
		}

		(new Filesystem())->dumpFile($path, $json);
	}

	/**
	 * A category holding a single task of the same name would print that name
	 * twice (4.8). The manifest appends its own label markup to the category
	 * title, so the comparison drops everything from the first tag on.
	 *
	 * Contract for the manifest: character references have to be terminated with
	 * a semicolon. A browser also decodes "&#65" or "&copy" without one, PHP does
	 * not, so such a title compares as different and the heading simply shows
	 * twice; browser parity is out of proportion to a cosmetic fallback.
	 *
	 * @param array<string, mixed> $category
	 */
	public static function isSelfTitledCategory(array $category): bool
	{
		$tasks = $category['tasks'] ?? null;

		if (!\is_array($tasks) || \count($tasks) !== 1)
		{
			return false;
		}

		// The category title is HTML, the task title is plain text: "A &amp; B" and
		// "A & B" are the same to the reader. Decode for the comparison only, and
		// after plainTitle(), so that an encoded "&lt;" never looks like markup.
		// The empty check follows the decoding, otherwise a title of "&#32;" would
		// pass it and then match an empty task title.
		$decode = static function (string $value): string
		{
			$value = html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');

			// A decoded U+00A0 is invisible but survives trim(): normalise every
			// kind of blank, otherwise "Topbar&nbsp;" and "Topbar" would count as
			// different titles and the heading would show twice.
			return trim((string) preg_replace('/[\s\x{00A0}\x{200B}\x{FEFF}]+/u', ' ', $value));
		};

		$plain = $decode(self::plainTitle((string) ($category['title'] ?? '')));

		if ($plain === '')
		{
			return false;
		}

		return $plain === $decode((string) ($tasks[0]['title'] ?? ''));
	}

	/**
	 * The category title without its trailing label markup. Cutting at the
	 * first "<" would also cut plain text such as "width < 768px", so markup
	 * starts only where "<" is followed by a letter, a slash or an exclamation
	 * mark.
	 */
	public static function plainTitle(string $title): string
	{
		return trim((string) preg_replace('~<[a-zA-Z/!].*$~s', '', $title));
	}

	/**
	 * The category title for the checkbox label of a self-titled category: the
	 * manifest's own label markup stays (3.1), interactive and structural
	 * ELEMENTS do not. A nested link or form control inside a <label> is
	 * invalid markup and a click on it would toggle the checkbox as well.
	 *
	 * Not a sanitiser: strip_tags() keeps every attribute of the allowed
	 * elements. The title comes from the own update server and is trusted
	 * HTML (5.1); this guards the <label> context, not a trust boundary.
	 */
	public static function labelTitle(string $title): string
	{
		return strip_tags($title, '<span><strong><em><b><i><br>');
	}
}
