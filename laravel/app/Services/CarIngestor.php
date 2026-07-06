<?php

namespace App\Services;

use App\Models\Car;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Fetches a feed JSON array from the R2 gateway (with the private API key)
 * and upserts every car on `car_ids`. Idempotent — the same file may arrive twice.
 */
class CarIngestor
{
    /** Fetch one feed URL and upsert its cars. Returns the count imported. */
    public function importFromUrl(string $r2Url): int
    {
        $key = (string) config('car_ingest.gateway_key');

        // The JSON feed is private — send the key. (Harmless on public URLs.)
        $cars = Http::withHeaders($key !== '' ? ['X-API-Key' => $key] : [])
            ->timeout(60)
            ->retry(2, 500)
            ->get($r2Url)
            ->throw()
            ->json() ?? [];

        foreach ($cars as $car) {
            $this->upsert($car);
        }

        Log::info('[ingest] upserted ' . count($cars) . " cars from {$r2Url}");

        return count($cars);
    }

    /** Upsert a single car object on `car_ids`. Unknown fields are ignored. */
    public function upsert(array $car): void
    {
        $carId = $car['car_ids'] ?? null;
        if (! $carId) {
            return; // no stable key — skip
        }

        Car::updateOrCreate(
            ['car_id' => $carId],
            [
                'vin'              => $car['car_identifire'] ?? ($car['vin'] ?? null),
                'title'            => $car['title'] ?? null,
                'year'             => $car['year'] ?? null,
                'make'             => $car['make_en'] ?? ($car['make'] ?? null),
                'model'            => $car['models_en'] ?? ($car['models'] ?? null),
                'price'            => $car['price'] ?? null,
                'price_krw'        => $car['price_krw'] ?? null,
                'mileage'          => (int) preg_replace('/\D/', '', (string) ($car['mileage'] ?? '')),
                'fuel'             => $car['fuel_en'] ?? ($car['fuel'] ?? null),
                'color'            => $car['color_en'] ?? ($car['color'] ?? null),
                'mission'          => $car['mission_en'] ?? null,
                'images'           => $car['images'] ?? [],
                'inspection_image' => $car['inspection_image'] ?? null,
                'markers'          => $car['markers'] ?? [],
                'auction_date'     => $car['auction_date'] ?? null,
                'auction_name'     => $car['auction_name'] ?? null,
            ]
        );
    }
}
