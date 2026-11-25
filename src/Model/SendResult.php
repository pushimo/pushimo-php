<?php

declare(strict_types=1);

namespace Pushimo\Model;

/**
 * Result of a send: the notification was accepted and queued for delivery.
 * It does not mean the phones have received it.
 */
final class SendResult
{
    public function __construct(
        /** Notification id (ntf_…). */
        public readonly string $id,
        /** Source id (src_…). */
        public readonly string $sourceId,
        /** Always "queued". */
        public readonly string $status,
        /** True when a dedupe_key matched an earlier send: nothing new was sent or counted. */
        public readonly bool $deduplicated,
        /** Number of phones the notification was queued for (can be 0). */
        public readonly ?int $devices,
        public readonly ?Quota $quota,
        public readonly ?RateLimit $rateLimit,
        public readonly ?string $requestId,
    ) {
    }

    /**
     * @param array<mixed>          $data
     * @param array<string, string> $headers
     */
    public static function fromResponse(array $data, array $headers, ?string $requestId): self
    {
        return new self(
            Values::str($data['id'] ?? null) ?? '',
            Values::str($data['source_id'] ?? null) ?? '',
            Values::str($data['status'] ?? null) ?? 'queued',
            (bool) ($data['deduplicated'] ?? false),
            isset($data['devices']) && \is_int($data['devices']) ? $data['devices'] : null,
            Quota::fromHeaders($headers),
            RateLimit::fromHeaders($headers),
            $requestId,
        );
    }
}
