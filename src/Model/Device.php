<?php

declare(strict_types=1);

namespace Pushimo\Model;

/** A phone linked to the account. */
final class Device
{
    public function __construct(
        /** Device id (dev_…), usable in the `devices` send parameter. */
        public readonly string $id,
        public readonly string $name,
        /** android or ios. */
        public readonly string $platform,
        public readonly ?string $model,
        /** True when a send reaches this phone right now. There is no online status. */
        public readonly bool $pushEnabled,
    ) {
    }

    /** @param array<mixed> $d */
    public static function fromArray(array $d): self
    {
        return new self(
            Values::str($d['id'] ?? null) ?? '',
            Values::str($d['name'] ?? null) ?? '',
            Values::str($d['platform'] ?? null) ?? '',
            Values::str($d['model'] ?? null),
            (bool) ($d['push_enabled'] ?? false),
        );
    }
}
