<?php

namespace App\Http\Controllers;

use App\Services\GeographyCxService;
use App\Support\CurrencyConverter;
use App\Support\PiiMasker;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GeographyCxController extends Controller
{
    public function __construct(
        private readonly GeographyCxService $geoService,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $piiMasker,
    ) {}

    public function geoMap(): View
    {
        return view('audit.geography.geo-map', [
            'data' => $this->geoService->getGeographyCxData(),
            'currency' => $this->currency,
        ]);
    }

    public function channelCx(): View
    {
        return view('audit.geography.channel-cx', [
            'data' => $this->geoService->getGeographyCxData(),
            'currency' => $this->currency,
        ]);
    }

    public function exportGeography(): StreamedResponse
    {
        $data = $this->geoService->getGeographyCxData();
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_geography_cx_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Country',
                'Country Code',
                'State / Region',
                'Source Currency',
                'Channel',
                'Transactions',
                "Payment Volume ({$currencyMeta['code']})",
                "Avg Ticket ({$currencyMeta['code']})",
                'Failure Rate (%)',
            ]);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['country'] ?? '',
                    $row['country_code'] ?? '',
                    $row['state_region'] ?? '',
                    $row['currency'] ?? '',
                    $row['channel'] ?? '',
                    $row['txn_count'] ?? 0,
                    $this->currency->fromUsd($row['volume_usd'] ?? 0),
                    $this->currency->fromUsd($row['avg_ticket_usd'] ?? 0),
                    $row['failure_rate_pct'] ?? 0,
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function behaviour(Request $request): View
    {
        return view('audit.geography.behaviour', [
            'data' => $this->geoService->getCustomerBehaviourData($request->only(['country', 'customer_segment', 'primary_channel', 'search'])),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function exportBehaviour(Request $request): StreamedResponse
    {
        $data = $this->geoService->getCustomerBehaviourData($request->only(['country', 'customer_segment', 'primary_channel', 'search']));
        $currencyMeta = $this->currency->meta();
        $filename = 'redhotdealz_customer_behaviour_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($data, $currencyMeta): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Customer ID',
                'Segment',
                'Country',
                'State',
                'Primary Channel',
                'Primary Product',
                'Transactions',
                "Total Volume ({$currencyMeta['code']})",
                "Avg Ticket ({$currencyMeta['code']})",
                'Failed Txns',
                'Failure Rate (%)',
                'Fraud Flags',
                'Global Share (%)',
            ]);

            foreach ($data['all_rows'] as $row) {
                fputcsv($handle, [
                    $this->piiMasker->maskIdentifier((string) ($row['customer_id'] ?? '')),
                    $row['customer_segment'] ?? '',
                    $row['country'] ?? '',
                    $row['state'] ?? '',
                    $row['primary_channel'] ?? '',
                    $row['primary_product'] ?? '',
                    $row['txn_count'] ?? 0,
                    $this->currency->fromUsd($row['total_volume_usd'] ?? 0),
                    $this->currency->fromUsd($row['avg_ticket_usd'] ?? 0),
                    $row['failed_txns'] ?? 0,
                    $row['failure_rate_pct'] ?? 0,
                    $row['fraud_flags'] ?? 0,
                    $row['volume_share_pct'] ?? 0,
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function concentration(Request $request): View
    {
        return view('audit.geography.concentration', [
            'data' => $this->geoService->getConcentrationRiskData($request->only(['country', 'customer_segment'])),
            'currency' => $this->currency,
            'pii' => $this->piiMasker,
        ]);
    }

    public function currencyMix(Request $request): View
    {
        return view('audit.geography.currency-mix', [
            'data' => $this->geoService->getCurrencyMixData($request->only(['currency'])),
            'currency' => $this->currency,
        ]);
    }
}
