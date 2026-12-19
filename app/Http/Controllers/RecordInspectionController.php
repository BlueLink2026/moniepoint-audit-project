<?php

namespace App\Http\Controllers;

use App\Exceptions\BigQueryUnavailableException;
use App\Services\RecordInspectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class RecordInspectionController extends Controller
{
    public function __construct(
        private readonly RecordInspectionService $inspector,
    ) {}

    public function inspect(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'max:64'],
            'id' => ['nullable', 'string', 'max:160'],
            'context' => ['nullable', 'array'],
        ]);

        try {
            $payload = $this->inspector->inspect(
                $validated['type'],
                (string) ($validated['id'] ?? ''),
                is_array($validated['context'] ?? null) ? $validated['context'] : [],
            );

            return response()->json(['ok' => true] + $payload);
        } catch (BigQueryUnavailableException $e) {
            return response()->json([
                'ok' => false,
                'error' => 'bigquery_unavailable',
                'message' => $e->getMessage(),
            ], 503);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => 'inspection_failed',
                'message' => 'Unable to load record details right now. Please try refreshing.',
            ], 422);
        }
    }
}
