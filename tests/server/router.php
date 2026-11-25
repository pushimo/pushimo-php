<?php

declare(strict_types=1);

// Local HTTP server for CurlTransportTest (php -S). Never used against the real API.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/slow/')) {
    sleep(3);
}
if (str_starts_with($path, '/redirect/')) {
    header('Location: http://127.0.0.1:1/elsewhere', true, 302);
    exit;
}
$headers = [];
foreach ($_SERVER as $k => $v) {
    if (str_starts_with($k, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
    }
}
http_response_code($_SERVER['REQUEST_METHOD'] === 'POST' ? 202 : 200);
header('Content-Type: application/json; charset=utf-8');
header('X-Request-Id: req_local');
header('X-Pushimo-Quota-Limit: 1000');
header('X-Pushimo-Quota-Remaining: 999');
header('X-Pushimo-Quota-Reset: 2026-12-01T00:00:00.000Z');
echo json_encode(['data' => [
    'id' => 'ntf_01JD3K8Z9Q4W5E6R7T8Y9V0A1B', 'source_id' => 'src_01JD3K8Z9Q4W5E6R7T8Y9V0A1C',
    'status' => 'queued', 'deduplicated' => false, 'devices' => 1,
    'echo' => ['method' => $_SERVER['REQUEST_METHOD'], 'path' => $path, 'headers' => $headers, 'body' => file_get_contents('php://input')],
]]);
