<?php

namespace App\Http\Controllers;

use App\Services\ExecutiveOverviewService;
use App\Support\CurrencyConverter;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExecutiveOverviewController extends Controller
{
    public function __construct(
        private readonly ExecutiveOverviewService $overviewService,
        private readonly CurrencyConverter $currency,
    ) {}

    public function exposure(): View
    {
        return view('audit.overview.exposure', [
            'overview' => $this->overviewService->getOverviewData(),
            'currency' => $this->currency,
        ]);
    }

    public function criticalFindings(Request $request): View
    {
        $filters = [
            'severity' => (string) $request->query('severity', 'all'),
            'domain' => (string) $request->query('domain', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'country' => (string) $request->query('country', 'all'),
            'search' => (string) $request->query('search', ''),
        ];

        return view('audit.overview.critical-findings', [
            'findings' => $this->overviewService->getCriticalFindingsData($filters),
            'currency' => $this->currency,
        ]);
    }

    public function exportCriticalFindings(Request $request): StreamedResponse
    {
        $filters = [
            'severity' => (string) $request->query('severity', 'all'),
            'domain' => (string) $request->query('domain', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'country' => (string) $request->query('country', 'all'),
            'search' => (string) $request->query('search', ''),
        ];
        $data = $this->overviewService->getCriticalFindingsData($filters);
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_critical_findings_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Finding ID',
                'Domain',
                'Title',
                'Severity',
                'Country',
                "Financial Impact ({$currencyMeta['code']})",
                'Owner',
                'Status',
                'Opened Date',
                'Due Date',
                'Overdue',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['finding_id'] ?? '',
                    $row['domain'] ?? '',
                    $row['title'] ?? '',
                    $row['severity'] ?? '',
                    $row['country'] ?? '',
                    $this->currency->fromUsd((float) ($row['financial_impact_usd'] ?? 0)),
                    $row['owner'] ?? '',
                    $row['status'] ?? '',
                    $row['opened_date'] ?? '',
                    $row['due_date'] ?? '',
                    filter_var($row['is_overdue'] ?? false, FILTER_VALIDATE_BOOL) ? 'YES' : 'NO',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function controlHealth(Request $request): View
    {
        $filters = [
            'domain' => (string) $request->query('domain', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'cadence' => (string) $request->query('cadence', 'all'),
            'search' => (string) $request->query('search', ''),
        ];

        return view('audit.overview.control-health', [
            'health' => $this->overviewService->getControlHealthData($filters),
            'currency' => $this->currency,
        ]);
    }

    public function exportControlHealth(Request $request): StreamedResponse
    {
        $filters = [
            'domain' => (string) $request->query('domain', 'all'),
            'status' => (string) $request->query('status', 'all'),
            'cadence' => (string) $request->query('cadence', 'all'),
            'search' => (string) $request->query('search', ''),
        ];
        $data = $this->overviewService->getControlHealthData($filters);
        $filename = 'redhotdealz_control_health_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Control ID',
                'Control Name',
                'Domain',
                'Schedule',
                'Severity',
                'Status',
                'Exceptions Detected',
                'Owner',
                'Threshold Rule',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['script_id'] ?? '',
                    $row['name'] ?? '',
                    $row['domain'] ?? '',
                    $row['schedule_cadence'] ?? '',
                    $row['severity'] ?? '',
                    $row['last_status'] ?? '',
                    $row['last_exception_count'] ?? 0,
                    $row['owner'] ?? '',
                    $row['threshold_description'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function trends(Request $request): View
    {
        $country = $request->query('country');
        $entity = $request->query('entity');

        return view('audit.overview.trends', [
            'trends' => $this->overviewService->getTrendsData(
                is_string($country) ? $country : null,
                is_string($entity) ? $entity : null,
            ),
            'currency' => $this->currency,
        ]);
    }

    public function exportTrends(Request $request): StreamedResponse
    {
        $country = $request->query('country');
        $entity = $request->query('entity');
        $data = $this->overviewService->getTrendsData(
            is_string($country) ? $country : null,
            is_string($entity) ? $entity : null,
        );
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_executive_trends_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Period Month',
                'Transactions',
                "Gross Volume ({$currencyMeta['code']})",
                "Expected Fee Revenue ({$currencyMeta['code']})",
                "Actual Fee Revenue ({$currencyMeta['code']})",
                "Unauthorized Leakage ({$currencyMeta['code']})",
                'Capture Rate (%)',
                'Failed Txns',
                'Failure Rate (%)',
                'Pending Rate (%)',
            ]);

            foreach ($data['series_desc'] as $row) {
                fputcsv($handle, [
                    $row['period_month'],
                    $row['txn_count'],
                    $this->currency->fromUsd($row['gross_volume_usd']),
                    $this->currency->fromUsd($row['expected_revenue_usd']),
                    $this->currency->fromUsd($row['actual_revenue_usd']),
                    $this->currency->fromUsd($row['unauthorized_leakage_usd']),
                    $row['capture_rate_pct'],
                    $row['failed_count'],
                    $row['failure_rate_pct'],
                    $row['pending_rate_pct'],
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function priorities(): View
    {
        return view('audit.overview.priorities', [
            'overview' => $this->overviewService->getOverviewData(),
            'currency' => $this->currency,
        ]);
    }

    public function ratios(Request $request): View
    {
        $selectedEntity = $request->query('entity');
        $data = $this->overviewService->getFinancialRatiosData(
            is_string($selectedEntity) ? $selectedEntity : null,
        );

        return view('audit.overview.ratios', [
            'ratios' => $data,
            'currency' => $this->currency,
        ]);
    }

    public function exportPriorities(): StreamedResponse
    {
        $overview = $this->overviewService->getOverviewData();
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_control_priorities_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($overview, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Control ID',
                'Category',
                'Domain',
                'Control Title',
                'Finding Summary',
                'Item Count',
                "Financial Impact ({$currencyMeta['code']})",
                'Severity',
            ]);

            foreach ($overview['priorities']['items'] as $item) {
                fputcsv($handle, [
                    $item['id'],
                    $item['category_label'],
                    $item['domain'],
                    $item['title'],
                    $item['detail'],
                    $item['count'],
                    $item['impact_usd'] !== null ? $this->currency->fromUsd($item['impact_usd']) : '',
                    $item['severity'],
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportRatios(Request $request): StreamedResponse
    {
        $selectedEntity = $request->query('entity');
        $data = $this->overviewService->getFinancialRatiosData(
            is_string($selectedEntity) ? $selectedEntity : null,
        );
        $currencyMeta = $this->currency->meta();
        $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '_', $data['selected_entity']));
        $filename = "redhotdealz_regulatory_ratios_{$slug}_".now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Period Month',
                'Entity / Regulator',
                'CAR (%)',
                'CAR Min (%)',
                'CAR Breach',
                'Liquidity (%)',
                'Liquidity Min (%)',
                'Liquidity Breach',
                'NPL (%)',
                'NPL Max (%)',
                'NPL Breach',
                'Cost-to-Income (%)',
                'CTI Max (%)',
                'CTI Breach',
                "Total Assets ({$currencyMeta['code']})",
                "Regulatory Capital ({$currencyMeta['code']})",
            ]);

            foreach ($data['series_desc'] as $row) {
                fputcsv($handle, [
                    $row['period_month'],
                    $row['entity_region'],
                    $row['car_pct'],
                    $row['car_threshold_pct'],
                    $row['car_breach'] ? 'YES' : 'NO',
                    $row['liquidity_ratio_pct'],
                    $row['liquidity_threshold_pct'],
                    $row['liquidity_breach'] ? 'YES' : 'NO',
                    $row['npl_ratio_pct'],
                    $row['npl_threshold_pct'],
                    $row['npl_breach'] ? 'YES' : 'NO',
                    $row['cost_to_income_pct'],
                    $row['cti_threshold_pct'],
                    $row['cti_breach'] ? 'YES' : 'NO',
                    $this->currency->fromUsd($row['total_assets_usd']),
                    $this->currency->fromUsd($row['regulatory_capital_usd']),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
