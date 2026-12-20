<?php

namespace App\Http\Controllers;

use App\Exceptions\BigQueryUnavailableException;
use App\Exceptions\UnsafeSqlException;
use App\Models\AuditTrailEvent;
use App\Services\GeminiAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class GeminiAiController extends Controller
{
    public function __construct(
        private readonly GeminiAuditService $geminiAudit,
    ) {}

    public function index(): View
    {
        $recentQueries = AuditTrailEvent::query()
            ->where('category', 'AI_QUERY')
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->unique(fn (AuditTrailEvent $ev): string => strtolower(trim((string) ($ev->chronicle_payload['additional']['fields']['prompt'] ?? $ev->action))))
            ->values();

        return view('audit.ai.index', [
            'recentQueries' => $recentQueries,
            'geminiConfigured' => filled(config('audit.gemini.api_key')),
            'geminiModel' => config('audit.gemini.model', 'gemini-2.5-flash'),
            'starterCards' => [
                [
                    'category' => 'Revenue Assurance',
                    'prompt' => 'Show top fee undercharging channels and currencies ranked by total shortfall',
                    'icon' => 'revenue',
                ],
                [
                    'category' => 'Settlement Aging',
                    'prompt' => 'Summarize unreconciled settlement exposure aged 14+ days by clearing partner',
                    'icon' => 'recon',
                ],
                [
                    'category' => 'Compliance & KYC',
                    'prompt' => 'List Tier 1 KYC limit breaches above $1,000 with missing or expired verification',
                    'icon' => 'compliance',
                ],
                [
                    'category' => 'Fraud & Governance',
                    'prompt' => 'Identify ledger entries exceeding Delegation of Authority limits or self-approved',
                    'icon' => 'governance',
                ],
            ],
            'quickTopics' => [
                'Break down suspicious activity alerts across late-night high-value, velocity, and structuring',
                'Show regulatory ratio months where capital, liquidity, or NPL breached thresholds',
                'Identify loss-making countries and payment channels from cost-to-serve analysis',
                'List payroll ghost worker indicators and unauthorized salary spikes by department',
            ],
        ]);
    }

    public function query(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'min:2', 'max:1000'],
            'history' => ['sometimes', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'string', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:2000'],
        ]);

        try {
            $result = $this->geminiAudit->ask(
                $validated['prompt'],
                $request->user(),
                $request,
                $validated['history'] ?? [],
            );

            return response()->json([
                'ok' => true,
                'result' => $result,
            ]);
        } catch (BigQueryUnavailableException $e) {
            return response()->json([
                'ok' => false,
                'error' => 'bigquery_unavailable',
                'message' => $e->getMessage(),
            ], 503);
        } catch (UnsafeSqlException $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Unable to complete audit inquiry: '.$e->getMessage(),
            ], 500);
        }
    }

    public function export(string $token): StreamedResponse
    {
        $cached = $this->geminiAudit->getCachedExport($token);
        abort_if($cached === null, 404, 'Export link has expired. Ask the question again to generate a fresh CSV.');

        $filename = 'redhotdealz_audit_ai_export_'.now()->format('Y-m-d_His').'.csv';

        return response()->streamDownload(function () use ($cached): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            $columns = $cached['columns'] ?? [];
            $rows = $cached['rows'] ?? [];

            if ($columns !== []) {
                fputcsv($handle, $columns);
            }

            foreach ($rows as $row) {
                $line = [];
                foreach ($columns as $col) {
                    $val = $row[$col] ?? '';
                    $line[] = is_bool($val) ? ($val ? 'true' : 'false') : $val;
                }
                fputcsv($handle, $line);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
