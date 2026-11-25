<?php

declare(strict_types=1);

namespace Pushimo\Model;

/**
 * Monthly quota from the X-Pushimo-Quota-* headers.
 *
 * `remaining` can be 0 while a paid plan is in its 20 % grace and sends are still accepted:
 * never refuse to send because of it.
 */
final class Quota
{
    public function __construct(
        public readonly int $limit,
        public readonly int $remaining,
        public readonly ?\DateTimeImmutable $reset,
    ) {
    }

    /** @param array<string, string> $headers lower-case names */
    public static function fromHeaders(array $headers): ?self
    {
        if (!isset($headers['x-pushimo-quota-limit'], $headers['x-pushimo-quota-remaining'])) {
            return null;
        }

        return new self(
            (int) $headers['x-pushimo-quota-limit'],
            (int) $headers['x-pushimo-quota-remaining'],
            Time::parse($headers['x-pushimo-quota-reset'] ?? null),
        );
    }
}
