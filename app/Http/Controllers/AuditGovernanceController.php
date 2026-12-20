<?php

namespace App\Http\Controllers;

use App\Exceptions\BigQueryUnavailableException;
use App\Services\AuditGovernanceService;
use App\Services\AuditTrailService;
use App\Support\CurrencyConverter;
use App\Support\PiiMasker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AuditGovernanceController extends Controller
{
    public function __construct(
        private readonly AuditGovernanceService $governanceService,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $piiMasker,
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function openFindings(Request $request): View
    {
        return view('audit.remediation.open-findings', [
            'data' => $this->governanceService->getFindingsViewData('open', $request->only(['domain', 'severity', 'status', 'owner', 'search'])),
            'currency' => $this->currency,
        ]);
    }

    public function overdueActions(Request $request): View
    {
        return view('audit.remediation.overdue-actions', [
            'data' => $this->governanceService->getFindingsViewData('overdue', $request->only(['domain', 'severity', 'owner', 'search'])),
            'currency' => $this->currency,
        ]);
    }

    public function closureEvidence(Request $request): View
    {
        return view('audit.remediation.closure-evidence', [
            'data' => $this->governanceService->getFindingsViewData('evidence', $request->only(['domain', 'status', 'owner', 'search'])),
            'currency' => $this->currency,
        ]);
    }

    public function updateFindingStatus(Request $request, string $findingId): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(AuditGovernanceService::FINDING_STATUSES)],
        ]);

        $this->governanceService->updateFindingStatus($findingId, $validated['status'], $request->user()?->name);
        $this->auditTrail->record('REMEDIATION', 'Audit Finding Updated', $findingId, null, [
            'summary' => "Updated finding {$findingId} to {$validated['status']} in BigQuery",
            'new_status' => $validated['status'],
        ], $request->user(), $request);

        return back()->with('status', "Finding {$findingId} updated to {$validated['status']}.");
    }

    public function exportFindings(Request $request, string $mode): StreamedResponse
    {
        $safeMode = in_array($mode, ['open', 'overdue', 'evidence'], true) ? $mode : 'open';
        $data = $this->governanceService->getFindingsViewData($safeMode, $request->only(['domain', 'severity', 'status', 'owner', 'search']));
        $currencyMeta = $this->currency->meta();
        $filename = "redhotdealz_audit_{$safeMode}_findings_".now()->format('Y-m-d').'.csv';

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
                'Days Overdue',
                'Closed Date',
                'Evidence Ref',
                'Verified By',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['finding_id'] ?? '',
                    $row['domain'] ?? '',
                    $row['title'] ?? '',
                    $row['severity'] ?? '',
                    $row['country'] ?? '',
                    $this->currency->fromUsd($row['financial_impact_usd'] ?? 0),
                    $row['owner'] ?? '',
                    $row['status'] ?? '',
                    $row['opened_date'] ?? '',
                    $row['due_date'] ?? '',
                    $row['days_overdue'] ?? 0,
                    $row['closed_date'] ?? '',
                    $row['evidence_ref'] ?? '',
                    $row['verified_by'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function controlScripts(Request $request): View
    {
        return view('audit.remediation.control-scripts', [
            'data' => $this->governanceService->getControlScriptsData($request->only(['domain', 'status', 'search'])),
        ]);
    }

    public function runControlScript(Request $request, string $scriptId): JsonResponse
    {
        try {
            $result = $this->governanceService->executeControlScript($scriptId);

            $this->auditTrail->record('CAAT_EXECUTION', 'Control Script Executed', $scriptId, $result['sql'], [
                'summary' => "Executed CAAT control script {$scriptId} ({$result['row_count']} rows)",
                'status' => $result['status'],
                'elapsed_ms' => $result['elapsed_ms'],
            ], $request->user(), $request);

            return response()->json(['ok' => true] + $result);
        } catch (BigQueryUnavailableException $e) {
            return response()->json([
                'ok' => false,
                'error' => 'bigquery_unavailable',
                'message' => $e->getMessage(),
            ], 503);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => 'script_execution_failed',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function accessReviews(Request $request): View
    {
        return view('audit.remediation.access-reviews', [
            'data' => $this->governanceService->getAccessReviewsData($request->only(['system_name', 'decision', 'campaign_quarter', 'privileged', 'search'])),
            'pii' => $this->piiMasker,
        ]);
    }

    public function updateAccessDecision(Request $request, string $reviewId): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'string', Rule::in(AuditGovernanceService::ACCESS_DECISIONS)],
        ]);

        $this->governanceService->updateAccessDecision($reviewId, $validated['decision'], $request->user()?->name);
        $this->auditTrail->record('ACCESS_REVIEW', 'Access Review Certified', $reviewId, null, [
            'summary' => "Updated access review {$reviewId} decision to {$validated['decision']} in BigQuery",
            'decision' => $validated['decision'],
        ], $request->user(), $request);

        return back()->with('status', "Access review {$reviewId} updated to {$validated['decision']}.");
    }

    public function exportAccessReviews(Request $request): StreamedResponse
    {
        $data = $this->governanceService->getAccessReviewsData($request->only(['system_name', 'decision', 'campaign_quarter', 'privileged', 'search']));
        $filename = 'redhotdealz_access_reviews_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Review ID',
                'Quarter',
                'User Name',
                'User Email',
                'Department',
                'System',
                'Role',
                'Privileged',
                'Reviewer',
                'Decision',
                'Due Date',
                'Reviewed At',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['review_id'] ?? '',
                    $row['campaign_quarter'] ?? '',
                    $this->piiMasker->maskName((string) ($row['user_name'] ?? '')),
                    $this->piiMasker->maskEmail((string) ($row['user_email'] ?? '')),
                    $row['department'] ?? '',
                    $row['system_name'] ?? '',
                    $row['system_role'] ?? '',
                    filter_var($row['privileged_access'] ?? false, FILTER_VALIDATE_BOOL) ? 'YES' : 'NO',
                    $row['reviewer_name'] ?? '',
                    $row['decision'] ?? '',
                    $row['due_date'] ?? '',
                    $row['reviewed_at'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function dataGovernance(Request $request): View
    {
        return view('audit.remediation.data-governance', [
            'data' => $this->governanceService->getDataGovernanceData($request->only(['domain', 'pii_classification', 'compliance_status', 'search'])),
        ]);
    }

    public function attestGovernanceAsset(Request $request, string $assetId): RedirectResponse
    {
        $this->governanceService->attestGovernanceAsset($assetId);
        $this->auditTrail->record('GOVERNANCE', 'BigQuery Asset Attested', $assetId, null, [
            'summary' => "Attested data governance compliance for {$assetId} in BigQuery",
        ], $request->user(), $request);

        return back()->with('status', "Governance asset {$assetId} attested as Compliant.");
    }

    public function exportDataGovernance(Request $request): StreamedResponse
    {
        $data = $this->governanceService->getDataGovernanceData($request->only(['domain', 'pii_classification', 'compliance_status', 'search']));
        $filename = 'redhotdealz_data_governance_catalog_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Asset ID',
                'Dataset',
                'Table / View',
                'Type',
                'Domain',
                'Owner',
                'PII Classification',
                'Retention (Days)',
                'Masking Enforced',
                'Last Attested',
                'Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['asset_id'] ?? '',
                    $row['dataset_name'] ?? '',
                    $row['table_name'] ?? '',
                    $row['asset_type'] ?? '',
                    $row['domain'] ?? '',
                    $row['data_owner'] ?? '',
                    $row['pii_classification'] ?? '',
                    $row['retention_days'] ?? 0,
                    filter_var($row['masking_enforced'] ?? false, FILTER_VALIDATE_BOOL) ? 'YES' : 'NO',
                    $row['last_attested_at'] ?? '',
                    $row['compliance_status'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
