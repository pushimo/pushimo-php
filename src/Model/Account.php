<?php

declare(strict_types=1);

namespace Pushimo\Model;

/** Result of GET /v1/account: the account behind the API key, its API plan, usage and phones. */
final class Account
{
    /**
     * @param list<Device> $devices
     */
    public function __construct(
        /** Account id (acc_…). */
        public readonly string $id,
        public readonly string $name,
        public readonly string $email,
        /** Plan key, e.g. "api_free". */
        public readonly string $planKey,
        /** Plan display name, e.g. "API Free". */
        public readonly string $planName,
        public readonly bool $paid,
        public readonly Entitlements $entitlements,
        public readonly ?int $deviceLimit,
        public readonly ?int $devicesUsed,
        /** Up to 50 phones, most recently seen first. */
        public readonly array $devices,
        public readonly ?int $historyDays,
        public readonly ?string $upgradeUrl,
        public readonly ?string $requestId,
    ) {
    }

    /** @param array<mixed> $d */
    public static function fromArray(array $d, ?string $requestId): self
    {
        $account = \is_array($d['account'] ?? null) ? $d['account'] : [];
        $plan = \is_array($d['plan'] ?? null) ? $d['plan'] : [];
        $devices = \is_array($d['devices'] ?? null) ? $d['devices'] : [];
        $list = [];
        foreach (\is_array($devices['list'] ?? null) ? $devices['list'] : [] as $item) {
            if (\is_array($item)) {
                $list[] = Device::fromArray($item);
            }
        }

        return new self(
            Values::str($account['id'] ?? null) ?? '',
            Values::str($account['name'] ?? null) ?? '',
            Values::str($account['email'] ?? null) ?? '',
            Values::str($plan['key'] ?? null) ?? '',
            Values::str($plan['name'] ?? null) ?? '',
            (bool) ($plan['paid'] ?? false),
            Entitlements::fromArray(\is_array($d['entitlements'] ?? null) ? $d['entitlements'] : []),
            Values::int($devices['limit'] ?? null),
            Values::int($devices['used'] ?? null),
            $list,
            Values::int($d['history_days'] ?? null),
            Values::str($d['upgrade_url'] ?? null),
            $requestId,
        );
    }
}
