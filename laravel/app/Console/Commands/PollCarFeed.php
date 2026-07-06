<?php

namespace App\Console\Commands;

use App\Services\CarIngestor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Pattern B — poll (pull). No inbound endpoint or shared token needed, just the
 * API key. Fetch the stable latest.json pointer, follow a variant, upsert.
 * Schedule it (hourly) — see routes/console.php.
 *
 *   php artisan cars:poll --variant=pdf
 */
class PollCarFeed extends Command
{
    protected $signature = 'cars:poll {--variant=pdf : which file in latest.json.files to import}';

    protected $description = 'Poll the auction latest.json pointer and upsert cars';

    public function handle(CarIngestor $ingestor): int
    {
        $pointer = (string) config('car_ingest.latest_url');
        if ($pointer === '') {
            $this->error('Set CAR_INGEST_LATEST_URL in .env');
            return self::FAILURE;
        }

        $key = (string) config('car_ingest.gateway_key');
        $latest = Http::withHeaders($key !== '' ? ['X-API-Key' => $key] : [])
            ->timeout(30)
            ->retry(2, 500)
            ->get($pointer)
            ->throw()
            ->json();

        $variant = (string) $this->option('variant');
        $url = $latest['files'][$variant] ?? null;
        if (! $url) {
            $available = implode(', ', array_keys($latest['files'] ?? []));
            $this->error("variant '{$variant}' not in latest.json (have: {$available})");
            return self::FAILURE;
        }

        $count = $ingestor->importFromUrl($url);
        $this->info("upserted {$count} cars from {$latest['date']} ({$variant})");

        return self::SUCCESS;
    }
}
