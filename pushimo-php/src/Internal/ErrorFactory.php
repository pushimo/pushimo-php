<?php

declare(strict_types=1);

namespace Pushimo\Internal;

use Pushimo\Exception;
use Pushimo\Http\Response;
use Pushimo\Model\Quota;

/** Maps an HTTP error response to the matching exception (CONFORMANCE.md §6). @internal */
final class ErrorFactory
{
    /** @param array<mixed>|null $json */
    public static function fromResponse(Response $response, ?array $json, ?string $requestId): Exception\PushimoException
    {
        $status = $response->status;
        $error = \is_array($json['error'] ?? null) ? $json['error'] : null;
        $code = \is_string($error['code'] ?? null) ? $error['code'] : 'http_' . $status;
        $message = \is_string($error['message'] ?? null) ? $error['message'] : self::fallbackMessage($status);
        /** @var array<string, mixed> $details */
        $details = \is_array($error['details'] ?? null) ? $error['details'] : [];

        $retryAfter = null;
        $header = $response->header('retry-after');
        if ($header !== null && ctype_digit($header)) {
            $retryAfter = (int) $header;
        } elseif (\is_int($details['retry_after'] ?? null)) {
            $retryAfter = $details['retry_after'];
        }

        $class = match (true) {
            \in_array($status, [400, 413, 422], true) => Exception\ValidationException::class,
            $status === 401 => Exception\AuthenticationException::class,
            $status === 402 => Exception\QuotaExceededException::class,
            $status === 403 => Exception\PermissionDeniedException::class,
            \in_array($status, [404, 405], true) => Exception\NotFoundException::class,
            $status === 409 => Exception\ConflictException::class,
            $status === 429 => Exception\RateLimitException::class,
            $status >= 500 => Exception\ServerException::class,
            default => Exception\PushimoException::class,
        };

        return new $class($message, $code, $status, $details, $requestId, $retryAfter, Quota::fromHeaders($response->headers));
    }

    private static function fallbackMessage(int $status): string
    {
        return $status >= 500
            ? "Pushimo is having a problem right now (HTTP {$status}). Please try again in a minute."
            : "The request failed with HTTP {$status}.";
    }
}
