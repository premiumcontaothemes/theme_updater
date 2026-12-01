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

use Contao\Validator;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * License files, the module's session state and the product mapping for
 * mixed orders (specification 4.3, 4.5).
 *
 * The state lives in the attributes of the Symfony session, never in
 * Contao's back end bag: that bag is read from and written back to
 * tl_user.session on every back end request, which would leave the license
 * answers (e-mail, registered domains) in the database beyond the session
 * and share them across browsers (4.3, 5.3).
 */
final class License
{
	public const SESSION_KEY = 'pct_theme_updater';

	public const FILE_THEME = 'var/pct_license';

	public const FILE_UPDATER = 'var/pct_license_themeupdater';

	/**
	 * Outcomes of an entered order number (4.5)
	 */
	public const ORDER_STORED = 'stored';

	public const ORDER_REJECTED = 'rejected';

	public const ORDER_UNREACHABLE = 'unreachable';

	public function __construct(
		private readonly string $projectDir,
		private readonly SessionInterface $session,
	) {
	}

	/**
	 * Order number of the theme license (maintained by pct_theme_settings or
	 * entered in the updater); var/pct_license is the only source (4.2).
	 */
	public function themeLicenseKey(): ?string
	{
		return $this->readKeyFile(self::FILE_THEME);
	}

	/**
	 * Order number of the updater license; created from the theme license
	 * when missing (an idempotent side effect the specification allows on GET).
	 */
	public function updaterLicenseKey(): ?string
	{
		$key = $this->readKeyFile(self::FILE_UPDATER);

		if ($key !== null)
		{
			return $key;
		}

		$themeKey = $this->themeLicenseKey();

		if ($themeKey === null)
		{
			return null;
		}

		(new Filesystem())->dumpFile($this->projectDir . '/' . self::FILE_UPDATER, $themeKey);

		return $themeKey;
	}

	/**
	 * An entered order number only goes to a missing path or a readable regular file (4.5)
	 */
	public function themeLicenseFileUnusable(): bool
	{
		$path = $this->projectDir . '/' . self::FILE_THEME;

		return is_link($path) || (file_exists($path) && (!is_file($path) || !is_readable($path)));
	}

	/**
	 * @return array<'order_number'|'email', string>
	 */
	public static function orderInputErrors(string $orderNumber, string $email): array
	{
		$errors = [];

		if ($orderNumber === '')
		{
			$errors['order_number'] = 'field_required';
		}
		elseif (mb_strlen($orderNumber) > 64 || !preg_match('/^[^\s\p{Cc}]+$/u', $orderNumber))
		{
			$errors['order_number'] = 'order_number_invalid';
		}

		if ($email === '')
		{
			$errors['email'] = 'field_required';
		}
		elseif (mb_strlen($email) > 255 || !Validator::isEmail($email))
		{
			$errors['email'] = 'email_invalid';
		}

		return $errors;
	}

