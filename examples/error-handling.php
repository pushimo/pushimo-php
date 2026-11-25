<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Pushimo\Client;
use Pushimo\Exception;

$pushimo = new Client(null, ['source' => 'Backups', 'timeout' => 5, 'max_retries' => 3]);

try {
    $pushimo->send(['title' => 'Backup done', 'message' => '3.2 GB in 4 min', 'priority' => 'low']);
} catch (Exception\ValidationException $e) {
    // A parameter is wrong. getField() names it.
    error_log("Invalid {$e->getField()}: {$e->getMessage()}");
} catch (Exception\QuotaExceededException $e) {
    // Monthly limit reached. Not retried. resets_at tells when it resets.
    error_log('Quota reached, resets at ' . ($e->details['resets_at'] ?? '?'));
} catch (Exception\RateLimitException $e) {
    // Still rate limited after the automatic retries.
    error_log("Rate limited, retry in {$e->retryAfter} s");
} catch (Exception\AuthenticationException | Exception\PermissionDeniedException $e) {
    // Wrong, revoked or rotated key, or suspended account.
    error_log("Check your API key: {$e->getMessage()}");
} catch (Exception\ConnectionException $e) {
    // Network failure or timeout, after the automatic retries.
    error_log("Pushimo unreachable: {$e->getMessage()}");
} catch (Exception\PushimoException $e) {
    error_log("Pushimo error {$e->errorCode}: {$e->getMessage()} (request {$e->requestId})");
}
