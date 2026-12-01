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
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Thin wrapper around the update server APIs (specification 3.1 to 3.4).
 * Every answer is returned as an array with at least a "status" key; transport
 * and decoding failures become status "ERROR" so callers handle one shape.
 */
final class Api
{
	public const STATUS_OK = 'OK';

	public const STATUS_ACCESS_DENIED = 'ACCESS_DENIED';

	public const STATUS_ELAPSED = 'ELAPSED';

	public const STATUS_ERROR = 'ERROR';

	public const TIMEOUT = 15;

	public const DOWNLOAD_TIMEOUT = 600;

	/**
	 * Marks a transport error, timeout or HTTP error status (4.5, case a)
	 */
	public const UNREACHABLE = 'unreachable';

	/**
	 * @param \Closure(string): void|null $debugLogger receives every request URL without the license key
	 */
	public function __construct(
		private readonly HttpClientInterface $client,
		private readonly string $apiUrl,
		private readonly string $configUrl,
		private readonly string $docUrl,
		private readonly string $clientVersion,
		private readonly ?\Closure $debugLogger = null,
	) {
	}

	/**
	 * @param array<string, mixed>        $config the PCT_THEME_UPDATER global
	 * @param \Closure(string): void|null $debugLogger
	 */
	public static function create(array $config, string $clientVersion, ?\Closure $debugLogger = null): self
	{
		return new self(
			HttpClient::create(['timeout' => self::TIMEOUT]),
			(string) ($config['api_url'] ?? ''),
			(string) ($config['config_url'] ?? ''),
			(string) ($config['updater_api_url'] ?? ''),
			$clientVersion,
			$debugLogger,
		);
	}

	public function fetchManifest(): ?Manifest
	{
		$body = $this->getBody($this->configUrl, $this->commonQuery());

		return $body === null ? null : Manifest::fromJson($body);
	}

	/**
	 * Theme license: domain = host. Updater license: domain = "<order>___<host>".
	 *
	 * @return array<string, mixed>
	 */
	public function checkLicense(string $domain, string $key): array
	{
		return $this->getJson($this->apiUrl('license_api.php'), $this->commonQuery() + ['domain' => $domain, 'key' => $key]);
	}

	/**
	 * Updater API step 1: file name, hash and registration, or the product
	 * list of a mixed order. Parameters exactly as in 3.3 (no client_version).
	 *
	 * @return array<string, mixed>
	 */
	public function requestProduct(string $key, string $email, string $domain, ?string $productId = null): array
	{
		$query = ['caller' => 'updater', 'key' => $key, 'email' => $email, 'domain' => $domain];

		if ($productId !== null && $productId !== '')
		{
			$query['product'] = $productId;
		}

		return $this->getJson($this->apiUrl('updater_api.php'), $query);
	}

	/**
	 * Updater API step 2: the theme package as a binary stream, written to
	 * $targetFile chunk by chunk (specification 3.3). The server answers an
	 * error as JSON instead; the result array reports it with its status.
	 *
	 * @return array<string, mixed> status OK on success, otherwise the server's or transport error
	 */
	public function downloadTheme(string $key, string $email, string $domain, string $hash, string $productId, string $targetFile): array
	{
		$query = ['caller' => 'updater', 'key' => $key, 'email' => $email, 'domain' => $domain, 'hash' => $hash, 'sendToAjax' => '1', 'product' => $productId];

		return $this->downloadToFile($this->apiUrl('updater_api.php'), $query, $targetFile);
	}

	/**
	 * Largest error body the server may send instead of the package; a JSON
	 * candidate beyond this size is refused (the package always starts with "PK").
	 */
	public const MAX_ERROR_BODY = 1048576;

