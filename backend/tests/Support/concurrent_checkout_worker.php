<?php

declare(strict_types=1);

use Illuminate\\Contracts\\Http\\Kernel;
use Illuminate\\Http\\Request;

[$script, $barrier, $idempotencyKey, $encodedPayload] = $argv;
$deadline = microtime(true) + 20;

while (! is_file($barrier)) {
    if (microtime(true) >= $deadline) {
        fwrite(STDERR, "Timed out waiting for concurrent checkout barrier.\n");
        exit(2);
    }

    usleep(1000);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$payload = json_decode(base64_decode($encodedPayload, true), true, 512, JSON_THROW_ON_ERROR);
$request = Request::create(
    '/api/v1/orders',
    'POST',
    [],
    [],
    [],
    [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_IDEMPOTENCY_KEY' => $idempotencyKey,
    ],
    json_encode($payload, JSON_THROW_ON_ERROR),
);

$response = $kernel->handle($request);
echo json_encode([
    'status' => $response->getStatusCode(),
    'body' => json_decode($response->getContent(), true),
], JSON_THROW_ON_ERROR)."\n";
$kernel->terminate($request, $response);
