<?php

namespace App\Http\Controllers;

use App\Services\AuditTrailService;
use App\Services\FraudMonitoringService;
use App\Support\CurrencyConverter;
use App\Support\PiiMasker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FraudMonitoringController extends Controller
{
    public function __construct(
        private readonly FraudMonitoringService $fraudService,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $piiMasker,
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function alerts(): View
    {
        return view('audit.fraud.alerts', [
            'data' => $this->fraudService->getFraudData(),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function velocity(): View
    {
        return view('audit.fraud.velocity', [
            'data' => $this->fraudService->getFraudData(),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function updateTriage(Request $request, string $alertId): RedirectResponse
    {
        $validated = $request->validate([
            'triage_status' => ['required', 'string', Rule::in(FraudMonitoringService::TRIAGE_STATUSES)],
        ]);

        $this->fraudService->updateTriageStatus($alertId, $validated['triage_status'], $request->user()?->id);
        $this->auditTrail->record('REMEDIATION', 'Fraud Alert Triaged', $alertId, null, [
            'summary' => "Updated fraud alert {$alertId} to {$validated['triage_status']}",
            'new_status' => $validated['triage_status'],
        ], $request->user(), $request);

        return back()->with('status', "Fraud alert {$alertId} updated to {$validated['triage_status']}.");
    }

    public function exportAlerts(): StreamedResponse
    {
        $data = $this->fraudService->getFraudData();
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_fraud_alerts_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Alert ID',
                'Alert Date',
                'Hour (UTC)',
                'Customer ID',
                'Country',
                'Channel',
                'Typology',
                "Amount ({$currencyMeta['code']})",
                'Velocity Count',
                'Risk Score',
                'Triage Status',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['alert_id'] ?? '',
                    $row['alert_date'] ?? '',
                    sprintf('%02d:00', (int) ($row['transaction_hour'] ?? 0)),
                    $this->piiMasker->maskIdentifier((string) ($row['customer_id'] ?? '')),
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $row['alert_type'] ?? '',
                    $this->currency->fromUsd($row['amount_usd'] ?? 0),
                    $row['velocity_count'] ?? 1,
                    $row['risk_score'] ?? 0,
                    $row['triage_status'] ?? 'New',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function riskScore(Request $request): View
    {
        return view('audit.fraud.risk-score', [
            'data' => $this->fraudService->getRiskScoreData($request->only(['risk_band', 'country', 'channel', 'customer_segment', 'search'])),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function exportRiskScore(Request $request): StreamedResponse
    {
        $data = $this->fraudService->getRiskScoreData($request->only(['risk_band', 'country', 'channel', 'customer_segment', 'search']));
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_fraud_risk_scores_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Transaction ID',
                'Date',
                'Customer ID',
                'Segment',
                'Country',
                'Channel',
                "Amount ({$currencyMeta['code']})",
                'Daily Txn Count',
                'Detected Fraud Type',
                'Risk Score',
                'Risk Band',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['transaction_id'] ?? '',
                    $row['transaction_date'] ?? '',
                    $this->piiMasker->maskIdentifier((string) ($row['customer_id'] ?? '')),
                    $row['customer_segment'] ?? '',
                    $row['country'] ?? '',
                    $row['channel'] ?? '',
                    $this->currency->fromUsd($row['amount_usd'] ?? 0),
                    $row['daily_txn_count'] ?? 1,
                    $row['detected_fraud_type'] ?? '',
                    $row['risk_score'] ?? 0,
                    $row['risk_band'] ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function outcomes(Request $request): View
    {
        return view('audit.fraud.outcomes', [
            'data' => $this->fraudService->getAlertOutcomesData($request->only(['triage_status', 'alert_type', 'country'])),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }
}
