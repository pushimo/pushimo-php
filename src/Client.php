<?php

declare(strict_types=1);

namespace Pushimo;

use Pushimo\Exception\ConfigurationException;
use Pushimo\Exception\ConnectionException;
use Pushimo\Exception\PushimoException;
use Pushimo\Exception\ServerException;
use Pushimo\Exception\TimeoutException;
use Pushimo\Http\CurlTransport;
use Pushimo\Http\Request;
use Pushimo\Http\Response;
use Pushimo\Http\Transport;
use Pushimo\Http\TransportException;
use Pushimo\Internal\ErrorFactory;
use Pushimo\Internal\Validator;
use Pushimo\Model\Account;
use Pushimo\Model\SendResult;
use Pushimo\Model\Usage;

/**
 * Pushimo API client.
 *
 *     $pushimo = new Pushimo\Client('pak_live_…', ['source' => 'Shop']);
 *     $pushimo->send(['title' => 'New order', 'message' => 'Order #1042']);
 */
final class Client
{
    public const VERSION = '1.0.0';
    public const DEFAULT_BASE_URL = 'https://api.pushimo.com/v1/';
    private const MAX_RETRY_AFTER = 60;

    private readonly string $apiKey;
    private readonly string $baseUrl;
    private readonly ?string $source;
    private readonly float $timeout;
    private readonly float $connectTimeout;
    private readonly int $maxRetries;
    private readonly string $userAgent;
    private readonly Transport $transport;
    /** @var \Closure(float): void */
    private readonly \Closure $sleep;

    /**
     * @param string|null $apiKey  API key (pak_live_…). Defaults to the PUSHIMO_API_KEY environment variable.
     * @param array<string, mixed> $options source (default source name), timeout and connect_timeout
     *                                     (seconds), max_retries (default 2), app_info, transport
     *                                     (a Pushimo\Http\Transport), base_url (local testing only)
     *
     * @throws ConfigurationException
     */
    public function __construct(#[\SensitiveParameter] ?string $apiKey = null, array $options = [])
    {
        $key = trim((string) $apiKey);
        if ($key === '') {
            $env = getenv('PUSHIMO_API_KEY');
            $key = \is_string($env) ? trim($env) : '';
        }
        if ($key === '') {
            throw new ConfigurationException('No API key. Pass your Pushimo API key (pak_live_…) or set PUSHIMO_API_KEY.', 'missing_api_key');
        }
        if (stripos($key, 'PUSHIMO-') === 0) {
            throw new ConfigurationException('This is a User Key: it only links phones. Use an API key (pak_live_…) from your Pushimo dashboard.', 'unsupported_credential');
        }
        if (str_starts_with($key, 'pwk_')) {
            throw new ConfigurationException('This is a WordPress site key: it only works in the Pushimo WordPress plugin. Use an API key (pak_live_…).', 'unsupported_credential');
        }
        if (str_starts_with($key, 'pat_') || str_starts_with($key, 'prt_')) {
            throw new ConfigurationException('App tokens cannot send notifications. Use an API key (pak_live_…).', 'unsupported_credential');
        }
        $this->apiKey = $key;

        $baseUrl = $options['base_url'] ?? self::DEFAULT_BASE_URL;
        if (!\is_string($baseUrl)) {
            throw new ConfigurationException('base_url must be a string.', 'invalid_option');
        }
        $scheme = strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME));
        $host = strtolower(trim((string) parse_url($baseUrl, PHP_URL_HOST), '[]'));
        $local = \in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if ($host === '' || !($scheme === 'https' || ($scheme === 'http' && $local))) {
            throw new ConfigurationException('base_url must be an https:// URL (http:// is allowed only for localhost).', 'invalid_base_url');
        }
        $this->baseUrl = rtrim($baseUrl, '/') . '/';

        $source = $options['source'] ?? null;
        if ($source !== null && !\is_string($source)) {
            throw new ConfigurationException('source must be a string.', 'invalid_option');
        }
        $this->source = $source;

        $this->timeout = self::positive($options, 'timeout', 10.0);
        $this->connectTimeout = self::positive($options, 'connect_timeout', 5.0);
        $retries = $options['max_retries'] ?? 2;
        if (!\is_int($retries) || $retries < 0) {
            throw new ConfigurationException('max_retries must be an integer of 0 or more.', 'invalid_option');
        }
        $this->maxRetries = $retries;

        $appInfo = $options['app_info'] ?? '';
        if (!\is_string($appInfo)) {
            throw new ConfigurationException('app_info must be a string.', 'invalid_option');
        }
        $this->userAgent = 'pushimo-php/' . self::VERSION . ($appInfo !== '' ? ' ' . $appInfo : '');

        $transport = $options['transport'] ?? new CurlTransport();
        if (!$transport instanceof Transport) {
            throw new ConfigurationException('transport must implement Pushimo\Http\Transport.', 'invalid_option');
        }
        $this->transport = $transport;

