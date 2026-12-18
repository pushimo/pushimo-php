# Pushimo PHP SDK

The official PHP library for the [Pushimo](https://pushimo.com) API. Send notifications from your
PHP applications, scripts, cron jobs and servers to your own connected phones.

<p>
<picture>
  <source media="(prefers-color-scheme: dark)" srcset="assets/pushimo-php-demo-dark.svg">
  <img alt="PHP code sends a push through the Pushimo API to your phone" src="assets/pushimo-php-demo-light.svg" width="100%">
</picture>
</p>

```php
$pushimo = new Pushimo\Client('pak_live_…', ['source' => 'Shop']);
$pushimo->send(['title' => 'New order', 'message' => 'Order #1042, €84.00']);
```

- [Requirements](#requirements)
- [Installation](#installation)
- [Quick start](#quick-start)
- [Authentication](#authentication)
- [Sending notifications](#sending-notifications)
- [Account and usage](#account-and-usage)
- [Configuration](#configuration)
- [Error handling](#error-handling)
- [Retries and idempotency](#retries-and-idempotency)
- [Troubleshooting](#troubleshooting)
- [Compatibility](#compatibility)

## Features

- Sends notifications with every field the API supports: source, title, message, priority, tap URL,
  image, metadata, deduplication key and phone targeting.
- Reads the account, plan, usage and phones behind your API key.
- Typed results and typed exceptions for every API error.
- Safe automatic retries: one `Idempotency-Key` per send, so a retry never sends twice.
- No runtime dependencies besides ext-curl and ext-json.

## Requirements

- PHP 8.1 or later, with the `curl` and `json` extensions.
- A Pushimo account, the Pushimo app on at least one phone, and an API key from the
  [Pushimo dashboard](https://pushimo.com).

## Installation

```sh
composer require pushimo/pushimo-php
```

## Quick start

1. Create an API key in your Pushimo dashboard.
2. Store it in an environment variable:

   ```sh
   export PUSHIMO_API_KEY=pak_live_…
   ```

3. Send a notification:

   ```php
   <?php

   require 'vendor/autoload.php';

   $pushimo = new Pushimo\Client(null, ['source' => 'My app']);  // reads PUSHIMO_API_KEY

   $result = $pushimo->send([
       'title' => 'Deployment finished',
       'message' => 'v2.4.1 is live',
   ]);

   echo $result->id;  // ntf_…
   ```

The notification appears on every phone linked to your account.

## Authentication

The SDK authenticates with an **API key** (`pak_live_…`), sent as `Authorization: Bearer`.

- Create, rotate and revoke keys in the pushimo.com dashboard. A rotated key keeps working for 24 hours.
- Pass the key to the constructor, or leave it out and set `PUSHIMO_API_KEY`.
- Keep the key on the server side. Never put it in front-end code or a mobile app.
- Your **User Key** (`PUSHIMO-…`) only links phones and cannot send. A WordPress **site key**
  (`pwk_live_…`) only works in the Pushimo WordPress plugin. The client refuses both with a
  `ConfigurationException`.

## Sending notifications

```php
use Pushimo\Priority;

$result = $pushimo->send([
    'source' => 'Shop',                       // required here or as the client option
    'title' => 'New order #1042',             // required
    'message' => "Maria ordered 3 items\nTotal: €84.00",
    'priority' => Priority::High,             // or 'low' | 'normal' | 'high'
    'url' => 'https://shop.example.com/admin/orders/1042',
    'image_url' => 'https://shop.example.com/img/1042.png',
    'metadata' => ['order_id' => '1042'],
    'dedupe_key' => 'order-1042-created',
    'devices' => ['dev_01JD3K8Z9Q4W5E6R7T8Y9V0A1D'],
]);

$result->id;            // ntf_…
$result->sourceId;      // src_…
$result->status;        // "queued"
$result->deduplicated;  // true when dedupe_key matched an earlier send
$result->devices;       // phones it was queued for
$result->quota?->remaining;
$result->rateLimit?->remaining;
```

A successful send means Pushimo **accepted and queued** the notification. Delivery to the phones
happens right after, asynchronously. The API does not report per-phone delivery.

### Parameters

| Parameter | Type | Rules |
|---|---|---|
| `source` | string | **Required** (per send or as the `source` client option). 1–100 characters. Groups notifications in the app; created on first use. The Free plan allows 100 new source names per month. |
| `title` | string | **Required.** 1–250 characters, one line. |
| `message` | string | Up to 4,000 characters. Line breaks are kept. |
| `priority` | `Priority` or string | `low` (quiet), `normal` (default), `high` (heads-up alert with its own sound). |
| `url` | string | `http://` or `https://`, up to 2,048 characters. Opened when the notification is tapped. |
| `image_url` | string | `https://` only, up to 2,048 characters. |
| `metadata` | array | Up to 20 keys of 1–40 characters, string values up to 500 characters. Integers and booleans are converted to strings. |
| `dedupe_key` | string | Up to 128 characters. The same key within 24 hours returns the original result and sends nothing new. |
| `devices` | list of strings | Up to 20 phone ids (`dev_…`, from `account()`). Unknown ids are ignored; if none can receive push, every phone receives it. |

Formatting: `message` may use `<b>`/`<strong>`, `<i>`/`<em>`, `<u>`, `<p>`, `<br>` and `<a href="https://…">`
links (http/https only). Every other tag is removed by the API, and links show only their text in the apps.
The API also keeps a plain-text copy for lock screens. Length limits apply after that cleaning, so they are
checked by the API, not locally.
Lengths count Unicode characters, and UTF-8 text such as `Café ✅` or Arabic works as is.

One accepted send counts as one notification against your monthly quota, however many phones
receive it. Rejected and deduplicated sends are not counted.

## Account and usage

```php
$account = $pushimo->account();

$account->name;                          // account name
$account->planName;                      // "API Free"
$account->entitlements->notificationsUsed;
$account->entitlements->notificationLimit;

foreach ($account->devices as $device) {
    echo $device->id, ' ', $device->name, ' ', $device->pushEnabled ? 'ready' : 'push off', "\n";
}

$usage = $pushimo->usage();
$usage->notificationsUsed;
$usage->periodEnd;                       // DateTimeImmutable (UTC)
```

`pushEnabled` tells whether a send would reach that phone now. Pushimo does not report whether a
phone is online.

## Configuration

```php
$pushimo = new Pushimo\Client('pak_live_…', [
    'source' => 'Billing',       // default source for every send
    'timeout' => 10,             // seconds for the whole request (default 10)
    'connect_timeout' => 5,      // seconds to connect (default 5)
    'max_retries' => 2,          // extra attempts after a retryable failure (default 2, 0 disables)
    'app_info' => 'billing/3.2', // appended to the X-Pushimo-Client header
    'transport' => $myTransport, // a Pushimo\Http\Transport, to use your own HTTP stack
]);
```

`base_url` exists for local testing only and must be `https://` (or `http://localhost`).

## Error handling

Every exception extends `Pushimo\Exception\PushimoException`, which carries:
`getMessage()` (the API's message, safe to show), `errorCode`, `httpStatus`, `details`,
`getField()`, `requestId`, `retryAfter` and `quota`.

| Exception | When |
|---|---|
| `ValidationException` | A parameter is invalid (checked locally, or HTTP 400, 413, 422). `getField()` names it. |
| `AuthenticationException` | 401: the key is missing, malformed or unknown. |
| `PermissionDeniedException` | 403: key revoked or rotated more than 24 hours ago, account suspended, or wrong key type. |
| `QuotaExceededException` | 402: monthly quota used up. `details['resets_at']` says when it resets. |
| `RateLimitException` | 429 after the automatic retries. `retryAfter` is in seconds. |
| `ConflictException` | 409: the same request or `dedupe_key` is still being processed. |
| `NotFoundException` | 404 or 405, usually a wrong `base_url`. |
| `ServerException` | 5xx, or a response that could not be read. |
| `ConnectionException` | Network failure. `TimeoutException` extends it. |
| `ConfigurationException` | Invalid client options, missing key, or a User Key or site key. |

```php
try {
    $pushimo->send(['title' => 'Backup done']);
} catch (Pushimo\Exception\QuotaExceededException $e) {
    // Upgrade, or wait for $e->details['resets_at'].
} catch (Pushimo\Exception\PushimoException $e) {
    error_log("Pushimo {$e->errorCode}: {$e->getMessage()} (request {$e->requestId})");
}
```

## Retries and idempotency

- The SDK retries network errors, timeouts, 409, 429, 500, 502, 503 and 504, up to `max_retries`
  times, with exponential backoff. It waits `Retry-After` when the API sends it, and stops at once
  when that is more than 60 seconds.
- It never retries 400, 401, 402, 403, 404, 405, 413 or 422.
- Every `send()` carries an `Idempotency-Key`, the same one on each retry, so a retry after a timeout
  does not create a second notification or count twice. To reuse your own key across processes, pass
  `$pushimo->send($params, ['idempotency_key' => '…'])`.
- `dedupe_key` is different: it is your business key (for example `order-1042-created`). Any send with
  the same key in the next 24 hours, from any process, returns the original result with
  `deduplicated = true`.

## Troubleshooting

| Symptom | Check |
|---|---|
| `ConfigurationException: No API key` | Pass the key or set `PUSHIMO_API_KEY` for the PHP process (web servers and cron often have a different environment). |
| `AuthenticationException` | Copy the key again from the dashboard. It starts with `pak_live_`. |
| `PermissionDeniedException` with `api_key_revoked` | The key was revoked or rotated more than 24 hours ago. Use the new key. |
| `ValidationException` on `source` with code `unprocessable` | The Free plan's 100 new source names per month are used. Reuse a fixed source name instead of putting ids or dates in it. |
| `devices` is 0 in the result | No phone is linked to the account, or none has push enabled. Open the Pushimo app. |
| Notification accepted but not shown | Check notification permission for the Pushimo app and the source's settings in the app. |

Include `requestId` when you contact support.

## Compatibility

| SDK | Pushimo API | PHP |
|---|---|---|
| 1.x | v1, API 0.10.0 or later (contract v1.9) | 8.1 – 8.4 |

The SDK follows [Semantic Versioning](https://semver.org/). New optional API fields arrive in minor
releases. Unknown response fields are ignored, so older SDK versions keep working when the API grows.

## Documentation

- Pushimo docs: https://pushimo.com/docs/
- API base URL: `https://api.pushimo.com/v1/`

## Contributing and security

See [CONTRIBUTING.md](CONTRIBUTING.md). Report vulnerabilities privately as described in
[SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
