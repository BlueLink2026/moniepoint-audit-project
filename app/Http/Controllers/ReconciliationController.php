<?php

namespace App\Http\Controllers;

use App\Services\AuditTrailService;
use App\Services\ReconciliationService;
use App\Support\CurrencyConverter;
use App\Support\PiiMasker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReconciliationController extends Controller
{
    public function __construct(
        private readonly ReconciliationService $reconService,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $piiMasker,
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function aging(Request $request): View
    {
        $initialBucket = (string) $request->query('bucket', 'all');

        return view('audit.reconciliation.aging', [
            'data' => $this->reconService->getReconciliationData(),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
            'initialBucket' => in_array($initialBucket, ReconciliationService::AGING_BUCKETS, true) ? $initialBucket : 'all',
        ]);
    }

    public function breaks(Request $request): View
    {
        $initialPartner = (string) $request->query('partner', 'all');

        return view('audit.reconciliation.breaks', [
            'data' => $this->reconService->getReconciliationData(),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
            'initialPartner' => $initialPartner,
        ]);
    }

    public function updateStatus(Request $request, string $reconId): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(ReconciliationService::RECON_STATUSES)],
        ]);

        $this->reconService->updateStatus($reconId, $validated['status'], $request->user()?->id);
        $this->auditTrail->record('REMEDIATION', 'Reconciliation Case Updated', $reconId, null, [
            'summary' => "Updated reconciliation break {$reconId} to {$validated['status']}",
            'new_status' => $validated['status'],
        ], $request->user(), $request);

        return back()->with('status', "Reconciliation item {$reconId} updated to {$validated['status']}.");
    }

    public function exportAging(): StreamedResponse
    {
        $data = $this->reconService->getReconciliationData();
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_reconciliation_aging_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Recon ID',
                'Value Date',
                'Settlement Partner',
                'Country',
                'Channel',
                'Customer ID',
                "Unmatched Amount ({$currencyMeta['code']})",
                'Days Unmatched',
                'Aging Bucket',
                'Break Reason',
                'Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['recon_id'] ?? '',
                    $row['value_date'] ?? '',
                    $row['settlement_partner'] ?? '',
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $this->piiMasker->maskIdentifier((string) ($row['customer_id'] ?? '')),
                    $this->currency->fromUsd($row['amount_usd'] ?? 0),
                    $row['days_unmatched'] ?? 0,
                    $row['aging_bucket'] ?? '',
                    $row['break_reason'] ?? '',
                    $row['status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function differences(Request $request): View
    {
        return view('audit.reconciliation.differences', [
            'data' => $this->reconService->getSettlementDifferencesData($request->only(['partner', 'variance_type', 'status', 'country', 'search'])),
            'currency' => $this->currency,
        ]);
    }

    public function updateDifferenceStatus(Request $request, string $diffId): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(ReconciliationService::DIFFERENCE_STATUSES)],
        ]);

        $this->reconService->updateDifferenceStatus($diffId, $validated['status']);
        $this->auditTrail->record('REMEDIATION', 'Settlement Difference Updated', $diffId, null, [
            'summary' => "Updated settlement difference {$diffId} to {$validated['status']} in BigQuery",
            'new_status' => $validated['status'],
        ], $request->user(), $request);

        return back()->with('status', "Settlement difference {$diffId} updated to {$validated['status']}.");
    }

    public function exportDifferences(Request $request): StreamedResponse
    {
        $data = $this->reconService->getSettlementDifferencesData($request->only(['partner', 'variance_type', 'status', 'country', 'search']));
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_settlement_differences_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Diff ID',
                'Settlement Date',
                'Batch Ref',
                'Settlement Partner',
                'Country',
                'Channel',
                'Currency',
                "Ledger Amount ({$currencyMeta['code']})",
                "Partner Settled ({$currencyMeta['code']})",
                "Difference ({$currencyMeta['code']})",
                'Variance Type',
                'Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['diff_id'] ?? '',
                    $row['settlement_date'] ?? '',
                    $row['batch_ref'] ?? '',
                    $row['settlement_partner'] ?? '',
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $row['currency'] ?? '',
                    $this->currency->fromUsd($row['ledger_amount_usd'] ?? 0),
                    $this->currency->fromUsd($row['partner_settled_amount_usd'] ?? 0),
                    $this->currency->fromUsd($row['difference_usd'] ?? 0),
                    $row['variance_type'] ?? '',
                    $row['status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function feeReconciliation(Request $request): View
    {
        return view('audit.reconciliation.fee-reconciliation', [
            'data' => $this->reconService->getFeeReconciliationData($request->only(['partner', 'channel', 'country'])),
            'currency' => $this->currency,
        ]);
    }

    public function exportFeeReconciliation(Request $request): StreamedResponse
    {
        $data = $this->reconService->getFeeReconciliationData($request->only(['partner', 'channel', 'country']));
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_fee_reconciliation_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Settlement Partner',
                'Channel',
                'Country',
                'Source Currency',
                'Transactions',
                "Expected Fee ({$currencyMeta['code']})",
                "Actual Fee ({$currencyMeta['code']})",
                "Variance ({$currencyMeta['code']})",
                'Approved Concessions',
                'Unapproved Variances',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['settlement_partner'] ?? '',
                    $row['channel'] ?? '',
                    $row['country'] ?? '',
                    $row['currency'] ?? '',
                    $row['txn_count'] ?? 0,
                    $this->currency->fromUsd($row['expected_fee_usd'] ?? 0),
                    $this->currency->fromUsd($row['actual_fee_usd'] ?? 0),
                    $this->currency->fromUsd($row['variance_usd'] ?? 0),
                    $row['concession_count'] ?? 0,
                    $row['unapproved_variance_count'] ?? 0,
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
