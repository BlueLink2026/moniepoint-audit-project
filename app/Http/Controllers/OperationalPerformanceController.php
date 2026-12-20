<?php

namespace App\Http\Controllers;

use App\Services\OperationalPerformanceService;
use App\Support\CurrencyConverter;
use App\Support\PiiMasker;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperationalPerformanceController extends Controller
{
    public function __construct(
        private readonly OperationalPerformanceService $opsService,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $piiMasker,
    ) {}

    public function uptime(): View
    {
        return view('audit.operations.uptime', [
            'data' => $this->opsService->getChannelUptimeData(),
            'currency' => $this->currency,
        ]);
    }

    public function people(): View
    {
        return view('audit.operations.people', [
            'data' => $this->opsService->getPeopleRewardData(),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function exportUptime(): StreamedResponse
    {
        $data = $this->opsService->getChannelUptimeData();
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_channel_uptime_incidents_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Incident ID',
                'Date',
                'Country',
                'Channel',
                'Uptime (%)',
                'SLA Target (%)',
                'SLA Breached',
                'Downtime (mins)',
                'MTTR (mins)',
                'Severity',
                'Affected Txns',
                "Revenue Impact ({$currencyMeta['code']})",
                'Root Cause',
                'Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['incident_id'] ?? '',
                    $row['incident_date'] ?? '',
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $row['uptime_pct'] ?? 0,
                    $row['sla_target_pct'] ?? 99.9,
                    ! empty($row['sla_breached']) ? 'YES' : 'NO',
                    $row['downtime_minutes'] ?? 0,
                    $row['mttr_minutes'] ?? 0,
                    $row['severity'] ?? '',
                    $row['affected_transactions'] ?? 0,
                    $this->currency->fromUsd($row['revenue_impact_usd'] ?? 0),
                    $row['root_cause'] ?? '',
                    $row['status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportPeople(): StreamedResponse
    {
        $data = $this->opsService->getPeopleRewardData();
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_people_payroll_review_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Review ID',
                'Review Month',
                'Employee ID',
                'Employee Name',
                'Email',
                'Country',
                'Department',
                'Exception Category',
                "Base Salary ({$currencyMeta['code']})",
                'Variance (%)',
                'Training Completion (%)',
                'Days Overdue',
                'Severity',
                'Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['review_id'] ?? '',
                    $row['review_month'] ?? '',
                    $this->piiMasker->maskIdentifier((string) ($row['employee_id'] ?? '')),
                    $this->piiMasker->maskName((string) ($row['employee_name'] ?? '')),
                    $this->piiMasker->maskEmail((string) ($row['employee_email'] ?? '')),
                    $row['country'] ?? '',
                    $row['department'] ?? '',
                    $row['exception_category'] ?? '',
                    $this->currency->fromUsd($row['base_salary_usd'] ?? 0),
                    $row['salary_variance_pct'] ?? 0,
                    $row['training_completion_pct'] ?? 0,
                    $row['days_overdue'] ?? 0,
                    $row['severity'] ?? '',
                    $row['status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function failureRates(Request $request): View
    {
        return view('audit.operations.failure-rates', [
            'data' => $this->opsService->getFailureRatesData($request->only(['country', 'channel', 'customer_segment', 'product'])),
            'currency' => $this->currency,
        ]);
    }

    public function exportFailureRates(Request $request): StreamedResponse
    {
        $data = $this->opsService->getFailureRatesData($request->only(['country', 'channel', 'customer_segment', 'product']));
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_channel_failure_rates_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Period Month',
                'Country',
                'Channel',
                'Segment',
                'Product',
                'Total Txns',
                'Success',
                'Failed',
                'Pending',
                'Failure Rate (%)',
                'Pending Rate (%)',
                "Failed Volume ({$currencyMeta['code']})",
            ]);

            foreach ($data['all_rows'] as $row) {
                fputcsv($handle, [
                    $row['period_month'] ?? '',
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $row['customer_segment'] ?? '',
                    $row['product'] ?? '',
                    $row['total_txns'] ?? 0,
                    $row['success_count'] ?? 0,
                    $row['failed_count'] ?? 0,
                    $row['pending_count'] ?? 0,
                    $row['failure_rate_pct'] ?? 0,
                    $row['pending_rate_pct'] ?? 0,
                    $this->currency->fromUsd($row['failed_volume_usd'] ?? 0),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function processingDelays(Request $request): View
    {
        return view('audit.operations.processing-delays', [
            'data' => $this->opsService->getProcessingDelaysData($request->only(['country', 'channel', 'partner', 'status'])),
        ]);
    }

    public function exportProcessingDelays(Request $request): StreamedResponse
    {
        $data = $this->opsService->getProcessingDelaysData($request->only(['country', 'channel', 'partner', 'status']));
        $filename = 'redhotdealz_processing_delays_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Delay ID',
                'Event Date',
                'Country',
                'Channel',
                'Settlement Partner',
                'Delayed Txns',
                'Avg Latency (ms)',
                'P95 Latency (ms)',
                'SLA Threshold (ms)',
                'SLA Breached',
                'Delay Reason',
                'Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['delay_id'] ?? '',
                    $row['event_date'] ?? '',
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $row['settlement_partner'] ?? '',
                    $row['txn_count_delayed'] ?? 0,
                    $row['avg_latency_ms'] ?? 0,
                    $row['p95_latency_ms'] ?? 0,
                    $row['sla_threshold_ms'] ?? 0,
                    filter_var($row['sla_breached'] ?? false, FILTER_VALIDATE_BOOL) ? 'YES' : 'NO',
                    $row['delay_reason'] ?? '',
                    $row['status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function dataFreshness(Request $request): View
    {
        return view('audit.operations.data-freshness', [
            'data' => $this->opsService->getDataFreshnessData($request->only(['table_type', 'freshness_status', 'search'])),
        ]);
    }

    public function exportDataFreshness(Request $request): StreamedResponse
    {
        $data = $this->opsService->getDataFreshnessData($request->only(['table_type', 'freshness_status', 'search']));
        $filename = 'redhotdealz_bigquery_data_freshness_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Table / View Name',
                'Type',
                'Row Count',
                'Size (MB)',
                'Last Modified (UTC)',
                'Hours Since Update',
                'Freshness Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['table_name'] ?? '',
                    $row['table_type'] ?? '',
                    $row['row_count'] ?? 0,
                    $row['size_mb'] ?? 0,
                    $row['last_modified_at'] ?? '',
                    $row['hours_since_update'] ?? 0,
                    $row['freshness_status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
