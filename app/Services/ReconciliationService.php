<?php

namespace App\Services;

use App\Models\AuditCaseDisposition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReconciliationService
{
    public const AGING_BUCKETS = [
        '0-2 Days',
        '3-6 Days',
        '7-13 Days',
        '14+ Days',
    ];

    public const RECON_STATUSES = [
        'Pending Match',
        'Investigating',
        'Escalated',
        'Critical Escalation',
        'Resolved',
    ];

    public const DIFFERENCE_STATUSES = [
        'Open',
        'Dispute Raised',
        'Partner Acknowledged',
        'Resolved',
    ];

    public function __construct(
        private readonly BigQueryService $bigQuery,
    ) {}

    /**
     * PRD 7 & 8: Reconciliation Aging (stacked by partner) & Partner Settlement Breaks.
     *
     * @return array<string, mixed>
     */
    public function getReconciliationData(): array
    {
        $result = $this->bigQuery->fetchTable('reconciliation_aging', [], 2000, 'days_unmatched', 'DESC', null, true);
        $overrides = AuditCaseDisposition::query()
            ->where('module', 'reconciliation_aging')
            ->pluck('status', 'record_id')
            ->all();

        $rows = array_map(function (array $row) use ($overrides): array {
            $id = (string) ($row['recon_id'] ?? '');
            if ($id !== '' && isset($overrides[$id])) {
                $row['status'] = $overrides[$id];
            }

            return $row;
        }, $result['rows']);

        $totalExposureUsd = 0.0;
        $totalDays = 0;
        $bucketTotals = array_fill_keys(self::AGING_BUCKETS, ['count' => 0, 'amount_usd' => 0.0]);
        $partnerMatrix = [];
        $reasonTotals = [];
        $countries = [];

        foreach ($rows as $row) {
            $amount = (float) ($row['amount_usd'] ?? 0);
            $days = (int) ($row['days_unmatched'] ?? 0);
            $bucket = $this->normalizeBucket((string) ($row['aging_bucket'] ?? ''), $days);
            $partner = (string) ($row['settlement_partner'] ?? 'Other');
            $reason = (string) ($row['break_reason'] ?? 'Unclassified');
            $country = (string) ($row['country'] ?? 'Unknown');

            $totalExposureUsd += $amount;
            $totalDays += $days;
            $countries[$country] = true;

            $bucketTotals[$bucket]['count']++;
            $bucketTotals[$bucket]['amount_usd'] += $amount;

            if (! isset($partnerMatrix[$partner])) {
                $partnerMatrix[$partner] = [
                    'partner' => $partner,
                    'total_usd' => 0.0,
                    'total_count' => 0,
                    'aged_14_plus_usd' => 0.0,
                    'aged_14_plus_count' => 0,
                    'buckets' => array_fill_keys(self::AGING_BUCKETS, 0.0),
                ];
            }

            $partnerMatrix[$partner]['total_usd'] += $amount;
            $partnerMatrix[$partner]['total_count']++;
            $partnerMatrix[$partner]['buckets'][$bucket] += $amount;

            if ($bucket === '14+ Days') {
                $partnerMatrix[$partner]['aged_14_plus_usd'] += $amount;
                $partnerMatrix[$partner]['aged_14_plus_count']++;
            }

            $reasonTotals[$reason] = ($reasonTotals[$reason] ?? 0.0) + $amount;
        }

        uasort($partnerMatrix, fn (array $a, array $b): int => $b['total_usd'] <=> $a['total_usd']);
        arsort($reasonTotals);

        $partnerLabels = array_keys($partnerMatrix);
        $stackedDatasets = [];
        foreach (self::AGING_BUCKETS as $bucketName) {
            $stackedDatasets[$bucketName] = array_values(array_map(
                fn (array $p): float => round($p['buckets'][$bucketName], 2),
                $partnerMatrix,
            ));
        }

        $partnerCards = array_values(array_map(function (array $p) use ($totalExposureUsd): array {
            $p['total_usd'] = round($p['total_usd'], 2);
            $p['aged_14_plus_usd'] = round($p['aged_14_plus_usd'], 2);
            $p['share_pct'] = $totalExposureUsd > 0 ? round(($p['total_usd'] / $totalExposureUsd) * 100, 1) : 0.0;

            return $p;
        }, $partnerMatrix));

        $count = count($rows);

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'kpis' => [
                'total_exposure_usd' => round($totalExposureUsd, 2),
                'total_items' => $count,
                'avg_days_unmatched' => $count > 0 ? round($totalDays / $count, 1) : 0.0,
                'aged_14_plus_usd' => round($bucketTotals['14+ Days']['amount_usd'], 2),
                'aged_14_plus_count' => $bucketTotals['14+ Days']['count'],
                'aged_7_13_usd' => round($bucketTotals['7-13 Days']['amount_usd'], 2),
                'aged_7_13_count' => $bucketTotals['7-13 Days']['count'],
            ],
            'buckets' => $bucketTotals,
            'partners' => $partnerCards,
            'charts' => [
                'partner_labels' => $partnerLabels,
                'stacked_usd' => $stackedDatasets,
                'reason_labels' => array_keys($reasonTotals),
                'reason_usd' => array_values(array_map(fn (float $v): float => round($v, 2), $reasonTotals)),
            ],
            'filters' => [
                'partners' => $partnerLabels,
                'buckets' => self::AGING_BUCKETS,
                'statuses' => self::RECON_STATUSES,
                'countries' => array_keys($countries),
            ],
        ];
    }

    public function updateStatus(string $reconId, string $status, ?int $userId = null): void
    {
        AuditCaseDisposition::updateOrCreate(
            ['module' => 'reconciliation_aging', 'record_id' => $reconId],
            ['status' => $status, 'updated_by' => $userId],
        );

        if (Schema::hasTable('bq_reconciliation_aging')) {
            DB::table('bq_reconciliation_aging')
                ->where('recon_id', $reconId)
                ->update(['status' => $status]);
        }
    }

    /**
     * Settlement Differences powered 100% by BigQuery `partner_settlement_differences`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getSettlementDifferencesData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('partner_settlement_differences', [], 2000, 'settlement_date', 'DESC');
        $allRows = $result['rows'];

        $partners = $this->distinctSorted($allRows, 'settlement_partner');
        $types = $this->distinctSorted($allRows, 'variance_type');
        $countries = $this->distinctSorted($allRows, 'country');

        $selectedPartner = trim((string) ($filters['partner'] ?? 'all'));
        $selectedType = trim((string) ($filters['variance_type'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['status'] ?? 'all'));
        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedPartner, $selectedType, $selectedStatus, $selectedCountry, $search): bool {
            if ($selectedPartner !== '' && $selectedPartner !== 'all' && (string) ($row['settlement_partner'] ?? '') !== $selectedPartner) {
                return false;
            }
            if ($selectedType !== '' && $selectedType !== 'all' && (string) ($row['variance_type'] ?? '') !== $selectedType) {
                return false;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && (string) ($row['status'] ?? '') !== $selectedStatus) {
                return false;
            }
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['diff_id'] ?? ''),
                    (string) ($row['batch_ref'] ?? ''),
                    (string) ($row['settlement_partner'] ?? ''),
                    (string) ($row['variance_type'] ?? ''),
                    (string) ($row['country'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $netDiffUsd = 0.0;
        $shortPayUsd = 0.0;
        $overPayUsd = 0.0;
        $openDisputes = 0;
        $resolvedCount = 0;
        $byPartner = [];
        $byType = [];

        foreach ($rows as $row) {
            $diff = (float) ($row['difference_usd'] ?? 0);
            $partner = (string) ($row['settlement_partner'] ?? 'Other');
            $type = (string) ($row['variance_type'] ?? 'Short-Pay');
            $status = (string) ($row['status'] ?? 'Open');

            $netDiffUsd += $diff;
            if ($diff < 0) {
                $shortPayUsd += abs($diff);
            } else {
                $overPayUsd += $diff;
            }

            if ($status === 'Resolved') {
                $resolvedCount++;
            } else {
                $openDisputes++;
            }

            if (! isset($byPartner[$partner])) {
                $byPartner[$partner] = ['short_pay' => 0.0, 'over_pay' => 0.0, 'abs_total' => 0.0];
            }
            if ($diff < 0) {
                $byPartner[$partner]['short_pay'] += abs($diff);
            } else {
                $byPartner[$partner]['over_pay'] += $diff;
            }
            $byPartner[$partner]['abs_total'] += abs($diff);

            $byType[$type] = ($byType[$type] ?? 0) + 1;
        }

        uasort($byPartner, fn (array $a, array $b): int => $b['abs_total'] <=> $a['abs_total']);
        arsort($byType);

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'partner' => $selectedPartner ?: 'all',
                'variance_type' => $selectedType ?: 'all',
                'status' => $selectedStatus ?: 'all',
                'country' => $selectedCountry ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'partners' => $partners,
                'types' => $types,
                'statuses' => self::DIFFERENCE_STATUSES,
                'countries' => $countries,
            ],
            'kpis' => [
                'net_difference_usd' => round($netDiffUsd, 2),
                'short_pay_usd' => round($shortPayUsd, 2),
                'over_pay_usd' => round($overPayUsd, 2),
                'open_disputes_count' => $openDisputes,
                'resolved_count' => $resolvedCount,
                'total_batches' => count($rows),
            ],
            'charts' => [
                'by_partner' => [
                    'labels' => array_keys($byPartner),
                    'short_pay_usd' => array_values(array_map(fn (array $p): float => round($p['short_pay'], 2), $byPartner)),
                    'over_pay_usd' => array_values(array_map(fn (array $p): float => round($p['over_pay'], 2), $byPartner)),
                ],
                'by_type' => [
                    'labels' => array_keys($byType),
                    'counts' => array_values($byType),
                ],
            ],
        ];
    }

    public function updateDifferenceStatus(string $diffId, string $status): void
    {
        $this->bigQuery->updateTableRow('partner_settlement_differences', 'diff_id', $diffId, [
            'status' => $status,
        ]);
    }

    /**
     * Fee Reconciliation powered 100% by BigQuery `fee_reconciliation_summary`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getFeeReconciliationData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('fee_reconciliation_summary', [], 2000, 'variance_usd', 'ASC');
        $allRows = $result['rows'];

        $partners = $this->distinctSorted($allRows, 'settlement_partner');
        $channels = $this->distinctSorted($allRows, 'channel');
        $countries = $this->distinctSorted($allRows, 'country');

        $selectedPartner = trim((string) ($filters['partner'] ?? 'all'));
        $selectedChannel = trim((string) ($filters['channel'] ?? 'all'));
        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedPartner, $selectedChannel, $selectedCountry): bool {
            if ($selectedPartner !== '' && $selectedPartner !== 'all' && (string) ($row['settlement_partner'] ?? '') !== $selectedPartner) {
                return false;
            }
            if ($selectedChannel !== '' && $selectedChannel !== 'all' && (string) ($row['channel'] ?? '') !== $selectedChannel) {
                return false;
            }
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }

            return true;
        }));

        $totalExpectedUsd = 0.0;
        $totalActualUsd = 0.0;
        $totalVarianceUsd = 0.0;
        $totalConcessions = 0;
        $totalUnapproved = 0;
        $totalTxns = 0;
        $byPartner = [];
        $byChannel = [];

        foreach ($rows as $row) {
            $exp = (float) ($row['expected_fee_usd'] ?? 0);
            $act = (float) ($row['actual_fee_usd'] ?? 0);
            $var = (float) ($row['variance_usd'] ?? ($act - $exp));
            $conc = (int) ($row['concession_count'] ?? 0);
            $unapp = (int) ($row['unapproved_variance_count'] ?? 0);
            $txns = (int) ($row['txn_count'] ?? 0);
            $partner = (string) ($row['settlement_partner'] ?? 'Other');
            $channel = (string) ($row['channel'] ?? 'Other');

            $totalExpectedUsd += $exp;
            $totalActualUsd += $act;
            $totalVarianceUsd += $var;
            $totalConcessions += $conc;
            $totalUnapproved += $unapp;
            $totalTxns += $txns;

            if (! isset($byPartner[$partner])) {
                $byPartner[$partner] = ['expected' => 0.0, 'actual' => 0.0, 'variance' => 0.0];
            }
            $byPartner[$partner]['expected'] += $exp;
            $byPartner[$partner]['actual'] += $act;
            $byPartner[$partner]['variance'] += $var;

            if (! isset($byChannel[$channel])) {
                $byChannel[$channel] = ['variance_abs' => 0.0, 'unapproved' => 0];
            }
            $byChannel[$channel]['variance_abs'] += abs($var);
            $byChannel[$channel]['unapproved'] += $unapp;
        }

        uasort($byPartner, fn (array $a, array $b): int => abs($b['variance']) <=> abs($a['variance']));
        uasort($byChannel, fn (array $a, array $b): int => $b['variance_abs'] <=> $a['variance_abs']);

        $matchRatePct = $totalTxns > 0 ? round((($totalTxns - $totalUnapproved) / $totalTxns) * 100, 2) : 100.0;

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'partner' => $selectedPartner ?: 'all',
                'channel' => $selectedChannel ?: 'all',
                'country' => $selectedCountry ?: 'all',
            ],
            'options' => [
                'partners' => $partners,
                'channels' => $channels,
                'countries' => $countries,
            ],
            'kpis' => [
                'total_expected_usd' => round($totalExpectedUsd, 2),
                'total_actual_usd' => round($totalActualUsd, 2),
                'net_variance_usd' => round($totalVarianceUsd, 2),
                'total_concessions' => $totalConcessions,
                'unapproved_variance_count' => $totalUnapproved,
                'total_txns' => $totalTxns,
                'match_rate_pct' => $matchRatePct,
            ],
            'charts' => [
                'by_partner' => [
                    'labels' => array_keys($byPartner),
                    'expected_usd' => array_values(array_map(fn (array $p): float => round($p['expected'], 2), $byPartner)),
                    'actual_usd' => array_values(array_map(fn (array $p): float => round($p['actual'], 2), $byPartner)),
                    'variance_abs_usd' => array_values(array_map(fn (array $p): float => round(abs($p['variance']), 2), $byPartner)),
                ],
                'by_channel' => [
                    'labels' => array_keys($byChannel),
                    'variance_abs_usd' => array_values(array_map(fn (array $c): float => round($c['variance_abs'], 2), $byChannel)),
                    'unapproved_counts' => array_values(array_map(fn (array $c): int => $c['unapproved'], $byChannel)),
                ],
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

    private function normalizeBucket(string $raw, int $days): string
    {
        $clean = strtolower(trim($raw));
        if (str_contains($clean, '14') || $days >= 14) {
            return '14+ Days';
        }
        if (str_contains($clean, '7') || $days >= 7) {
            return '7-13 Days';
        }
        if (str_contains($clean, '3') || $days >= 3) {
            return '3-6 Days';
        }

        return '0-2 Days';
    }
}
