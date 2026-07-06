# Laravel receiver

Drop-in Laravel implementation of the ingest contract — both patterns.

## Files
| File | Role |
|---|---|
| `database/migrations/2026_07_06_000000_create_cars_table.php` | `cars` table, unique `car_id` |
| `app/Models/Car.php` | Eloquent model; `images`/`markers` cast to array |
| `app/Services/CarIngestor.php` | Fetch feed (with `X-API-Key`) → upsert on `car_ids` |
| `app/Http/Controllers/CarIngestController.php` | Pattern A webhook — token-authed, ack-fast, import async |
| `app/Console/Commands/PollCarFeed.php` | Pattern B — `php artisan cars:poll` |
| `config/car_ingest.php` | reads `CAR_INGEST_TOKEN`, `R2_GATEWAY_KEY`, `CAR_INGEST_LATEST_URL` |
| `routes/snippets.php` | route + CSRF-exempt + schedule + `.env` lines to copy |

## Install
1. Copy the `app/`, `config/`, and `database/` files into your app (same paths).
2. Add the three `.env` values and the route/schedule lines from `routes/snippets.php`.
3. `php artisan migrate`
4. **Poll (recommended on shared hosting):** `php artisan cars:poll` — then schedule it hourly.
   **Webhook:** give the sender your `POST /ingest/r2/` URL and the shared token.

Upsert is keyed on `car_ids`, idempotent, and ignores unknown fields — safe to
receive the same file twice and safe as the schema grows.
