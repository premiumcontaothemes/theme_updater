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
 * Pure checks that run before the update flow (specification 4.4).
 */
final class Preflight
{
	public const RECOMMENDED_START_VERSION = '4';

	/**
	 * Reduce a host name to the form the license server expects: no entities,
	 * no scheme, no "www.", no trailing dot, no port.
	 */
	public static function normalizeHost(string $host): string
	{
		$host = trim(html_entity_decode($host, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		if ($host === '')
		{
			return '';
		}

		// parse_url() only recognises the host part when a scheme is present
		$candidate = preg_match('~^[a-z][a-z0-9+.-]*://~i', $host) ? $host : 'http://' . $host;
		$parsed = parse_url($candidate, PHP_URL_HOST);

		if (is_string($parsed) && $parsed !== '')
		{
			$host = $parsed;
		}
		else
		{
			$host = (string) preg_replace('~^https?://~i', '', $host);
		}

		$host = (string) preg_replace('~^www\.~i', '', $host);

		return rtrim($host, '.');
	}

	/**
	 * A host with three or more labels counts as a subdomain unless it is the
	 * "update" subdomain. Known limitations: "example.co.uk" and IPv4
	 * addresses match as well.
	 */
	public static function isSubdomain(string $normalizedHost): bool
	{
		$labels = explode('.', $normalizedHost);

		return \count($labels) >= 3 && strtolower($labels[0]) !== 'update';
	}

	/**
	 * Parse a php.ini memory_limit value. Returns null when the limit is
	 * unlimited (-1) or cannot be parsed, so callers skip the check instead
	 * of blocking the customer on a value PHP itself would accept.
	 */
	public static function memoryLimitToBytes(string $value): ?int
	{
		if (!preg_match('/^\s*(-?\d+)\s*([kmg]?)\s*$/i', $value, $matches))
		{
			return null;
		}

		$number = (int) $matches[1];

		if ($number < 0)
		{
			return null;
		}

		$shift = ['' => 0, 'k' => 10, 'm' => 20, 'g' => 30][strtolower($matches[2])];

		// Absurdly large values must not overflow into a negative "too small"
		if ($number > (PHP_INT_MAX >> $shift))
		{
			return PHP_INT_MAX;
		}

		return $number << $shift;
	}

	public static function isMemoryLimitSufficient(string $memoryLimit, int $minMegabytes): bool
	{
		$bytes = self::memoryLimitToBytes($memoryLimit);

		if ($bytes === null)
		{
			return true;
		}

		return $bytes >= $minMegabytes * 1024 * 1024;
	}

	/**
	 * The installed theme version is the very first line of
	 * templates/changelog.txt without the leading "###" markers; a leading
	 * empty line yields no version, as specified.
	 */
	public static function themeVersionFromChangelog(string $content): ?string
	{
		$firstLine = explode("\n", $content, 2)[0];
		$version = trim(ltrim(trim($firstLine), '#'));

		return $version === '' ? null : $version;
	}

	/**
	 * "5.3.50" -> "5.3", "5" -> "5.0"
	 */
	public static function majorMinor(string $version): string
	{
		if (!preg_match('/^\s*v?(\d+)(?:\.(\d+))?/i', $version, $matches))
		{
			return '0.0';
		}

		return $matches[1] . '.' . ($matches[2] ?? '0');
	}

	/**
	 * Rule E5 for the manifest field "contao": a list of released major.minor
	 * values. The installed version is allowed when its major matches an entry
	 * and its major.minor is at least the smallest entry of that major. A
	 * missing or empty list restricts nothing (4.4/8).
	 *
	 * @param list<mixed> $allowed
	 */
	public static function isContaoAllowedByManifest(string $contaoVersion, array $allowed): bool
	{
		if ($allowed === [])
		{
			return true;
		}

		$installed = self::majorMinor($contaoVersion);
		$installedMajor = explode('.', $installed)[0];
		$lowest = null;

		foreach ($allowed as $entry)
		{
			if (!\is_string($entry) && !\is_int($entry) && !\is_float($entry))
			{
				continue;
			}

			$entry = self::majorMinor((string) $entry);

			if (explode('.', $entry)[0] !== $installedMajor)
			{
				continue;
			}

			if ($lowest === null || version_compare($entry, $lowest, '<'))
			{
				$lowest = $entry;
			}
		}

		return $lowest !== null && version_compare($installed, $lowest, '>=');
	}

	public static function isUpToDate(string $localVersion, string $availableVersion): bool
	{
		return version_compare($localVersion, $availableVersion, '>=');
	}

	public static function needsSelfUpdate(string $ownVersion, string $minClientVersion): bool
	{
		if (trim($minClientVersion) === '')
		{
			return false;
		}

		return version_compare($ownVersion, $minClientVersion, '<');
	}

	public static function isBelowRecommendedStart(string $localVersion): bool
	{
		return version_compare($localVersion, self::RECOMMENDED_START_VERSION, '<');
	}
}
