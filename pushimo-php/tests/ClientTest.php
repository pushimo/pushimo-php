<?php

declare(strict_types=1);

namespace Pushimo\Tests;

use PHPUnit\Framework\TestCase;
use Pushimo\Client;
use Pushimo\Exception\AuthenticationException;
use Pushimo\Exception\ConfigurationException;
use Pushimo\Exception\PushimoException;
use Pushimo\Priority;

final class ClientTest extends TestCase
{
    private const KEY = 'pak_live_0123456789abcdefghijABCDEFGHIJ01';

    protected function tearDown(): void
    {
        putenv('PUSHIMO_API_KEY');
    }

    private static function ok(): array
    {
        return ['status' => 202, 'headers' => [], 'body' => ['data' => ['id' => 'ntf_x', 'source_id' => 'src_x', 'status' => 'queued', 'deduplicated' => false]]];
    }

    public function testReadsKeyFromEnvironment(): void
    {
        putenv('PUSHIMO_API_KEY=' . self::KEY);
        $t = new MockTransport([self::ok()]);
        (new Client(null, ['transport' => $t, 'source' => 'Env']))->send(['title' => 'Hi']);
        self::assertSame('Bearer ' . self::KEY, $t->requests[0]->headers['Authorization']);
    }

    public function testExplicitKeyWinsOverEnvironment(): void
    {
        putenv('PUSHIMO_API_KEY=pak_live_other');
        $t = new MockTransport([self::ok()]);
        (new Client(self::KEY, ['transport' => $t, 'source' => 'S']))->send(['title' => 'Hi']);
        self::assertSame('Bearer ' . self::KEY, $t->requests[0]->headers['Authorization']);
    }

    public function testPriorityEnumAndAppInfo(): void
    {
        $t = new MockTransport([self::ok()]);
        $client = new Client(self::KEY, ['transport' => $t, 'source' => 'S', 'app_info' => 'my-app/2.1']);
        $client->send(['title' => 'Hi', 'priority' => Priority::High]);
        self::assertSame('high', json_decode((string) $t->requests[0]->body, true)['priority']);
        self::assertMatchesRegularExpression('#^pushimo-php/\d+\.\d+\.\d+ my-app/2\.1$#', $t->requests[0]->headers['X-Pushimo-Client']);
    }

    public function testEmptyMetadataIsSentAsObject(): void
    {
        $t = new MockTransport([self::ok()]);
        (new Client(self::KEY, ['transport' => $t, 'source' => 'S']))->send(['title' => 'Hi', 'metadata' => []]);
        self::assertStringContainsString('"metadata":{}', (string) $t->requests[0]->body);
    }

    public function testNewIdempotencyKeyPerSend(): void
    {
        $t = new MockTransport([self::ok(), self::ok()]);
        $client = new Client(self::KEY, ['transport' => $t, 'source' => 'S']);
        $client->send(['title' => 'A']);
        $client->send(['title' => 'B']);
        self::assertNotSame($t->requests[0]->headers['Idempotency-Key'], $t->requests[1]->headers['Idempotency-Key']);
    }

    public function testInvalidUtf8IsRejectedLocally(): void
    {
        $t = new MockTransport([]);
        try {
            (new Client(self::KEY, ['transport' => $t, 'source' => 'S']))->send(['title' => "\xC3\x28"]);
            self::fail('expected ValidationException');
        } catch (PushimoException $e) {
            self::assertSame('title', $e->getField());
        }
        self::assertCount(0, $t->requests);
    }

    public function testKeyNeverAppearsInDumpsOrErrors(): void
    {
        $t = new MockTransport([['status' => 401, 'headers' => [], 'body' => ['error' => ['code' => 'invalid_api_key', 'message' => 'API key missing or not recognised.']]]]);
        $client = new Client(self::KEY, ['transport' => $t, 'source' => 'S']);
        self::assertStringNotContainsString(self::KEY, print_r($client, true));
        ob_start();
        var_dump($client);
        self::assertStringNotContainsString(self::KEY, (string) ob_get_clean());
        self::assertStringNotContainsString(self::KEY, print_r($t, true));
        try {
            $client->send(['title' => 'Hi']);
        } catch (AuthenticationException $e) {
            self::assertStringNotContainsString(self::KEY, (string) $e);
            self::assertStringNotContainsString(self::KEY, print_r($e, true));
        }
    }

    public function testClientCannotBeSerialized(): void
    {
        $this->expectException(\LogicException::class);
        serialize(new Client(self::KEY, ['transport' => new MockTransport([])]));
    }

    public function testRejectsInvalidTimeout(): void
    {
        $this->expectException(ConfigurationException::class);
        new Client(self::KEY, ['timeout' => 0]);
    }
}
