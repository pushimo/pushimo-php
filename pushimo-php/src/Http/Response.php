<?php

declare(strict_types=1);

namespace Pushimo\Http;

/** A raw HTTP response returned by a transport. */
final class Response
{
    /** @var array<string, string> lower-case header names */
    public readonly array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        array $headers,
        public readonly string $body,
    ) {
        $this->headers = array_change_key_case($headers, CASE_LOWER);
    }

    public function header(string $name): ?string
    {
        $value = $this->headers[strtolower($name)] ?? null;

        return $value === null ? null : trim($value);
    }
}
