<?php

namespace App\Http\Controllers;

use App\Services\AuditTrailService;
use App\Services\RevenueAssuranceService;
use App\Support\CurrencyConverter;
use App\Support\PiiMasker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RevenueAssuranceController extends Controller
{
    public function __construct(
        private readonly RevenueAssuranceService $revenueService,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $piiMasker,
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function expectedRevenue(Request $request): View
    {
        return view('audit.revenue.expected', [
            'data' => $this->revenueService->getRevenueSummaryData($request->only(['country', 'channel', 'currency'])),
            'currency' => $this->currency,
        ]);
    }

    public function actualRevenue(Request $request): View
    {
        return view('audit.revenue.actual', [
            'data' => $this->revenueService->getRevenueSummaryData($request->only(['country', 'channel', 'currency'])),
            'currency' => $this->currency,
        ]);
    }

    public function exportRevenueSummary(Request $request): StreamedResponse
    {
        $data = $this->revenueService->getRevenueSummaryData($request->only(['country', 'channel', 'currency']));
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_revenue_summary_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Period Month',
                'Country',
                'Channel',
                'Source Currency',
                'Transactions',
                "Gross Volume ({$currencyMeta['code']})",
                "Expected Revenue ({$currencyMeta['code']})",
                "Actual Revenue ({$currencyMeta['code']})",
                "Approved Concessions ({$currencyMeta['code']})",
                "Unauthorized Leakage ({$currencyMeta['code']})",
                'Capture Rate (%)',
            ]);

            foreach ($data['all_rows'] as $row) {
                fputcsv($handle, [
                    $row['period_month'] ?? '',
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $row['currency'] ?? '',
                    $row['txn_count'] ?? 0,
                    $this->currency->fromUsd($row['gross_volume_usd'] ?? 0),
                    $this->currency->fromUsd($row['expected_revenue_usd'] ?? 0),
                    $this->currency->fromUsd($row['actual_revenue_usd'] ?? 0),
                    $this->currency->fromUsd($row['concession_waived_usd'] ?? 0),
                    $this->currency->fromUsd($row['unauthorized_leakage_usd'] ?? 0),
                    $row['capture_rate_pct'] ?? 100.0,
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function overcharging(Request $request): View
    {
        return view('audit.revenue.overcharging', [
            'data' => $this->revenueService->getOverchargingData($request->only(['country', 'channel', 'refund_status', 'search'])),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function exportOvercharging(Request $request): StreamedResponse
    {
        $data = $this->revenueService->getOverchargingData($request->only(['country', 'channel', 'refund_status', 'search']));
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_fee_overcharging_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Overcharge ID',
                'Transaction ID',
                'Date',
                'Customer ID',
                'Segment',
                'Country',
                'Channel',
                'Source Currency',
                "Expected Fee ({$currencyMeta['code']})",
                "Actual Fee ({$currencyMeta['code']})",
                "Overcharge ({$currencyMeta['code']})",
                'Root Cause',
                'Refund Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['overcharge_id'] ?? '',
                    $row['transaction_id'] ?? '',
                    $row['transaction_date'] ?? '',
                    $this->piiMasker->maskIdentifier((string) ($row['customer_id'] ?? '')),
                    $row['customer_segment'] ?? '',
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $row['currency'] ?? '',
                    $this->currency->fromUsd($row['expected_fee_usd'] ?? 0),
                    $this->currency->fromUsd($row['actual_fee_usd'] ?? 0),
                    $this->currency->fromUsd($row['overcharge_usd'] ?? 0),
                    $row['root_cause'] ?? '',
                    $row['refund_status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function recovery(Request $request): View
    {
        return view('audit.revenue.recovery', [
            'data' => $this->revenueService->getRecoveryData($request->only(['country', 'channel', 'recovery_status', 'owner', 'search'])),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function updateRecoveryStatus(Request $request, string $recoveryId): RedirectResponse
    {
        $validated = $request->validate([
            'recovery_status' => ['required', 'string', Rule::in(RevenueAssuranceService::RECOVERY_STATUSES)],
            'shortfall_usd' => ['required', 'numeric', 'min:0'],
        ]);

        $this->revenueService->updateRecoveryStatus(
            $recoveryId,
            $validated['recovery_status'],
            (float) $validated['shortfall_usd'],
        );

        $this->auditTrail->record('REMEDIATION', 'Revenue Recovery Updated', $recoveryId, null, [
            'summary' => "Updated recovery {$recoveryId} to {$validated['recovery_status']} in BigQuery",
            'new_status' => $validated['recovery_status'],
        ], $request->user(), $request);

        return back()->with('status', "Recovery case {$recoveryId} updated to {$validated['recovery_status']}.");
    }

    public function exportRecovery(Request $request): StreamedResponse
    {
        $data = $this->revenueService->getRecoveryData($request->only(['country', 'channel', 'recovery_status', 'owner', 'search']));
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_revenue_recoveries_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Recovery ID',
                'Transaction ID',
                'Identified Date',
                'Customer ID',
                'Country',
                'Channel',
                "Shortfall ({$currencyMeta['code']})",
                "Recovered ({$currencyMeta['code']})",
                'Status',
                'Owner',
                'Target Date',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['recovery_id'] ?? '',
                    $row['transaction_id'] ?? '',
                    $row['identified_date'] ?? '',
                    $this->piiMasker->maskIdentifier((string) ($row['customer_id'] ?? '')),
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $this->currency->fromUsd($row['shortfall_usd'] ?? 0),
                    $this->currency->fromUsd($row['recovered_usd'] ?? 0),
                    $row['recovery_status'] ?? '',
                    $row['owner'] ?? '',
                    $row['target_date'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function feeLeakage(): View
    {
        return view('audit.revenue.fee-leakage', [
            'data' => $this->revenueService->getFeeLeakageData(),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function exportFeeLeakage(): StreamedResponse
    {
        $data = $this->revenueService->getFeeLeakageData();
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_fee_leakage_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Exception ID',
                'Transaction ID',
                'Date',
                'Customer ID',
                'Country',
                'Channel',
                'Source Currency',
                "Txn Amount ({$currencyMeta['code']})",
                "Expected Fee ({$currencyMeta['code']})",
                "Charged Fee ({$currencyMeta['code']})",
                "Shortfall ({$currencyMeta['code']})",
                'Leakage Rule',
                'Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['exception_id'] ?? '',
                    $row['transaction_id'] ?? '',
                    $row['exception_date'] ?? '',
                    $this->piiMasker->maskIdentifier((string) ($row['customer_id'] ?? '')),
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $row['currency'] ?? '',
                    $this->currency->fromUsd($row['txn_amount_usd'] ?? 0),
                    $this->currency->fromUsd($row['expected_fee_usd'] ?? 0),
                    $this->currency->fromUsd($row['charged_fee_usd'] ?? 0),
                    $this->currency->fromUsd($row['shortfall_usd'] ?? 0),
                    $row['leakage_rule'] ?? '',
                    $row['status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function costToServe(): View
    {
        return view('audit.revenue.cost-to-serve', [
            'data' => $this->revenueService->getCostToServeData(),
            'currency' => $this->currency,
        ]);
    }

    public function exportCostToServe(): StreamedResponse
    {
        $data = $this->revenueService->getCostToServeData();
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_cost_to_serve_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Country',
                'Channel',
                'Currency',
                'Transactions',
                "Gross Revenue ({$currencyMeta['code']})",
                "Processing Cost ({$currencyMeta['code']})",
                "Infra Cost ({$currencyMeta['code']})",
                "Total Cost ({$currencyMeta['code']})",
                "Net Margin ({$currencyMeta['code']})",
                'Net Margin (%)',
                'Loss Making',
            ]);

            foreach ($data['corridors'] as $row) {
                fputcsv($handle, [
                    $row['country'],
                    $row['channel'],
                    $row['currency'],
                    $row['txn_count'],
                    $this->currency->fromUsd($row['gross_revenue_usd']),
                    $this->currency->fromUsd($row['processing_cost_usd']),
                    $this->currency->fromUsd($row['infra_cost_usd']),
                    $this->currency->fromUsd($row['total_cost_usd']),
                    $this->currency->fromUsd($row['net_margin_usd']),
                    $row['net_margin_pct'],
                    $row['is_loss_making'] ? 'YES' : 'NO',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