	/**
	 * Stream a GET response into a file (also used for the self-update
	 * package). A JSON body is never written and never a success: it is the
	 * server's error answer (3.3). On any failure no file is left behind.
	 *
	 * @param array<string, string> $query
	 *
	 * @return array<string, mixed>
	 */
	public function downloadToFile(string $url, array $query, string $targetFile): array
	{
		if ($url === '')
		{
			return ['status' => self::STATUS_ERROR, 'error' => 'No download URL configured.'];
		}

		$name = basename($targetFile);

		// The target name may come from a server answer: only a plain file name directly in the folder
		if ($name === '' || $name === '.' || $name === '..' || $targetFile !== \dirname($targetFile) . '/' . $name || \in_array('..', explode('/', $targetFile), true) || is_dir($targetFile) || is_link($targetFile))
		{
			return ['status' => self::STATUS_ERROR, 'error' => 'The download target is not a plain file name.'];
		}

		$this->logRequest($url, $query);
		$secrets = self::secretsOf($query);
		$filesystem = new Filesystem();
		$handle = null;
		$result = ['status' => self::STATUS_ERROR, 'error' => 'The download did not complete.'];

		try
		{
			$filesystem->mkdir(\dirname($targetFile));
			$filesystem->remove($targetFile);

			$response = $this->client->request('GET', $url, $this->options($query, self::DOWNLOAD_TIMEOUT) + ['buffer' => false]);
			$statusCode = $response->getStatusCode();
			$contentType = implode(' ', $response->getHeaders(false)['content-type'] ?? []);
			$isJson = str_contains(strtolower($contentType), 'json');
			$buffer = '';
			$isFile = false;

			foreach ($this->client->stream($response) as $chunk)
			{
				if ($chunk->isTimeout())
				{
					throw new \RuntimeException('The download timed out.');
				}

				$content = $chunk->getContent();

				if ($chunk->isFirst() || $content === '')
				{
					continue;
				}

				if (!$isFile)
				{
					$buffer .= $content;

					// A ZIP starts with "PK"; a body starting with "{" is a JSON candidate and
					// buffered until it can be judged, never beyond the limit
					$jsonCandidate = $isJson || str_starts_with(ltrim($buffer), '{');

					if ($jsonCandidate && \strlen($buffer) > self::MAX_ERROR_BODY)
					{
						throw new \RuntimeException('The download server answered with an oversized JSON body instead of the package.');
					}

					if ($jsonCandidate)
					{
						continue;
					}

					$isFile = true;
					$handle = self::openTarget($targetFile);
					$content = $buffer;
					$buffer = '';
				}

				self::write($handle, $content, $targetFile);
			}

			if (!$isFile)
			{
				$error = json_decode($buffer, true);

				if (\is_array($error) && \is_string($error['status'] ?? null))
				{
					if (\is_string($error['error'] ?? null))
					{
						$error['error'] = self::redact($error['error'], $secrets);
					}

					// JSON is never the package, whatever status it claims
					if ($error['status'] === self::STATUS_OK)
					{
						$error['status'] = self::STATUS_ERROR;
						$error['error'] = 'The download server answered with JSON instead of the package.';
					}

					return $result = $error;
				}

				if ($isJson)
				{
					return $result = ['status' => self::STATUS_ERROR, 'error' => sprintf('The download server answered with JSON (HTTP %d) instead of the package.', $statusCode)];
				}
			}

			if ($statusCode >= 400 || (!$isFile && $buffer === ''))
			{
				return $result = ['status' => self::STATUS_ERROR, 'error' => sprintf('The download server answered with HTTP %d.', $statusCode)];
			}

			if (!$isFile)
			{
				// Not JSON after all: the body is the file
				$handle = self::openTarget($targetFile);
				self::write($handle, $buffer, $targetFile);
			}

			if (\is_resource($handle) && !fflush($handle))
			{
				throw new IOException(sprintf('Could not write to "%s".', $targetFile), 0, null, $targetFile);
			}

			return $result = ['status' => self::STATUS_OK, 'file' => $targetFile];
		}
		catch (ExceptionInterface | \RuntimeException $exception)
		{
			return $result = ['status' => self::STATUS_ERROR, 'error' => self::redact($exception->getMessage(), $secrets)];
		}
		finally
		{
			if (\is_resource($handle))
			{
				fclose($handle);
			}

			// Never leave a partial or foreign body behind as "the package"
			if (($result['status'] ?? '') !== self::STATUS_OK)
			{
				$filesystem->remove($targetFile);
			}
		}
	}

	/**
	 * Write the whole chunk; a short or failed write is an error, not a success.
	 *
	 * @param resource|null $handle
	 */
	private static function write($handle, string $content, string $targetFile): void
	{
		if (!\is_resource($handle))
		{
			throw new IOException(sprintf('Could not write to "%s".', $targetFile), 0, null, $targetFile);
		}

		$remaining = $content;

		while ($remaining !== '')
		{
			$written = fwrite($handle, $remaining);

			if ($written === false || $written === 0)
			{
				throw new IOException(sprintf('Could not write to "%s".', $targetFile), 0, null, $targetFile);
			}

			$remaining = (string) substr($remaining, $written);
		}
	}

	/**
	 * @return resource
	 */
	private static function openTarget(string $targetFile)
	{
		$handle = @fopen($targetFile, 'wb');

		if ($handle === false)
		{
			throw new IOException(sprintf('Could not open "%s" for writing.', $targetFile), 0, null, $targetFile);
		}

		return $handle;
	}

