<?php

declare(strict_types=1);

namespace Pushimo\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pushimo\Client;
use Pushimo\Exception\PushimoException;
use Pushimo\Model\Account;
use Pushimo\Model\Entitlements;
use Pushimo\Model\Quota;
use Pushimo\Model\SendResult;
use Pushimo\Model\Usage;

/** Runs the shared fixtures (spec/fixtures/cases.json, CONFORMANCE.md). */
final class ConformanceTest extends TestCase
{
    private const UUID4 = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function cases(): array
    {
        $fixtures = json_decode((string) file_get_contents(__DIR__ . '/fixtures/cases.json'), true, 512, JSON_THROW_ON_ERROR);
        $out = [];
        foreach ($fixtures['cases'] as $case) {
            $out[$case['name']] = [$case, $fixtures['api_key']];
        }

        return $out;
    }

    /** @param array<string, mixed> $case */
    #[DataProvider('cases')]
    public function testCase(array $case, string $defaultKey): void
    {
        putenv('PUSHIMO_API_KEY');
        $transport = new MockTransport($case['responses'] ?? []);
        $sleeps = [];
        $c = $case['client'] ?? [];
        $options = ['transport' => $transport, 'sleep' => function (float $s) use (&$sleeps): void {
            $sleeps[] = $s;
        }];
        foreach (['source', 'base_url', 'max_retries'] as $k) {
            if (\array_key_exists($k, $c)) {
                $options[$k] = $c[$k];
            }
        }

        $result = null;
        $error = null;
        try {
            $client = new Client(\array_key_exists('api_key', $c) ? $c['api_key'] : $defaultKey, $options);
            $result = match ($case['operation']) {
                'construct' => null,
                'send' => $client->send($case['params'], $case['options'] ?? []),
                'account' => $client->account(),
                'usage' => $client->usage(),
            };
        } catch (PushimoException $e) {
            $error = $e;
        }

        if (isset($case['expect_error'])) {
            self::assertNotNull($error, 'expected an error');
            self::assertPartial($case['expect_error'], self::canonicalError($error), 'error');
        } else {
            self::assertNull($error, $error ? \get_class($error) . ': ' . $error->getMessage() : '');
        }
        if (isset($case['expect_result'])) {
            self::assertPartial($case['expect_result'], self::canonical($result), 'result');
        }
        if (isset($case['expect_attempts'])) {
            self::assertCount($case['expect_attempts'], $transport->requests, 'attempts');
        }
        if (isset($case['expect_sleeps'])) {
            self::assertSame(array_map('floatval', $case['expect_sleeps']), $sleeps, 'sleeps');
        }
        foreach ($transport->requests as $request) {
            self::checkRequest($case['expect_request'] ?? [], $request, $defaultKey);
        }
        if (!empty($case['expect_same_idempotency_key'])) {
            $keys = array_unique(array_map(static fn ($r) => $r->headers['Idempotency-Key'] ?? null, $transport->requests));
            self::assertCount(1, $keys, 'same Idempotency-Key on every attempt');
        }
    }

    /** @param array<string, mixed> $expect */
    private static function checkRequest(array $expect, \Pushimo\Http\Request $r, string $key): void
    {
        if (isset($expect['method'])) {
            self::assertSame($expect['method'], $r->method);
        }
        if (isset($expect['path'])) {
            self::assertSame($expect['path'], parse_url($r->url, PHP_URL_PATH));
            self::assertStringStartsWith('https://api.pushimo.com/', $r->url);
        }
        if (isset($expect['url'])) {
            self::assertSame($expect['url'], $r->url);
        }
        $headers = array_change_key_case($r->headers, CASE_LOWER);
        foreach ($expect['headers'] ?? [] as $name => $value) {
            $actual = $headers[strtolower($name)] ?? null;
            self::assertNotNull($actual, "header {$name}");
            match ($value) {
                '{{uuid}}' => self::assertMatchesRegularExpression(self::UUID4, $actual),
                '{{client}}' => self::assertMatchesRegularExpression('#^pushimo-php/\d+\.\d+\.\d+#', $actual),
                default => self::assertSame($value, $actual, "header {$name}"),
            };
        }
        foreach ($expect['headers_absent'] ?? [] as $name) {
            self::assertArrayNotHasKey(strtolower($name), $headers);
        }
        if (\array_key_exists('body', $expect)) {
            self::assertNotNull($r->body);
            self::assertSame($expect['body'], json_decode($r->body, true));
        }
    }

