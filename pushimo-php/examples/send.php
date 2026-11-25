<?php

declare(strict_types=1);

// Usage: PUSHIMO_API_KEY=pak_live_… php examples/send.php

require __DIR__ . '/../vendor/autoload.php';

use Pushimo\Client;
use Pushimo\Exception\PushimoException;
use Pushimo\Priority;

$pushimo = new Client(null, ['source' => 'Shop']);

try {
    $result = $pushimo->send([
        'title' => 'New order #1042',
        'message' => "Maria ordered 3 items\nTotal: €84.00",
        'priority' => Priority::High,
        'url' => 'https://shop.example.com/admin/orders/1042',
        'metadata' => ['order_id' => '1042', 'total' => '84.00'],
        // Same key within 24 h: the original result comes back and nothing is sent twice.
        'dedupe_key' => 'order-1042-created',
    ]);
    printf("Queued %s for %d phone(s). Quota left: %s\n", $result->id, $result->devices ?? 0, $result->quota?->remaining ?? 'n/a');
} catch (PushimoException $e) {
    fprintf(STDERR, "Pushimo error %s (%s): %s\n", $e->errorCode, $e->httpStatus ?? '-', $e->getMessage());
    exit(1);
}
