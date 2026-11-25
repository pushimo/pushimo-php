<?php

declare(strict_types=1);

namespace Pushimo\Http;

/** Thrown by a Transport when no HTTP response was received. */
final class TransportException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $timedOut = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
