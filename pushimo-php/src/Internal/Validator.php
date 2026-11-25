<?php

declare(strict_types=1);

namespace Pushimo\Internal;

use Pushimo\Exception\ValidationException;
use Pushimo\Priority;

/**
 * Local checks for what the server's HTML-to-text cleaning cannot change (CONFORMANCE.md §4).
 * Text length limits are left to the API, which measures them after cleaning.
 *
 * @internal
 */
final class Validator
{
    private const FIELDS = ['source', 'title', 'message', 'priority', 'url', 'image_url', 'metadata', 'dedupe_key', 'devices'];
    private const DEVICE_ID = '/^dev_[0-9A-HJKMNP-TV-Z]{26}$/';
    public const MAX_DEVICES = 20;
    public const MAX_METADATA_KEYS = 20;

    /**
     * @param array<mixed> $params
     *
     * @return array<string, mixed> the JSON body
     */
    public static function sendBody(array $params, ?string $defaultSource): array
    {
        foreach (array_keys($params) as $key) {
            if (!\in_array($key, self::FIELDS, true)) {
                throw self::fail((string) $key, "Unknown parameter: {$key}.");
            }
        }
        $params = array_filter($params, static fn ($v) => $v !== null);
        $params['source'] ??= $defaultSource;

        $body = [];
        $body['source'] = self::required($params, 'source', 'source is required: pass it to send() or set the "source" client option.');
        $body['title'] = self::required($params, 'title', 'title is required.');
        if (isset($params['message'])) {
            $body['message'] = self::text($params['message'], 'message');
        }
        if (isset($params['priority'])) {
            $body['priority'] = self::priority($params['priority']);
        }
        if (isset($params['url'])) {
            $body['url'] = self::url($params['url'], 'url', false);
        }
        if (isset($params['image_url'])) {
            $body['image_url'] = self::url($params['image_url'], 'image_url', true);
        }
        if (isset($params['metadata'])) {
            $body['metadata'] = self::metadata($params['metadata']);
        }
        if (isset($params['dedupe_key'])) {
            $key = self::text($params['dedupe_key'], 'dedupe_key');
            $len = self::length($key);
            if ($len < 1 || $len > 128) {
                throw self::fail('dedupe_key', 'dedupe_key must be between 1 and 128 characters.');
            }
            $body['dedupe_key'] = $key;
        }
        if (isset($params['devices'])) {
            $body['devices'] = self::devices($params['devices']);
        }

        return $body;
    }

    /** @param array<mixed> $params */
    private static function required(array $params, string $field, string $message): string
    {
        $value = self::text($params[$field] ?? '', $field);
        if (trim($value) === '') {
            throw self::fail($field, $message);
        }

        return $value;
    }

    private static function text(mixed $value, string $field): string
    {
        if (!\is_string($value)) {
            throw self::fail($field, "{$field} must be a string.");
        }
        if (preg_match('//u', $value) !== 1) {
            throw self::fail($field, "{$field} must be valid UTF-8.");
        }

        return $value;
    }

    private static function priority(mixed $value): string
    {
        if ($value instanceof Priority) {
            return $value->value;
        }
        if (\is_string($value) && Priority::tryFrom($value) !== null) {
            return $value;
        }
        throw self::fail('priority', 'priority must be one of: low, normal, high.');
    }

    private static function url(mixed $value, string $field, bool $httpsOnly): string
    {
        $url = self::text($value, $field);
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = (string) parse_url($url, PHP_URL_HOST);
        $ok = $httpsOnly ? $scheme === 'https' : \in_array($scheme, ['http', 'https'], true);
        if (!$ok || $host === '' || preg_match('/\s/', $url) === 1) {
            throw self::fail($field, $httpsOnly ? "{$field} must be an https:// URL." : "{$field} must be an http:// or https:// URL.");
        }

        return $url;
    }

    /** @return array<string, string>|\stdClass */
    private static function metadata(mixed $value): array|\stdClass
    {
        if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
            throw self::fail('metadata', 'metadata must be an associative array of strings.');
        }
        if (\count($value) > self::MAX_METADATA_KEYS) {
            throw self::fail('metadata', 'metadata can have at most ' . self::MAX_METADATA_KEYS . ' keys.');
        }
        $out = [];
        foreach ($value as $key => $item) {
            $key = (string) $key;
            if (self::length($key) < 1 || self::length($key) > 40) {
                throw self::fail('metadata', 'metadata keys must be 1 to 40 characters.');
            }
            if (\is_bool($item)) {
                $item = $item ? 'true' : 'false';
            } elseif (\is_int($item)) {
                $item = (string) $item;
            }
            if (!\is_string($item)) {
                throw self::fail('metadata', "metadata.{$key} must be a string.");
            }
            $out[$key] = self::text($item, 'metadata');
        }

        return $out === [] ? new \stdClass() : $out;
    }

    /** @return list<string> */
    private static function devices(mixed $value): array
    {
        if (!\is_array($value) || !array_is_list($value) || \count($value) > self::MAX_DEVICES) {
            throw self::fail('devices', 'devices must be a list of at most ' . self::MAX_DEVICES . ' device ids (dev_…).');
        }
        $out = [];
        foreach ($value as $id) {
            if (!\is_string($id) || preg_match(self::DEVICE_ID, $id) !== 1) {
                throw self::fail('devices', 'devices must contain device ids like dev_01H….');
            }
            $out[] = $id;
        }

        return $out;
    }

    /** Unicode code points, as the API counts them. */
    private static function length(string $value): int
    {
        return (int) preg_match_all('/./us', $value);
    }

    private static function fail(string $field, string $message): ValidationException
    {
        return new ValidationException($message, 'validation_failed', null, ['field' => $field]);
    }
}
