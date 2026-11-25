<?php

declare(strict_types=1);

// Usage: PUSHIMO_API_KEY=pak_live_… php examples/account.php

require __DIR__ . '/../vendor/autoload.php';

use Pushimo\Client;

$pushimo = new Client();

$account = $pushimo->account();
printf("%s, plan %s: %d of %d notifications used this period.\n", $account->name, $account->planName, $account->entitlements->notificationsUsed ?? 0, $account->entitlements->notificationLimit ?? 0);

foreach ($account->devices as $device) {
    printf("- %s (%s) %s %s\n", $device->name, $device->platform, $device->id, $device->pushEnabled ? '' : '[push off]');
}

// Send only to the first phone that can receive push.
$phones = array_values(array_filter($account->devices, static fn ($d) => $d->pushEnabled));
if ($phones !== []) {
    $pushimo->send(['source' => 'Scripts', 'title' => 'Only on ' . $phones[0]->name, 'devices' => [$phones[0]->id]]);
}

$usage = $pushimo->usage();
printf("Period ends %s.\n", $usage->periodEnd?->format('Y-m-d') ?? 'n/a');
