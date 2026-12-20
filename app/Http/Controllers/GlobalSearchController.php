<?php

namespace App\Http\Controllers;

use App\Services\AuditTrailService;
use App\Services\GlobalAuditSearchService;
use App\Support\CurrencyConverter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GlobalSearchController extends Controller
{
    public function __construct(
        private readonly GlobalAuditSearchService $searchService,
        private readonly AuditTrailService $auditTrail,
        private readonly CurrencyConverter $currency,
    ) {}

    public function index(Request $request): View
    {
        $filters = $this->searchService->normalizeFilters($request->query());
        $page = max(1, (int) $request->query('page', 1));
        $data = $this->searchService->search($filters, $page, 25);

        return view('audit.search.index', [
            'data' => $data,
            'currency' => $this->currency,
        ]);
    }

    public function suggest(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (strlen($q) < 2) {
            return response()->json(['groups' => [], 'total' => 0]);
        }

        return response()->json($this->searchService->suggest($q));
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->searchService->normalizeFilters($request->query());
        $data = $this->searchService->search($filters, 1, 100);
        $scope = $data['scope'];
        $filename = "redhotdealz_audit_search_{$scope}_".now()->format('Y-m-d_His').'.csv';

        $this->auditTrail->record('EXPORT', 'Global Audit Search Exported', 'audit.search.export', null, [
            'summary' => sprintf('Exported %d search results for scope [%s]', count($data['rows']), $scope),
            'filters' => $filters,
        ], $request->user(), $request);

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, $data['columns']);

            foreach ($data['rows'] as $row) {
                $clean = [];
                foreach ($row as $k => $v) {
                    if (str_starts_with((string) $k, '_')) {
                        continue;
                    }
                    $clean[] = is_bool($v) ? ($v ? 'Yes' : 'No') : $v;
                }
                fputcsv($handle, $clean);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
