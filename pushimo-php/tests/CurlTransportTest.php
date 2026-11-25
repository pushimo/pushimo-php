<?php

declare(strict_types=1);

namespace Pushimo\Tests;

use PHPUnit\Framework\TestCase;
use Pushimo\Client;
use Pushimo\Exception\ConnectionException;
use Pushimo\Exception\NotFoundException;
use Pushimo\Exception\ServerException;
use Pushimo\Exception\TimeoutException;

/** The real cURL transport against a local php -S server (no network, no real API). */
final class CurlTransportTest extends TestCase
{
    private const KEY = 'pak_live_0123456789abcdefghijABCDEFGHIJ01';
    /** @var resource|null */
    private static $server = null;
    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        $sock = stream_socket_server('tcp://127.0.0.1:0');
        self::$port = (int) substr((string) stream_socket_get_name($sock, false), strrpos((string) stream_socket_get_name($sock, false), ':') + 1);
        fclose($sock);
        $cmd = [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/server/router.php'];
        self::$server = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        for ($i = 0; $i < 50; ++$i) {
            $c = @fsockopen('127.0.0.1', self::$port);
            if ($c) {
                fclose($c);

                return;
            }
            usleep(100_000);
        }
        self::fail('local server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            proc_terminate(self::$server);
        }
    }

    private function client(string $prefix = '', array $options = []): Client
    {
        return new Client(self::KEY, $options + ['base_url' => 'http://127.0.0.1:' . self::$port . $prefix . '/v1/', 'source' => 'Local', 'sleep' => static fn () => null]);
    }

    public function testSendOverHttp(): void
    {
        $result = $this->client()->send(['title' => 'Café ✅', 'message' => "two\nlines"]);
        self::assertSame('ntf_01JD3K8Z9Q4W5E6R7T8Y9V0A1B', $result->id);
        self::assertSame(1, $result->devices);
        self::assertSame(999, $result->quota?->remaining);
        self::assertSame('2026-12-01', $result->quota?->reset?->format('Y-m-d'));
        self::assertSame('req_local', $result->requestId);
    }

    public function testHeadersAndBodyOnTheWire(): void
    {
        $t = new \Pushimo\Http\CurlTransport();
        $req = new \Pushimo\Http\Request('POST', 'http://127.0.0.1:' . self::$port . '/v1/push', [
            'Authorization' => 'Bearer ' . self::KEY, 'Content-Type' => 'application/json', 'Idempotency-Key' => 'k1',
        ], '{"title":"Café"}');
        $echo = json_decode($t->send($req, 5, 5)->body, true)['data']['echo'];
        self::assertSame('POST', $echo['method']);
        self::assertSame('Bearer ' . self::KEY, $echo['headers']['authorization']);
        self::assertSame('k1', $echo['headers']['idempotency-key']);
        self::assertSame('{"title":"Café"}', $echo['body']);
    }

    public function testTimeout(): void
    {
        $start = microtime(true);
        try {
            $this->client('/slow', ['timeout' => 0.5, 'max_retries' => 0])->usage();
            self::fail('expected TimeoutException');
        } catch (TimeoutException $e) {
            self::assertSame('timeout', $e->errorCode);
        }
        self::assertLessThan(2.5, microtime(true) - $start);
    }

    public function testConnectionRefused(): void
    {
        $this->expectException(ConnectionException::class);
        (new Client(self::KEY, ['base_url' => 'http://127.0.0.1:1/v1/', 'max_retries' => 0]))->usage();
    }

    public function testRedirectsAreNotFollowed(): void
    {
        try {
            $this->client('/redirect', ['max_retries' => 0])->usage();
            self::fail('expected an error');
        } catch (ServerException | NotFoundException | \Pushimo\Exception\PushimoException $e) {
            self::assertSame(302, $e->httpStatus);
            self::assertSame('http_302', $e->errorCode);
        }
    }
}
