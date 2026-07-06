<?php

// ─────────────────────────────────────────────────────────────────────────────
// SNIPPETS — copy these lines into your app's real route files.
// This file is documentation, not something you register as-is.
// ─────────────────────────────────────────────────────────────────────────────

// 1) routes/web.php  — the webhook endpoint (Pattern A)
//
//    use App\Http\Controllers\CarIngestController;
//    Route::post('/ingest/r2/', [CarIngestController::class, 'store']);
//
//    The endpoint is token-authed, not session-authed, so exclude it from CSRF:
//
//    Laravel 11+  — bootstrap/app.php, inside ->withMiddleware(function ($m) {
//        $m->validateCsrfTokens(except: ['ingest/r2', 'ingest/r2/*']);
//    })
//
//    Laravel 10   — app/Http/Middleware/VerifyCsrfToken.php
//        protected $except = ['ingest/r2', 'ingest/r2/*'];


// 2) routes/console.php  — schedule the poller (Pattern B, Laravel 11+)
//
//    use Illuminate\Support\Facades\Schedule;
//    Schedule::command('cars:poll --variant=pdf')->hourly()->withoutOverlapping();
//
//    Laravel 10 — put it in app/Console/Kernel.php@schedule instead:
//        $schedule->command('cars:poll --variant=pdf')->hourly()->withoutOverlapping();
//
//    On shared hosting, add ONE OS cron entry so the scheduler ticks:
//        * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1


// 3) .env  — the three values config/car_ingest.php reads
//
//    CAR_INGEST_TOKEN=<shared token from the sender>            # webhook only
//    R2_GATEWAY_KEY=k_yoursite_1a2b3c...                        # your private feed key
//    CAR_INGEST_LATEST_URL=https://car-data-gateway.ama89999.workers.dev/lotte/latest.json
