<?php

return [
    // Webhook (Pattern A): shared secret the sender puts in X-Ingest-Token.
    'ingest_token' => env('CAR_INGEST_TOKEN'),

    // Feed (both patterns): your private site API key for the gateway.
    'gateway_key' => env('R2_GATEWAY_KEY'),

    // Poll (Pattern B): the stable latest.json pointer for your module.
    'latest_url' => env(
        'CAR_INGEST_LATEST_URL',
        'https://car-data-gateway.ama89999.workers.dev/lotte/latest.json'
    ),
];
