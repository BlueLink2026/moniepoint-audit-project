<?php

namespace App\Http\Controllers;

use App\Services\AuditTrailService;
use App\Services\ComplianceKycService;
use App\Support\CurrencyConverter;
use App\Support\PiiMasker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComplianceKycController extends Controller
{
    public function __construct(
        private readonly ComplianceKycService $complianceService,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $piiMasker,
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function realtime(): View
    {
        return view('audit.compliance.realtime', [
            'data' => $this->complianceService->getRealTimeComplianceData(),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function kyc(): View
    {
        return view('audit.compliance.kyc', [
            'data' => $this->complianceService->getKycExceptionsData(),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function glDoa(): View
    {
        return view('audit.compliance.gl-doa', [
            'data' => $this->complianceService->getGlDoaData(),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function updateKycStatus(Request $request, string $breachId): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(ComplianceKycService::KYC_STATUSES)],
        ]);

        $this->complianceService->updateKycStatus($breachId, $validated['status'], $request->user()?->id);
        $this->auditTrail->record('REMEDIATION', 'KYC Breach Updated', $breachId, null, [
            'summary' => "Updated KYC breach {$breachId} to {$validated['status']}",
            'new_status' => $validated['status'],
        ], $request->user(), $request);

        return back()->with('status', "KYC breach {$breachId} updated to {$validated['status']}.");
    }

    public function updateGlStatus(Request $request, string $exceptionId): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(ComplianceKycService::GL_STATUSES)],
        ]);

        $this->complianceService->updateGlStatus($exceptionId, $validated['status'], $request->user()?->id);
        $this->auditTrail->record('REMEDIATION', 'GL DOA Exception Updated', $exceptionId, null, [
            'summary' => "Updated GL DOA exception {$exceptionId} to {$validated['status']}",
            'new_status' => $validated['status'],
        ], $request->user(), $request);

        return back()->with('status', "GL DOA exception {$exceptionId} updated to {$validated['status']}.");
    }

    public function exportKyc(): StreamedResponse
    {
        $data = $this->complianceService->getKycExceptionsData();
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_kyc_exceptions_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Breach ID',
                'Date',
                'Customer ID',
                'Customer Email',
                'Country',
                'KYC Tier',
                'Breach Type',
                'Document Status',
                "Txn Amount ({$currencyMeta['code']})",
                "Tier Limit ({$currencyMeta['code']})",
                'Severity',
                'Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['breach_id'] ?? '',
                    $row['breach_date'] ?? '',
                    $this->piiMasker->maskIdentifier((string) ($row['customer_id'] ?? '')),
                    $this->piiMasker->maskEmail((string) ($row['customer_email'] ?? '')),
                    $row['country'] ?? '',
                    $row['kyc_tier'] ?? '',
                    $row['breach_type'] ?? '',
                    $row['doc_status'] ?? '',
                    $this->currency->fromUsd($row['txn_amount_usd'] ?? 0),
                    $this->currency->fromUsd($row['tier_limit_usd'] ?? 0),
                    $row['severity'] ?? '',
                    $row['status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportGlDoa(): StreamedResponse
    {
        $data = $this->complianceService->getGlDoaData();
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_gl_doa_exceptions_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Exception ID',
                'Posting Date',
                'Journal Ref',
                'GL Account',
                'Country',
                "Amount ({$currencyMeta['code']})",
                "DOA Limit ({$currencyMeta['code']})",
                "Excess ({$currencyMeta['code']})",
                'Preparer',
                'Approver',
                'Approver Level',
                'Exception Type',
                'Self-Approved',
                'Severity',
                'Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['exception_id'] ?? '',
                    $row['posting_date'] ?? '',
                    $row['journal_ref'] ?? '',
                    $row['gl_account'] ?? '',
                    $row['country'] ?? '',
                    $this->currency->fromUsd($row['amount_usd'] ?? 0),
                    $this->currency->fromUsd($row['doa_limit_usd'] ?? 0),
                    $this->currency->fromUsd($row['excess_amount_usd'] ?? 0),
                    $this->piiMasker->maskName((string) ($row['preparer_name'] ?? '')),
                    $this->piiMasker->maskName((string) ($row['approver_name'] ?? '')),
                    $row['approver_level'] ?? '',
                    $row['exception_type'] ?? '',
                    ! empty($row['is_self_approved']) ? 'YES' : 'NO',
                    $row['severity'] ?? '',
                    $row['status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function expiredDocuments(Request $request): View
    {
        return view('audit.compliance.expired-documents', [
            'data' => $this->complianceService->getFilteredKycViewData('expired', $request->only(['country', 'kyc_tier', 'status', 'search'])),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function incompleteVerification(Request $request): View
    {
        return view('audit.compliance.incomplete-verification', [
            'data' => $this->complianceService->getFilteredKycViewData('incomplete', $request->only(['country', 'kyc_tier', 'status', 'search'])),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function cardExpiration(Request $request): View
    {
        return view('audit.compliance.card-expiration', [
            'data' => $this->complianceService->getCardExpirationData($request->only(['expiry_bucket', 'card_scheme', 'country', 'card_status', 'search'])),
            'pii' => $this->piiMasker,
        ]);
    }

    public function exportCardExpiration(Request $request): StreamedResponse
    {
        $data = $this->complianceService->getCardExpirationData($request->only(['expiry_bucket', 'card_scheme', 'country', 'card_status', 'search']));
        $filename = 'redhotdealz_card_expiration_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Card Token',
                'Masked PAN',
                'Customer ID',
                'Country',
                'Scheme',
                'Card Type',
                'Issue Date',
                'Expiry Date',
                'Days to Expiry',
                'Bucket',
                'Status',
                'Txns After Expiry',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['card_token'] ?? '',
                    $row['masked_pan'] ?? '',
                    $this->piiMasker->maskIdentifier((string) ($row['customer_id'] ?? '')),
                    $row['country'] ?? '',
                    $row['card_scheme'] ?? '',
                    $row['card_type'] ?? '',
                    $row['issue_date'] ?? '',
                    $row['expiry_date'] ?? '',
                    $row['days_to_expiry'] ?? 0,
                    $row['expiry_bucket'] ?? '',
                    $row['card_status'] ?? '',
                    $row['txns_after_expiry'] ?? 0,
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function cardUsage(Request $request): View
    {
        return view('audit.compliance.card-usage', [
            'data' => $this->complianceService->getCardUsageExceptionsData($request->only(['exception_type', 'severity', 'status', 'country', 'search'])),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function updateCardUsageStatus(Request $request, string $exceptionId): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(ComplianceKycService::CARD_EXCEPTION_STATUSES)],
        ]);

        $this->complianceService->updateCardUsageStatus($exceptionId, $validated['status']);
        $this->auditTrail->record('REMEDIATION', 'Card Usage Exception Updated', $exceptionId, null, [
            'summary' => "Updated card usage exception {$exceptionId} to {$validated['status']} in BigQuery",
            'new_status' => $validated['status'],
        ], $request->user(), $request);

        return back()->with('status', "Card usage exception {$exceptionId} updated to {$validated['status']}.");
    }

    public function exportCardUsage(Request $request): StreamedResponse
    {
        $data = $this->complianceService->getCardUsageExceptionsData($request->only(['exception_type', 'severity', 'status', 'country', 'search']));
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_card_usage_exceptions_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Exception ID',
                'Event Date',
                'Card Token',
                'Masked PAN',
                'Customer ID',
                'Country',
                'Scheme',
                'Exception Type',
                "Amount ({$currencyMeta['code']})",
                'Attempts',
                'Severity',
                'Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['exception_id'] ?? '',
                    $row['event_date'] ?? '',
                    $row['card_token'] ?? '',
                    $row['masked_pan'] ?? '',
                    $this->piiMasker->maskIdentifier((string) ($row['customer_id'] ?? '')),
                    $row['country'] ?? '',
                    $row['card_scheme'] ?? '',
                    $row['exception_type'] ?? '',
                    $this->currency->fromUsd($row['amount_usd'] ?? 0),
                    $row['attempt_count'] ?? 1,
                    $row['severity'] ?? '',
                    $row['status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