	/**
	 * Documentation fragment of a manual task: HTML, an empty string when
	 * the server has none, null when the server could not be reached.
	 */
	public function fetchTaskDoc(string $template, string $updaterKey): ?string
	{
		return $this->getBody($this->docUrl, ['template' => $template, 'key' => $updaterKey]);
	}

	/**
	 * @return array<string, string>
	 */
	private function commonQuery(): array
	{
		return ['caller' => 'updater', 'client_version' => $this->clientVersion];
	}

	private function apiUrl(string $script): string
	{
		return rtrim($this->apiUrl, '/') . '/' . $script;
	}

	/**
	 * @param array<string, string> $query
	 */
	private function getBody(string $url, array $query): ?string
	{
		if ($url === '')
		{
			return null;
		}

		$this->logRequest($url, $query);

		try
		{
			$response = $this->client->request('GET', $url, $this->options($query, self::TIMEOUT));

			return $response->getContent();
		}
		catch (ExceptionInterface)
		{
			return null;
		}
	}

	/**
	 * @param array<string, string> $query
	 *
	 * @return array<string, mixed>
	 */
	private function getJson(string $url, array $query): array
	{
		if ($url === '')
		{
			return ['status' => self::STATUS_ERROR, 'error' => 'No API URL configured.'];
		}

		$this->logRequest($url, $query);
		$secrets = self::secretsOf($query);

		try
		{
			$response = $this->client->request('GET', $url, $this->options($query, self::TIMEOUT));

			$data = json_decode($response->getContent(), true);
		}
		catch (ExceptionInterface $exception)
		{
			return ['status' => self::STATUS_ERROR, 'error' => self::redact($exception->getMessage(), $secrets), self::UNREACHABLE => true];
		}

		if (!\is_array($data) || !\is_string($data['status'] ?? null))
		{
			return ['status' => self::STATUS_ERROR, 'error' => 'The API returned an unexpected answer.'];
		}

		// Only the client marks an unreachable server
		unset($data[self::UNREACHABLE]);

		// The server may quote what it received; nothing secret leaves this class
		if (\is_string($data['error'] ?? null))
		{
			$data['error'] = self::redact($data['error'], $secrets);
		}

		return $data;
	}

	/**
	 * Remove every secret of a request (license key and the order number in
	 * front of "___" in the domain) from a text, raw and URL-encoded. Symfony
	 * quotes the full request URL in exception messages and the server may
	 * echo parameters, so nothing secret may travel into tl_log or a screen.
	 *
	 * @param list<string> $secrets
	 */
	public static function redact(string $text, array $secrets): string
	{
		// Query parameters first: a secret inside a parameter name would hide the parameter
		$text = (string) preg_replace('/([?&](?:key|hash|email)=)[^&"\'\s]*/i', '$1***', $text);
		$variants = [];

		foreach ($secrets as $secret)
		{
			if ($secret !== '')
			{
				array_push($variants, $secret, rawurlencode($secret), urlencode($secret));
			}
		}

		// Longest first, so a secret that is a prefix of another cannot split it
		$variants = array_values(array_unique($variants));
		usort($variants, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

		if ($variants !== [])
		{
			// The server may echo the e-mail address in another case, also beyond ASCII
			$pattern = implode('|', array_map(static fn (string $variant): string => preg_quote($variant, '/'), $variants));
			$text = (string) (preg_replace('/' . $pattern . '/iu', '***', $text) ?? str_ireplace($variants, '***', $text));
		}

		return $text;
	}

	/**
	 * @param array<string, string> $query
	 *
	 * @return list<string>
	 */
	public static function secretsOf(array $query): array
	{
		$secrets = [];

		// The download hash grants the package together with key and e-mail
		foreach (['key', 'hash', 'email'] as $field)
		{
			if (($query[$field] ?? '') !== '')
			{
				$secrets[] = $query[$field];
			}
		}

		$domain = $query['domain'] ?? '';
		$separator = strpos($domain, '___');

		if ($separator !== false && $separator > 0)
		{
			$secrets[] = substr($domain, 0, $separator);
		}

		return array_values(array_unique($secrets));
	}

	/**
	 * "timeout" alone is an idle timeout; max_duration caps the whole request.
	 *
	 * @param array<string, string> $query
	 *
	 * @return array<string, mixed>
	 */
	private function options(array $query, int $seconds): array
	{
		return ['query' => $query, 'timeout' => $seconds, 'max_duration' => $seconds];
	}

	/**
	 * @param array<string, string> $query
	 */
	private function logRequest(string $url, array $query): void
	{
		if ($this->debugLogger === null)
		{
			return;
		}

		unset($query['key']);
		($this->debugLogger)(self::redact($url . '?' . http_build_query($query), self::secretsOf($query)));
	}
}
