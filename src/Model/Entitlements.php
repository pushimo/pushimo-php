<?php

declare(strict_types=1);

namespace Pushimo\Model;

/** Plan period, limits and usage of the API product. */
class Entitlements
{
    public function __construct(
        /** Plan key, e.g. "api_free" or "api_pro". */
        public readonly string $plan,
        /** active, grace, canceled or expired. */
        public readonly string $status,
        public readonly ?\DateTimeImmutable $periodStart,
        public readonly ?\DateTimeImmutable $periodEnd,
        public readonly bool $cancelAtPeriodEnd,
        /** Monthly notification limit. */
        public readonly ?int $notificationLimit,
        public readonly ?int $sendRatePerMinute,
        /** Notifications used in the current period. */
        public readonly ?int $notificationsUsed,
    ) {
    }

    /** @param array<mixed> $d */
    public static function fromArray(array $d): self
    {
        return new self(...self::args($d));
    }

    /**
     * @param array<mixed> $d
     *
     * @return array{string, string, ?\DateTimeImmutable, ?\DateTimeImmutable, bool, ?int, ?int, ?int}
     */
    protected static function args(array $d): array
    {
        $limits = \is_array($d['limits'] ?? null) ? $d['limits'] : [];
        $usage = \is_array($d['usage'] ?? null) ? $d['usage'] : [];

        return [
            Values::str($d['plan'] ?? null) ?? '',
            Values::str($d['status'] ?? null) ?? '',
            Time::parse($d['period_start'] ?? null),
            Time::parse($d['period_end'] ?? null),
            (bool) ($d['cancel_at_period_end'] ?? false),
            Values::int($limits['notifications'] ?? null),
            Values::int($limits['send_rate_per_minute'] ?? null),
            Values::int($usage['notifications'] ?? null),
        ];
    }
}
