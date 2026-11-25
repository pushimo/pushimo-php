<?php

declare(strict_types=1);

namespace Pushimo\Http;

/**
 * Sends one HTTP request. Implement it to use your own HTTP stack.
 *
 * A transport must not follow redirects, must verify TLS, and must throw
 * TransportException for network failures and timeouts (never return a fake response).
 */
interface Transport
{
    /**
     * @throws TransportException
     */
    public function send(Request $request, float $timeout, float $connectTimeout): Response;
}