	/**
	 * Store the order number once the server confirms it with the same e-mail address (4.5)
	 *
	 * @throws IOException when var/pct_license cannot be written
	 *
	 * @return self::ORDER_*
	 */
	public function confirmThemeLicense(Api $api, string $host, string $orderNumber, string $email): string
	{
		$response = $api->checkLicense($host, $orderNumber);
		$expected = \is_string($response['email'] ?? null) ? trim($response['email']) : '';

		if (!self::isOk($response) || $expected === '' || mb_strtolower($expected) !== mb_strtolower(trim($email)))
		{
			// Nothing of an earlier run may outlive a refused order number
			$state = $this->state();
			unset($state['license'], $state['updater_license'], $state['products']);
			$this->replaceState($state);

			return isset($response[Api::UNREACHABLE]) ? self::ORDER_UNREACHABLE : self::ORDER_REJECTED;
		}

		if ($this->themeLicenseFileUnusable())
		{
			throw new IOException('var/pct_license is not a plain file.', 0, null, self::FILE_THEME);
		}

		// A number another admin stored meanwhile stays
		if ($this->themeLicenseKey() === null)
		{
			(new Filesystem())->dumpFile($this->projectDir . '/' . self::FILE_THEME, $orderNumber);
		}

		return self::ORDER_STORED;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function state(): array
	{
		$state = $this->session->get(self::SESSION_KEY);

		return \is_array($state) ? $state : [];
	}

	/**
	 * @param array<string, mixed> $state
	 */
	public function replaceState(array $state): void
	{
		$this->session->set(self::SESSION_KEY, $state);
	}

	public function get(string $key, mixed $default = null): mixed
	{
		return $this->state()[$key] ?? $default;
	}

	public function set(string $key, mixed $value): void
	{
		$state = $this->state();
		$state[$key] = $value;
		$this->replaceState($state);
	}

	public function remove(string $key): void
	{
		$state = $this->state();
		unset($state[$key]);
		$this->replaceState($state);
	}

	public function clear(): void
	{
		$this->session->remove(self::SESSION_KEY);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function license(): ?array
	{
		return self::normalizeApiResponse($this->get('license'));
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function updaterLicense(): ?array
	{
		return self::normalizeApiResponse($this->get('updater_license'));
	}

	/**
	 * Repeated calls with the same failure (reloads) keep a single entry.
	 */
	public function addError(string $message): void
	{
		$errors = $this->errors();

		if (!\in_array($message, $errors, true))
		{
			$errors[] = $message;
		}

		$this->set('errors', $errors);
	}

	/**
	 * @return list<string>
	 */
	public function errors(): array
	{
		$errors = $this->get('errors');

		if (!\is_array($errors))
		{
			return [];
		}

		return array_values(array_filter(array_map('strval', $errors), static fn (string $error): bool => $error !== ''));
	}

	public function markStepCompleted(string $step): void
	{
		$steps = $this->completedSteps();

		if (!\in_array($step, $steps, true))
		{
			$steps[] = $step;
		}

		$state = $this->state();
		$state['BREADCRUMB']['completed'] = $steps;
		$this->replaceState($state);
	}

	/**
	 * A step that runs again invalidates its own and every later result
	 * (4.5): the recorded steps from $step on are dropped, and so is the
	 * "installed" state, until the chain has run through once more.
	 *
	 * @param list<string> $order the steps in their specified order
	 */
	public function invalidateStepsFrom(string $step, array $order): void
	{
		$position = array_search($step, $order, true);

		if ($position === false)
		{
			return;
		}

		$keep = \array_slice($order, 0, $position);
		$state = $this->state();
		$state['BREADCRUMB']['completed'] = array_values(array_intersect($this->completedSteps(), $keep));

		if (($state['status'] ?? null) === 'INSTALLED')
		{
			unset($state['status']);
		}

		$this->replaceState($state);
	}

	/**
	 * @return list<string>
	 */
	public function completedSteps(): array
	{
		$steps = $this->state()['BREADCRUMB']['completed'] ?? null;

		return \is_array($steps) ? array_values(array_map('strval', $steps)) : [];
	}

	/**
	 * Updater license for the maintenance module (specification 4.11, 4.13/9):
	 * the session answer counts while it is OK, otherwise the license files
	 * are checked against the license API and a valid answer is kept.
	 */
	public function validateUpdaterLicense(Api $api, string $normalizedHost): bool
	{
		if (self::isOk($this->updaterLicense()))
		{
			return true;
		}

		$themeKey = $this->themeLicenseKey();
		$updaterKey = $themeKey === null ? null : $this->updaterLicenseKey();

		if ($themeKey === null || $updaterKey === null)
		{
			return false;
		}

		$response = $api->checkLicense(self::updaterDomain($themeKey, $normalizedHost), $updaterKey);

		if (!self::isOk($response))
		{
			return false;
		}

		$this->set('updater_license', $response);

		return true;
	}

	/**
	 * Sessions written by earlier module versions may hold the API answers as
	 * objects or JSON strings.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function normalizeApiResponse(mixed $value): ?array
	{
		if ($value instanceof \stdClass)
		{
			$value = json_decode((string) json_encode($value), true);
		}
		elseif (\is_string($value))
		{
			$value = json_decode($value, true);
		}

		return \is_array($value) && $value !== [] ? $value : null;
	}

	public static function status(mixed $response): string
	{
		$response = self::normalizeApiResponse($response);

		return \is_string($response['status'] ?? null) ? $response['status'] : '';
	}

	public static function isOk(mixed $response): bool
	{
		return self::status($response) === Api::STATUS_OK;
	}

	public static function errorMessage(mixed $response): string
	{
		$response = self::normalizeApiResponse($response);

		return \is_scalar($response['error'] ?? null) ? trim((string) $response['error']) : '';
	}

	/**
	 * The "___" separator switches the license server to the updater checks.
	 */
	public static function updaterDomain(string $themeOrderNumber, string $host): string
	{
		return $themeOrderNumber . '___' . $host;
	}

	/**
	 * @param array<string, mixed>|null $response
	 */
	public static function registrationHasError(?array $response): bool
	{
		return (bool) ($response['registration']['hasError'] ?? false);
	}

	/**
	 * Theme key ("eclipsex") from the file name the updater API assigned.
	 *
	 * @param array<string, mixed>|null $license
	 */
	public static function themeKeyOf(?array $license): ?string
	{
		$name = $license['file']['name'] ?? null;

		if (!\is_string($name) || trim($name) === '')
		{
			return null;
		}

		return Manifest::themeKeyFromFileName(trim($name));
	}

	/**
	 * File name the updater API assigned ("eclipseX.zip"): a plain ZIP name
	 * without path parts, or null. The name becomes a path in tmpFolder, so
	 * nothing but a simple name is accepted from the server.
	 *
	 * @param array<string, mixed>|null $license
	 */
	public static function packageFileName(?array $license): ?string
	{
		$name = $license['file']['name'] ?? null;

		if (!\is_string($name))
		{
			return null;
		}

		$name = trim($name);

		return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.zip$/i', $name) && !str_contains($name, '..') ? $name : null;
	}

	/**
	 * @param array<string, mixed>|null $license
	 */
	public static function hasDownloadData(?array $license): bool
	{
		return self::packageFileName($license) !== null && self::themeKeyOf($license) !== null && \is_scalar($license['hash'] ?? null) && (string) $license['hash'] !== '';
	}

	/**
	 * Map a theme key from the THEMES global ("eclipsex", also "eclipseX"
	 * from older localconfig files) to its shop product id.
	 *
	 * @param array<string, mixed> $themes the THEMES global
	 */
	public static function productIdForThemeKey(?string $themeKey, array $themes): ?int
	{
		if ($themeKey === null || trim($themeKey) === '')
		{
			return null;
		}

		$wanted = strtolower(trim($themeKey));

		foreach ($themes as $key => $theme)
		{
			if (strtolower((string) $key) !== $wanted || !\is_array($theme))
			{
				continue;
			}

			return is_numeric($theme['product_id'] ?? null) ? (int) $theme['product_id'] : null;
		}

		return null;
	}

	/**
	 * Product ids offered by the updater API ("products" answer).
	 *
	 * @param list<mixed> $products
	 *
	 * @return list<string>
	 */
	public static function offeredProductIds(array $products): array
	{
		$ids = [];

		foreach ($products as $product)
		{
			if (\is_array($product) && isset($product['value']) && \is_scalar($product['value']))
			{
				$ids[] = (string) $product['value'];
			}
		}

		return $ids;
	}

	/**
	 * Resolve the product for a mixed order. Precedence: posted choice, then
	 * the "product" global, then the "test_product" global. The first override
	 * present decides; it is only valid when its product id is offered.
	 * Returns null when a choice screen is needed.
	 *
	 * @param list<mixed>          $products the offered products
	 * @param array<string, mixed> $themes   the THEMES global
	 */
	public static function resolveProductChoice(?string $posted, ?string $globalProduct, ?string $testProduct, array $products, array $themes): ?string
	{
		$offered = self::offeredProductIds($products);

		if ($posted !== null && trim($posted) !== '')
		{
			return \in_array(trim($posted), $offered, true) ? trim($posted) : null;
		}

		foreach ([$globalProduct, $testProduct] as $override)
		{
			if ($override === null || trim($override) === '')
			{
				continue;
			}

			$productId = self::productIdForThemeKey($override, $themes);

			if ($productId !== null && \in_array((string) $productId, $offered, true))
			{
				return (string) $productId;
			}

			return null;
		}

		return null;
	}

	private function readKeyFile(string $relativePath): ?string
	{
		$path = $this->projectDir . '/' . $relativePath;

		if (!is_file($path) || !is_readable($path))
		{
			return null;
		}

		$content = file_get_contents($path);
		$key = $content === false ? '' : trim($content);

		return $key === '' ? null : $key;
	}
}
