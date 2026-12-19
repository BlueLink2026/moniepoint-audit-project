<?php

namespace App\Services;

use App\Models\AuditCaseDisposition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FraudMonitoringService
{
    public const TRIAGE_STATUSES = [
        'New',
        'Investigating',
        'Escalated to AML',
        'Confirmed Fraud',
        'False Positive',
    ];

    public function __construct(
        private readonly BigQueryService $bigQuery,
    ) {}

    /**
     * PRD 4: Fraud Monitoring & Alerts (Typologies, Scatter Plot, Triage Workflow).
     *
     * @return array<string, mixed>
     */
    public function getFraudData(): array
    {
        $result = $this->bigQuery->fetchTable('fraud_alerts', [], 2000, 'alert_date', 'DESC', null, true);
        $overrides = AuditCaseDisposition::query()
            ->where('module', 'fraud_alerts')
            ->pluck('status', 'record_id')
            ->all();

        $rows = array_map(function (array $row) use ($overrides): array {
            $id = (string) ($row['alert_id'] ?? '');
            if ($id !== '' && isset($overrides[$id])) {
                $row['triage_status'] = $overrides[$id];
            }

            return $row;
        }, $result['rows']);

        $totalExposureUsd = 0.0;
        $typologyStats = [
            'Late-Night High-Value' => ['count' => 0, 'amount_usd' => 0.0, 'avg_risk' => 0.0],
            'Rapid Velocity' => ['count' => 0, 'amount_usd' => 0.0, 'avg_risk' => 0.0],
            'Sub-$10k Structuring' => ['count' => 0, 'amount_usd' => 0.0, 'avg_risk' => 0.0],
        ];
        $statusCounts = [];
        $hourlyBuckets = array_fill(0, 24, 0);
        $scatterPoints = [
            'Late-Night High-Value' => [],
            'Rapid Velocity' => [],
            'Sub-$10k Structuring' => [],
        ];
        $countries = [];

        foreach ($rows as $row) {
            $amount = (float) ($row['amount_usd'] ?? 0);
            $type = (string) ($row['alert_type'] ?? 'Late-Night High-Value');
            $risk = (int) ($row['risk_score'] ?? 70);
            $hour = max(0, min(23, (int) ($row['transaction_hour'] ?? 12)));
            $status = (string) ($row['triage_status'] ?? 'New');
            $country = (string) ($row['country'] ?? 'Unknown');

            $totalExposureUsd += $amount;
            $hourlyBuckets[$hour]++;
            $countries[$country] = true;
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;

            if (! isset($typologyStats[$type])) {
                $typologyStats[$type] = ['count' => 0, 'amount_usd' => 0.0, 'avg_risk' => 0.0];
                $scatterPoints[$type] = [];
            }

            $typologyStats[$type]['count']++;
            $typologyStats[$type]['amount_usd'] += $amount;
            $typologyStats[$type]['avg_risk'] += $risk;

            $scatterPoints[$type][] = [
                'x' => round($amount, 2),
                'y' => $risk,
                'id' => (string) ($row['alert_id'] ?? ''),
                'country' => $country,
                'hour' => sprintf('%02d:00', $hour),
                'velocity' => (int) ($row['velocity_count'] ?? 1),
            ];
        }

        foreach ($typologyStats as $key => $stat) {
            $typologyStats[$key]['amount_usd'] = round($stat['amount_usd'], 2);
            $typologyStats[$key]['avg_risk'] = $stat['count'] > 0 ? round($stat['avg_risk'] / $stat['count'], 1) : 0.0;
        }

        // Velocity & Structuring focused lists
        $velocityAlerts = array_values(array_filter(
            $rows,
            fn (array $r): bool => (string) ($r['alert_type'] ?? '') === 'Rapid Velocity',
        ));
        $structuringAlerts = array_values(array_filter(
            $rows,
            fn (array $r): bool => (string) ($r['alert_type'] ?? '') === 'Sub-$10k Structuring',
        ));
        $lateNightAlerts = array_values(array_filter(
            $rows,
            fn (array $r): bool => (string) ($r['alert_type'] ?? '') === 'Late-Night High-Value',
        ));

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'velocity_alerts' => $velocityAlerts,
            'structuring_alerts' => $structuringAlerts,
            'late_night_alerts' => $lateNightAlerts,
            'kpis' => [
                'total_alerts' => count($rows),
                'total_exposure_usd' => round($totalExposureUsd, 2),
                'open_alerts' => ($statusCounts['New'] ?? 0) + ($statusCounts['Investigating'] ?? 0) + ($statusCounts['Escalated to AML'] ?? 0),
                'confirmed_fraud' => $statusCounts['Confirmed Fraud'] ?? 0,
                'escalated_aml' => $statusCounts['Escalated to AML'] ?? 0,
                'late_night' => $typologyStats['Late-Night High-Value'],
                'rapid_velocity' => $typologyStats['Rapid Velocity'],
                'structuring' => $typologyStats['Sub-$10k Structuring'],
            ],
            'charts' => [
                'scatter' => $scatterPoints,
                'status_labels' => array_keys($statusCounts),
                'status_counts' => array_values($statusCounts),
                'hourly_labels' => array_map(fn (int $h): string => sprintf('%02d:00', $h), range(0, 23)),
                'hourly_counts' => array_values($hourlyBuckets),
            ],
            'filters' => [
                'typologies' => array_keys($typologyStats),
                'statuses' => self::TRIAGE_STATUSES,
                'countries' => array_keys($countries),
            ],
        ];
    }

    public function updateTriageStatus(string $alertId, string $status, ?int $userId = null): void
    {
        AuditCaseDisposition::updateOrCreate(
            ['module' => 'fraud_alerts', 'record_id' => $alertId],
            ['status' => $status, 'updated_by' => $userId],
        );

        if (Schema::hasTable('bq_fraud_alerts')) {
            DB::table('bq_fraud_alerts')
                ->where('alert_id', $alertId)
                ->update(['triage_status' => $status]);
        }
    }

    /**
     * Risk Score analytics powered 100% by live BigQuery `fraud_risk_scores` view.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getRiskScoreData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('fraud_risk_scores', [], 2000, 'risk_score', 'DESC');
        $allRows = $result['rows'];

        $bands = ['Critical', 'High', 'Elevated', 'Medium'];
        $countries = $this->distinctSorted($allRows, 'country');
        $channels = $this->distinctSorted($allRows, 'channel');
        $segments = $this->distinctSorted($allRows, 'customer_segment');

        $selectedBand = trim((string) ($filters['risk_band'] ?? 'all'));
        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $selectedChannel = trim((string) ($filters['channel'] ?? 'all'));
        $selectedSegment = trim((string) ($filters['customer_segment'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedBand, $selectedCountry, $selectedChannel, $selectedSegment, $search): bool {
            if ($selectedBand !== '' && $selectedBand !== 'all' && strcasecmp((string) ($row['risk_band'] ?? ''), $selectedBand) !== 0) {
                return false;
            }
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($selectedChannel !== '' && $selectedChannel !== 'all' && (string) ($row['channel'] ?? '') !== $selectedChannel) {
                return false;
            }
            if ($selectedSegment !== '' && $selectedSegment !== 'all' && (string) ($row['customer_segment'] ?? '') !== $selectedSegment) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['transaction_id'] ?? ''),
                    (string) ($row['customer_id'] ?? ''),
                    (string) ($row['detected_fraud_type'] ?? ''),
                    (string) ($row['country'] ?? ''),
                    (string) ($row['channel'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $sumScore = 0;
        $criticalCount = 0;
        $criticalExposureUsd = 0.0;
        $highCount = 0;
        $totalExposureUsd = 0.0;
        $bandCounts = array_fill_keys($bands, 0);
        $byChannel = [];
        $byCountry = [];

        foreach ($rows as $row) {
            $score = (int) ($row['risk_score'] ?? 0);
            $band = (string) ($row['risk_band'] ?? 'Medium');
            $amount = (float) ($row['amount_usd'] ?? 0);
            $channel = (string) ($row['channel'] ?? 'Unknown');
            $country = (string) ($row['country'] ?? 'Unknown');

            $sumScore += $score;
            $totalExposureUsd += $amount;
            $bandCounts[$band] = ($bandCounts[$band] ?? 0) + 1;

            if ($band === 'Critical') {
                $criticalCount++;
                $criticalExposureUsd += $amount;
            } elseif ($band === 'High') {
                $highCount++;
            }

            if (! isset($byChannel[$channel])) {
                $byChannel[$channel] = ['sum' => 0, 'count' => 0, 'exposure' => 0.0];
            }
            $byChannel[$channel]['sum'] += $score;
            $byChannel[$channel]['count']++;
            $byChannel[$channel]['exposure'] += $amount;

            if (! isset($byCountry[$country])) {
                $byCountry[$country] = ['sum' => 0, 'count' => 0];
            }
            $byCountry[$country]['sum'] += $score;
            $byCountry[$country]['count']++;
        }

        $channelAvgs = [];
        foreach ($byChannel as $ch => $stat) {
            $channelAvgs[$ch] = $stat['count'] > 0 ? round($stat['sum'] / $stat['count'], 1) : 0.0;
        }
        arsort($channelAvgs);

        $countryAvgs = [];
        foreach ($byCountry as $co => $stat) {
            $countryAvgs[$co] = $stat['count'] > 0 ? round($stat['sum'] / $stat['count'], 1) : 0.0;
        }
        arsort($countryAvgs);

        $count = count($rows);

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'risk_band' => $selectedBand ?: 'all',
                'country' => $selectedCountry ?: 'all',
                'channel' => $selectedChannel ?: 'all',
                'customer_segment' => $selectedSegment ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'bands' => $bands,
                'countries' => $countries,
                'channels' => $channels,
                'segments' => $segments,
            ],
            'kpis' => [
                'total_scored' => $count,
                'avg_risk_score' => $count > 0 ? round($sumScore / $count, 1) : 0.0,
                'critical_count' => $criticalCount,
                'critical_exposure_usd' => round($criticalExposureUsd, 2),
                'high_count' => $highCount,
                'total_exposure_usd' => round($totalExposureUsd, 2),
                'top_risk_channel' => array_key_first($channelAvgs) ?? 'N/A',
            ],
            'charts' => [
                'band_labels' => array_keys($bandCounts),
                'band_counts' => array_values($bandCounts),
                'channel_labels' => array_keys($channelAvgs),
                'channel_scores' => array_values($channelAvgs),
                'country_labels' => array_keys($countryAvgs),
                'country_scores' => array_values($countryAvgs),
            ],
        ];
    }

    /**
     * Alert Outcomes disposition analytics from live BigQuery `fraud_alerts`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getAlertOutcomesData(array $filters = []): array
    {
        $base = $this->getFraudData();
        $allRows = $base['rows'];

        $selectedStatus = trim((string) ($filters['triage_status'] ?? 'all'));
        $selectedType = trim((string) ($filters['alert_type'] ?? 'all'));
        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedStatus, $selectedType, $selectedCountry): bool {
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && (string) ($row['triage_status'] ?? 'New') !== $selectedStatus) {
                return false;
            }
            if ($selectedType !== '' && $selectedType !== 'all' && (string) ($row['alert_type'] ?? '') !== $selectedType) {
                return false;
            }
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }

            return true;
        }));

        $funnelCounts = array_fill_keys(self::TRIAGE_STATUSES, 0);
        $funnelUsd = array_fill_keys(self::TRIAGE_STATUSES, 0.0);
        $byRule = [];

        foreach ($rows as $row) {
            $status = (string) ($row['triage_status'] ?? 'New');
            $type = (string) ($row['alert_type'] ?? 'Late-Night High-Value');
            $amount = (float) ($row['amount_usd'] ?? 0);

            $funnelCounts[$status] = ($funnelCounts[$status] ?? 0) + 1;
            $funnelUsd[$status] = ($funnelUsd[$status] ?? 0.0) + $amount;

            if (! isset($byRule[$type])) {
                $byRule[$type] = ['confirmed' => 0, 'escalated' => 0, 'false_positive' => 0, 'open' => 0, 'total' => 0];
            }
            $byRule[$type]['total']++;
            if ($status === 'Confirmed Fraud') {
                $byRule[$type]['confirmed']++;
            } elseif ($status === 'Escalated to AML') {
                $byRule[$type]['escalated']++;
            } elseif ($status === 'False Positive') {
                $byRule[$type]['false_positive']++;
            } else {
                $byRule[$type]['open']++;
            }
        }

        $total = count($rows);
        $dispositioned = ($funnelCounts['Confirmed Fraud'] ?? 0) + ($funnelCounts['Escalated to AML'] ?? 0) + ($funnelCounts['False Positive'] ?? 0);
        $fpRate = $dispositioned > 0 ? round((($funnelCounts['False Positive'] ?? 0) / $dispositioned) * 100, 1) : 0.0;
        $precisionRate = $dispositioned > 0 ? round(((($funnelCounts['Confirmed Fraud'] ?? 0) + ($funnelCounts['Escalated to AML'] ?? 0)) / $dispositioned) * 100, 1) : 0.0;

        return [
            'source' => $base['source'],
            'rows' => $rows,
            'filters' => [
                'triage_status' => $selectedStatus ?: 'all',
                'alert_type' => $selectedType ?: 'all',
                'country' => $selectedCountry ?: 'all',
            ],
            'options' => [
                'statuses' => self::TRIAGE_STATUSES,
                'typologies' => $base['filters']['typologies'],
                'countries' => $base['filters']['countries'],
            ],
            'kpis' => [
                'total_alerts' => $total,
                'dispositioned_count' => $dispositioned,
                'confirmed_fraud_count' => $funnelCounts['Confirmed Fraud'] ?? 0,
                'confirmed_fraud_usd' => round($funnelUsd['Confirmed Fraud'] ?? 0.0, 2),
                'escalated_aml_count' => $funnelCounts['Escalated to AML'] ?? 0,
                'escalated_aml_usd' => round($funnelUsd['Escalated to AML'] ?? 0.0, 2),
                'false_positive_count' => $funnelCounts['False Positive'] ?? 0,
                'false_positive_rate_pct' => $fpRate,
                'precision_rate_pct' => $precisionRate,
                'pending_triage_count' => ($funnelCounts['New'] ?? 0) + ($funnelCounts['Investigating'] ?? 0),
            ],
            'charts' => [
                'funnel_labels' => array_keys($funnelCounts),
                'funnel_counts' => array_values($funnelCounts),
                'funnel_usd' => array_values(array_map(fn (float $v): float => round($v, 2), $funnelUsd)),
                'rule_labels' => array_keys($byRule),
                'rule_confirmed' => array_map(fn (array $r): int => $r['confirmed'], array_values($byRule)),
                'rule_escalated' => array_map(fn (array $r): int => $r['escalated'], array_values($byRule)),
                'rule_fp' => array_map(fn (array $r): int => $r['false_positive'], array_values($byRule)),
                'rule_open' => array_map(fn (array $r): int => $r['open'], array_values($byRule)),
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, string>
     */
    private function distinctSorted(array $rows, string $column): array
    {
        $values = array_values(array_unique(array_filter(array_map(
            fn (array $r): string => trim((string) ($r[$column] ?? '')),
            $rows,
        ), fn (string $v): bool => $v !== '')));

        sort($values);

        return $values;
    }
}