        // Internal: lets tests run retries without waiting.
        $sleep = $options['sleep'] ?? null;
        $this->sleep = \is_callable($sleep)
            ? static function (float $seconds) use ($sleep): void {
                $sleep($seconds);
            }
        : static function (float $seconds): void {
            usleep((int) ($seconds * 1_000_000));
        };
    }

    /**
     * Sends a notification to the account's phones (POST /v1/push).
     *
     * A result means the notification was accepted and queued, not that a phone received it.
     *
     * @param array{
     *     source?: string,
     *     title: string,
     *     message?: string,
     *     priority?: Priority|string,
     *     url?: string,
     *     image_url?: string,
     *     metadata?: array<string, string|int|bool>,
     *     dedupe_key?: string,
     *     devices?: list<string>,
     * } $params
     * @param array{idempotency_key?: string} $options
     *
     * @throws PushimoException
     */
    public function send(array $params, array $options = []): SendResult
    {
        $body = Validator::sendBody($params, $this->source);
        $idempotencyKey = $options['idempotency_key'] ?? self::uuid4();
        $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        [$data, $response, $requestId] = $this->request('POST', 'push', $json, $idempotencyKey);

        return SendResult::fromResponse($data, $response->headers, $requestId);
    }

    /**
     * The account behind the API key: name, API plan, usage and phones (GET /v1/account).
     *
     * @throws PushimoException
     */
    public function account(): Account
    {
        [$data, , $requestId] = $this->request('GET', 'account');

        return Account::fromArray($data, $requestId);
    }

    /**
     * Plan period, limits and usage of the API product (GET /v1/usage).
     *
     * @throws PushimoException
     */
    public function usage(): Usage
    {
        [$data, , $requestId] = $this->request('GET', 'usage');

        return Usage::fromResponse($data, $requestId);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'apiKey' => self::redact($this->apiKey),
            'baseUrl' => $this->baseUrl,
            'source' => $this->source,
            'timeout' => $this->timeout,
            'maxRetries' => $this->maxRetries,
        ];
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new \LogicException('Pushimo\Client cannot be serialized: it holds an API key.');
    }

    /**
     * @return array{0: array<string, mixed>, 1: Response, 2: ?string}
     */
    private function request(string $method, string $path, ?string $body = null, ?string $idempotencyKey = null): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'X-Pushimo-Client' => $this->userAgent,
            'User-Agent' => $this->userAgent,
        ];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }
        $request = new Request($method, $this->baseUrl . $path, $headers, $body);

        for ($attempt = 1; ; ++$attempt) {
            try {
                return $this->attempt($request);
            } catch (PushimoException $e) {
                $wait = $this->retryDelay($e, $attempt);
                if ($wait === null) {
                    throw $e;
                }
                ($this->sleep)($wait);
            }
        }
    }

    /**
     * @return array{0: array<string, mixed>, 1: Response, 2: ?string}
     */
    private function attempt(Request $request): array
    {
        try {
            $response = $this->transport->send($request, $this->timeout, $this->connectTimeout);
        } catch (TransportException $e) {
            if ($e->timedOut) {
                throw new TimeoutException('Pushimo did not answer in time. Check your connection and try again.', 'timeout', null, [], null, null, null, $e);
            }
            throw new ConnectionException('Could not reach Pushimo. Check your connection and try again.', 'connection_error', null, [], null, null, null, $e);
        }

        try {
            $json = $response->body === '' ? null : json_decode($response->body, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (\JsonException) {
            $json = null;
        }
        $json = \is_array($json) ? $json : null;
        $meta = \is_array($json['meta'] ?? null) ? $json['meta'] : [];
        $requestId = \is_string($meta['request_id'] ?? null) ? $meta['request_id'] : $response->header('x-request-id');

        if ($response->status < 200 || $response->status >= 300) {
            throw ErrorFactory::fromResponse($response, $json, $requestId);
        }
        $data = $json['data'] ?? null;
        if (!\is_array($data)) {
            throw new ServerException('Pushimo sent a response the SDK could not read.', 'invalid_response', $response->status, [], $requestId);
        }
        /** @var array<string, mixed> $data */

        return [$data, $response, $requestId];
    }

    /** Seconds to wait before the next attempt, or null when the error must be thrown (CONFORMANCE.md §7). */
    private function retryDelay(PushimoException $e, int $attempt): ?float
    {
        if ($attempt > $this->maxRetries) {
            return null;
        }
        $retryable = $e instanceof ConnectionException
            || \in_array($e->httpStatus, [409, 429, 500, 502, 503, 504], true);
        if (!$retryable) {
            return null;
        }
        if ($e->retryAfter !== null) {
            return $e->retryAfter > self::MAX_RETRY_AFTER ? null : (float) $e->retryAfter;
        }
        $base = min(8.0, 0.5 * 2 ** ($attempt - 1));

        return $base * (0.75 + mt_rand() / mt_getrandmax() * 0.5);
    }

    /** @param array<string, mixed> $options */
    private static function positive(array $options, string $name, float $default): float
    {
        $value = $options[$name] ?? $default;
        if (!\is_int($value) && !\is_float($value) || $value <= 0) {
            throw new ConfigurationException("{$name} must be a positive number of seconds.", 'invalid_option');
        }

        return (float) $value;
    }

    private static function redact(string $key): string
    {
        return substr($key, 0, 9) . '…' . substr($key, -4);
    }

    private static function uuid4(): string
    {
        $b = random_bytes(16);
        $b[6] = \chr(\ord($b[6]) & 0x0F | 0x40);
        $b[8] = \chr(\ord($b[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
