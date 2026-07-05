<?php
// Car-data ingest receiver — plain PHP (webhook, Pattern A). No framework.
// Point your server so POST /ingest/r2/ hits this file.
// Set INGEST_TOKEN in the environment (or replace getenv below).

$expected = getenv('INGEST_TOKEN') ?: '';
$got = $_SERVER['HTTP_X_INGEST_TOKEN'] ?? '';
if ($expected === '' || !hash_equals($expected, $got)) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true) ?: [];
$r2_url = trim($body['r2_url'] ?? '');
if ($r2_url === '') {
    http_response_code(400);
    echo json_encode(['error' => 'r2_url required']);
    exit;
}

// Ack fast, then import (flush so the client isn't held open).
echo json_encode(['ok' => true, 'status' => 'started', 'r2_url' => $r2_url]);
if (function_exists('fastcgi_finish_request')) { fastcgi_finish_request(); }

// The feed is private — send the API key. (Harmless on public URLs.)
$gateway_key = getenv('R2_GATEWAY_KEY') ?: '';
$ctx = stream_context_create(['http' => ['header' =>
    $gateway_key !== '' ? "X-API-Key: $gateway_key\r\n" : '']]);
$cars = json_decode(file_get_contents($r2_url, false, $ctx), true) ?: [];
foreach ($cars as $car) {
    upsert_car($car);
}
error_log('[ingest] upserted ' . count($cars) . " cars from $r2_url");

// ── Replace with your DB. Upsert on car_ids. ────────────────────────────────
function upsert_car(array $car): void {
    $row = [
        'car_id'           => $car['car_ids'] ?? '',
        'vin'              => $car['car_identifire'] ?? ($car['vin'] ?? ''),
        'title'            => $car['title'] ?? '',
        'year'             => $car['year'] ?? null,
        'make'             => $car['make_en'] ?? ($car['make'] ?? ''),
        'model'            => $car['models_en'] ?? ($car['models'] ?? ''),
        'price'            => $car['price'] ?? 0,
        'mileage'          => (int) preg_replace('/\D/', '', (string)($car['mileage'] ?? '')),
        'fuel'             => $car['fuel_en'] ?? ($car['fuel'] ?? ''),
        'color'            => $car['color_en'] ?? ($car['color'] ?? ''),
        'images'           => json_encode($car['images'] ?? []),            // store as JSON/text
        'inspection_image' => $car['inspection_image'] ?? '',
        'markers'          => json_encode($car['markers'] ?? (object)[]),   // JSON/text — markers
        'auction_date'     => $car['auction_date'] ?? '',
    ];
    // Example (PDO/MySQL):
    //   INSERT INTO cars (...) VALUES (...) ON DUPLICATE KEY UPDATE ...
    // TODO: your upsert here
}
