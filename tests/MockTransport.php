<?php

declare(strict_types=1);

namespace Pushimo\Tests;

use Pushimo\Http\Request;
use Pushimo\Http\Response;
use Pushimo\Http\Transport;
use Pushimo\Http\TransportException;

/** Replays fixture responses in order and records every request. */
final class MockTransport implements Transport
{
    /** @var list<Request> */
    public array $requests = [];

    /** @param list<array<string, mixed>> $responses */
    public function __construct(private array $responses)
    {
    }

    public function send(Request $request, float $timeout, float $connectTimeout): Response
    {
        $this->requests[] = $request;
        $next = array_shift($this->responses);
        if ($next === null) {
            throw new \LogicException('MockTransport: no response left for ' . $request->method . ' ' . $request->url);
        }
        if (isset($next['transport'])) {
            throw new TransportException('simulated ' . $next['transport'], $next['transport'] === 'timeout');
        }
        $body = $next['raw_body'] ?? json_encode($next['body'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return new Response($next['status'], $next['headers'] ?? [], $body);
    }
}