    /** @return array<string, mixed> */
    private static function canonicalError(PushimoException $e): array
    {
        $type = (new \ReflectionClass($e))->getShortName();

        return [
            'type' => str_replace('Exception', 'Error', $type),
            'code' => $e->errorCode,
            'http_status' => $e->httpStatus,
            'field' => $e->getField(),
            'retry_after' => $e->retryAfter,
            'request_id' => $e->requestId,
            'message' => $e->getMessage(),
            'quota' => self::quota($e->quota),
        ];
    }

    private static function canonical(mixed $r): mixed
    {
        return match (true) {
            $r instanceof SendResult => [
                'id' => $r->id, 'source_id' => $r->sourceId, 'status' => $r->status,
                'deduplicated' => $r->deduplicated, 'devices' => $r->devices,
                'quota' => self::quota($r->quota),
                'rate_limit' => $r->rateLimit ? ['limit' => $r->rateLimit->limit, 'remaining' => $r->rateLimit->remaining, 'reset' => $r->rateLimit->reset] : null,
                'request_id' => $r->requestId,
            ],
            $r instanceof Account => [
                'account' => ['id' => $r->id, 'name' => $r->name, 'email' => $r->email],
                'plan' => ['key' => $r->planKey, 'name' => $r->planName, 'paid' => $r->paid],
                'entitlements' => self::entitlements($r->entitlements),
                'devices' => ['limit' => $r->deviceLimit, 'used' => $r->devicesUsed, 'list' => array_map(static fn ($d) => [
                    'id' => $d->id, 'name' => $d->name, 'platform' => $d->platform, 'model' => $d->model, 'push_enabled' => $d->pushEnabled,
                ], $r->devices)],
                'history_days' => $r->historyDays,
                'upgrade_url' => $r->upgradeUrl,
                'request_id' => $r->requestId,
            ],
            $r instanceof Usage => self::entitlements($r) + ['request_id' => $r->requestId],
            default => $r,
        };
    }

    /** @return array<string, mixed> */
    private static function entitlements(Entitlements $e): array
    {
        return [
            'plan' => $e->plan, 'status' => $e->status,
            'period_start' => self::time($e->periodStart), 'period_end' => self::time($e->periodEnd),
            'cancel_at_period_end' => $e->cancelAtPeriodEnd,
            'limits' => ['notifications' => $e->notificationLimit, 'send_rate_per_minute' => $e->sendRatePerMinute],
            'usage' => ['notifications' => $e->notificationsUsed],
        ];
    }

    /** @return array<string, mixed>|null */
    private static function quota(?Quota $q): ?array
    {
        return $q ? ['limit' => $q->limit, 'remaining' => $q->remaining, 'reset' => self::time($q->reset)] : null;
    }

    private static function time(?\DateTimeImmutable $t): ?string
    {
        return $t?->format('Y-m-d\TH:i:s.v\Z');
    }

    private static function assertPartial(mixed $expected, mixed $actual, string $path): void
    {
        if (\is_array($expected) && !array_is_list($expected)) {
            self::assertIsArray($actual, $path);
            foreach ($expected as $k => $v) {
                self::assertPartial($v, $actual[$k] ?? null, "{$path}.{$k}");
            }
        } elseif (\is_array($expected)) {
            self::assertIsArray($actual, $path);
            self::assertCount(\count($expected), $actual, $path);
            foreach ($expected as $i => $v) {
                self::assertPartial($v, $actual[$i], "{$path}[{$i}]");
            }
        } else {
            self::assertSame($expected, $actual, $path);
        }
    }
}
