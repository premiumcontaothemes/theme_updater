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

/**
 * Read model of the update manifest (specification 3.1) including the task
 * filter for the manual adjustments page (4.8).
 */
final class Manifest
{
	/**
	 * @param array<string, mixed> $data
	 */
	private function __construct(private readonly array $data)
	{
	}

	public static function fromJson(string $json): ?self
	{
		$data = json_decode($json, true);

		// A manifest is a JSON object with content; lists and "{}" are not
		if (!\is_array($data) || $data === [] || array_is_list($data))
		{
			return null;
		}

		return new self($data);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public static function fromArray(array $data): self
	{
		return new self($data);
	}

	/**
	 * "eclipseX.zip" -> "eclipsex"
	 */
	public static function themeKeyFromFileName(string $fileName): string
	{
		return strtolower(basename($fileName, '.zip'));
	}

	/**
	 * Links from the manifest and the APIs are only rendered when they are
	 * plain http(s) URLs.
	 */
	public static function safeUrl(mixed $url): string
	{
		if (!\is_string($url))
		{
			return '';
		}

		$url = trim($url);

		return preg_match('~^https?://~i', $url) ? $url : '';
	}

	/**
	 * "2026-08-25" -> "25.08.2026"; anything else is returned unchanged.
	 */
	public static function formatReleaseDate(string $date): string
	{
		$parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

		if ($parsed === false || $parsed->format('Y-m-d') !== $date)
		{
			return $date;
		}

		return $parsed->format('d.m.Y');
	}

	public function name(): string
	{
		return $this->string($this->data['name'] ?? null);
	}

	public function minClientVersion(): string
	{
		return $this->string($this->data['min_client_version'] ?? null);
	}

	public function selfUpdateUrl(): string
	{
		return $this->string($this->data['git'] ?? null);
	}

	public function hasTheme(string $themeKey): bool
	{
		return $this->theme($themeKey) !== null;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function theme(string $themeKey): ?array
	{
		$themes = $this->data['themes'] ?? null;

		if (!\is_array($themes))
		{
			return null;
		}

		$theme = $themes[$themeKey] ?? $themes[strtolower($themeKey)] ?? null;

		return \is_array($theme) ? $theme : null;
	}

	public function themeName(string $themeKey): string
	{
		return $this->string($this->theme($themeKey)['name'] ?? null);
	}

	public function themeVersion(string $themeKey): string
	{
		return $this->string($this->theme($themeKey)['version'] ?? null);
	}

	public function themeReleaseDate(string $themeKey): string
	{
		return $this->string($this->theme($themeKey)['release'] ?? null);
	}

	public function themeChangelogUrl(string $themeKey): string
	{
		return self::safeUrl($this->theme($themeKey)['changelog'] ?? null);
	}

	public function themeDocUrl(string $themeKey): string
	{
		return self::safeUrl($this->theme($themeKey)['doc'] ?? null);
	}

	/**
	 * Released Contao versions of a theme; empty when the manifest lists none.
	 *
	 * @return list<string>
	 */
	public function themeContaoVersions(string $themeKey): array
	{
		$versions = $this->theme($themeKey)['contao'] ?? null;

		if (!\is_array($versions))
		{
			return [];
		}

		$result = [];

		foreach ($versions as $version)
		{
			if (\is_string($version) || \is_int($version) || \is_float($version))
			{
				$result[] = (string) $version;
			}
		}

		return $result;
	}

	/**
	 * Task categories of a theme with tasks already covered by the start
	 * version removed (task.version <= start version); empty categories are
	 * dropped. Category keys and task fields are returned as delivered.
	 *
	 * @return array<string, array{description: string, tasks: list<array<string, mixed>>}>
	 */
	public function themeTasks(string $themeKey, string $startVersion): array
	{
		$categories = $this->theme($themeKey)['tasks'] ?? null;

		if (!\is_array($categories))
		{
			return [];
		}

		$result = [];

		foreach ($categories as $categoryKey => $category)
		{
			if (!\is_array($category) || !\is_array($category['tasks'] ?? null))
			{
				continue;
			}

			$tasks = [];

			foreach ($category['tasks'] as $task)
			{
				if (!\is_array($task) || !isset($task['id']))
				{
					continue;
				}

				$taskVersion = $this->string($task['version'] ?? null);

				if ($taskVersion !== '' && $startVersion !== '' && version_compare($taskVersion, $startVersion, '<='))
				{
					continue;
				}

				$tasks[] = $task;
			}

			if ($tasks === [])
			{
				continue;
			}

			$result[(string) $categoryKey] = [
				'description' => $this->string($category['description'] ?? null),
				'tasks' => $tasks,
			];
		}

		return $result;
	}

	private function string(mixed $value): string
	{
		if (\is_string($value))
		{
			return trim($value);
		}

		if (\is_int($value) || \is_float($value))
		{
			return (string) $value;
		}

		return '';
	}
}
