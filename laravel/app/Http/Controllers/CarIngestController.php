<?php

namespace App\Http\Controllers;

use App\Services\CarIngestor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Pattern A — webhook receiver. The sender POSTs here when a new export
 * publishes, handing us the gateway URL of the file.
 *
 *   POST /ingest/r2/
 *   Header: X-Ingest-Token: <SHARED_TOKEN>
 *   Body:   { "r2_url": "https://…gateway…/lotte/detail_json_…_pdf.json" }
 */
class CarIngestController extends Controller
{
    public function store(Request $request, CarIngestor $ingestor): JsonResponse
    {
        // 1. Auth — constant-time compare the shared token.
        $expected = (string) config('car_ingest.ingest_token');
        $got = (string) $request->header('X-Ingest-Token', '');
        if ($expected === '' || ! hash_equals($expected, $got)) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        // 2. Validate the payload.
        $r2Url = trim((string) $request->input('r2_url', ''));
        if ($r2Url === '' || ! filter_var($r2Url, FILTER_VALIDATE_URL)) {
            return response()->json(['error' => 'r2_url required'], 400);
        }

        // 3. Ack fast, import async. afterResponse() runs the import once the
        //    HTTP response is flushed — no queue worker needed (great on shared
        //    hosting). Swap for dispatch()->onQueue() if you run a worker.
        dispatch(function () use ($ingestor, $r2Url) {
            try {
                $ingestor->importFromUrl($r2Url);
            } catch (\Throwable $e) {
                Log::error('[ingest] failed for ' . $r2Url . ': ' . $e->getMessage());
            }
        })->afterResponse();

        return response()->json(['ok' => true, 'status' => 'started', 'r2_url' => $r2Url]);
    }
}
