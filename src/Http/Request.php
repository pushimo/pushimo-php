<?php

declare(strict_types=1);

namespace Pushimo\Http;

/** An HTTP request built by the client. */
final class Request
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers,
        public readonly ?string $body = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        $headers = $this->headers;
        if (isset($headers['Authorization'])) {
            $headers['Authorization'] = 'Bearer [redacted]';
        }

        return ['method' => $this->method, 'url' => $this->url, 'headers' => $headers, 'body' => $this->body];
    }
}
