<?php

declare(strict_types=1);

namespace Pushimo\Model;

/** Result of GET /v1/usage. */
final class Usage extends Entitlements
{
    public function __construct(
        string $plan,
        string $status,
        ?\DateTimeImmutable $periodStart,
        ?\DateTimeImmutable $periodEnd,
        bool $cancelAtPeriodEnd,
        ?int $notificationLimit,
        ?int $sendRatePerMinute,
        ?int $notificationsUsed,
        public readonly ?string $requestId = null,
    ) {
        parent::__construct($plan, $status, $periodStart, $periodEnd, $cancelAtPeriodEnd, $notificationLimit, $sendRatePerMinute, $notificationsUsed);
    }

    /** @param array<mixed> $d */
    public static function fromResponse(array $d, ?string $requestId): self
    {
        return new self(...[...self::args($d), $requestId]);
    }
}
