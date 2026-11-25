<?php

declare(strict_types=1);

namespace Pushimo\Exception;

use Pushimo\Model\Quota;

/**
 * Base class of every error thrown by the SDK.
 *
 * `getMessage()` is the API's own message when there is one: plain English, safe to show.
 */
class PushimoException extends \RuntimeException
{
    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly ?int $httpStatus = null,
        public readonly array $details = [],
        public readonly ?string $requestId = null,
        public readonly ?int $retryAfter = null,
        public readonly ?Quota $quota = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /** The field the error is about (`details.field`), when the API or the SDK named one. */
    public function getField(): ?string
    {
        $field = $this->details['field'] ?? null;

        return \is_string($field) ? $field : null;
    }
}
