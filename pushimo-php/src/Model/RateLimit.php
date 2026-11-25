<?php

declare(strict_types=1);

namespace Pushimo\Model;

/** Rate-limit window from the X-RateLimit-* headers. `reset` is a Unix timestamp. */
final class RateLimit
{
    public function __construct(
        public readonly int $limit,
        public readonly int $remaining,
        public readonly int $reset,
    ) {
    }

    /** @param array<string, string> $headers lower-case names */
    public static function fromHeaders(array $headers): ?self
    {
        if (!isset($headers['x-ratelimit-limit'], $headers['x-ratelimit-remaining'], $headers['x-ratelimit-reset'])) {
            return null;
        }

        return new self((int) $headers['x-ratelimit-limit'], (int) $headers['x-ratelimit-remaining'], (int) $headers['x-ratelimit-reset']);
    }
}
