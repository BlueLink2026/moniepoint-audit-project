<?php

namespace App\Services;

class RevenueAssuranceService
{
    public function __construct(
        private readonly BigQueryService $bigQuery,
    ) {}

    /**
     * PRD 3: Fee Leakage Exceptions KPIs, charts, and evidence ledger.
     *
     * @return array<string, mixed>
     */
    public function getFeeLeakageData(): array
    {
        $result = $this->bigQuery->fetchTable('fee_leakage_exceptions', [], 2000, 'exception_date', 'DESC');
        $rows = $result['rows'];

        $totalShortfallUsd = 0.0;
        $totalExpectedFeeUsd = 0.0;
        $totalChargedFeeUsd = 0.0;
        $openCount = 0;
        $byChannel = [];
        $byCurrency = [];
        $byRule = [];
        $channels = [];
        $currencies = [];
        $statuses = [];

        foreach ($rows as $row) {
            $shortfall = (float) ($row['shortfall_usd'] ?? 0);
            $expected = (float) ($row['expected_fee_usd'] ?? 0);
            $charged = (float) ($row['charged_fee_usd'] ?? 0);
            $channel = (string) ($row['channel'] ?? 'Unknown');
            $currency = (string) ($row['currency'] ?? 'USD');
            $rule = (string) ($row['leakage_rule'] ?? 'Unclassified');
            $status = (string) ($row['status'] ?? 'Open');

            $totalShortfallUsd += $shortfall;
            $totalExpectedFeeUsd += $expected;
            $totalChargedFeeUsd += $charged;

            if (! in_array(strtolower($status), ['resolved', 'closed'], true)) {
                $openCount++;
            }

            $byChannel[$channel] = ($byChannel[$channel] ?? 0.0) + $shortfall;
            $byCurrency[$currency] = ($byCurrency[$currency] ?? 0.0) + $shortfall;
            $byRule[$rule] = ($byRule[$rule] ?? 0.0) + $shortfall;

            $channels[$channel] = true;
            $currencies[$currency] = true;
            $statuses[$status] = true;
        }

        arsort($byChannel);
        arsort($byCurrency);
        arsort($byRule);

        $count = count($rows);
        $captureRate = $totalExpectedFeeUsd > 0
            ? round(($totalChargedFeeUsd / $totalExpectedFeeUsd) * 100, 1)
            : 100.0;

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'kpis' => [
                'total_shortfall_usd' => round($totalShortfallUsd, 2),
                'total_exceptions' => $count,
                'open_exceptions' => $openCount,
                'avg_shortfall_usd' => $count > 0 ? round($totalShortfallUsd / $count, 2) : 0.0,
                'fee_capture_rate_pct' => $captureRate,
                'top_rule' => array_key_first($byRule) ?? 'N/A',
                'top_rule_usd' => round((float) (reset($byRule) ?: 0), 2),
            ],
            'charts' => [
                'by_channel' => [
                    'labels' => array_keys($byChannel),
                    'values_usd' => array_values(array_map(fn (float $v): float => round($v, 2), $byChannel)),
                ],
                'by_currency' => [
                    'labels' => array_keys($byCurrency),
                    'values_usd' => array_values(array_map(fn (float $v): float => round($v, 2), $byCurrency)),
                ],
            ],
            'filters' => [
                'channels' => array_keys($channels),
                'currencies' => array_keys($currencies),
                'statuses' => array_keys($statuses),
            ],
        ];
    }

    /**
     * PRD 13: Cost-to-Serve Analysis (Revenue vs. Cost combo chart, Net Margin %, Loss-Making Corridors).
     *
     * @return array<string, mixed>
     */
    public function getCostToServeData(): array
    {
        $result = $this->bigQuery->fetchTable('cost_to_serve_analysis', [], 2000, 'period_month', 'DESC');
        $rows = $result['rows'];

        $totalRevenueUsd = 0.0;
        $totalCostUsd = 0.0;
        $totalMarginUsd = 0.0;
        $corridorAgg = [];
        $monthlyAgg = [];
        $countries = [];
        $channels = [];

        foreach ($rows as $row) {
            $rev = (float) ($row['gross_revenue_usd'] ?? 0);
            $proc = (float) ($row['processing_cost_usd'] ?? 0);
            $infra = (float) ($row['infra_cost_usd'] ?? 0);
            $cost = (float) ($row['total_cost_usd'] ?? ($proc + $infra));
            $margin = (float) ($row['net_margin_usd'] ?? ($rev - $cost));
            $txns = (int) ($row['txn_count'] ?? 0);
            $country = (string) ($row['country'] ?? 'Unknown');
            $channel = (string) ($row['channel'] ?? 'Unknown');
            $currency = (string) ($row['currency'] ?? 'USD');
            $month = (string) ($row['period_month'] ?? '');

            $totalRevenueUsd += $rev;
            $totalCostUsd += $cost;
            $totalMarginUsd += $margin;

            $countries[$country] = true;
            $channels[$channel] = true;

            $corridorKey = $country.'|'.$channel;
            if (! isset($corridorAgg[$corridorKey])) {
                $corridorAgg[$corridorKey] = [
                    'country' => $country,
                    'channel' => $channel,
                    'currency' => $currency,
                    'txn_count' => 0,
                    'gross_revenue_usd' => 0.0,
                    'processing_cost_usd' => 0.0,
                    'infra_cost_usd' => 0.0,
                    'total_cost_usd' => 0.0,
                    'net_margin_usd' => 0.0,
                ];
            }

            $corridorAgg[$corridorKey]['txn_count'] += $txns;
            $corridorAgg[$corridorKey]['gross_revenue_usd'] += $rev;
            $corridorAgg[$corridorKey]['processing_cost_usd'] += $proc;
            $corridorAgg[$corridorKey]['infra_cost_usd'] += $infra;
            $corridorAgg[$corridorKey]['total_cost_usd'] += $cost;
            $corridorAgg[$corridorKey]['net_margin_usd'] += $margin;

            if ($month !== '') {
                if (! isset($monthlyAgg[$month])) {
                    $monthlyAgg[$month] = ['revenue' => 0.0, 'cost' => 0.0, 'margin' => 0.0];
                }
                $monthlyAgg[$month]['revenue'] += $rev;
                $monthlyAgg[$month]['cost'] += $cost;
                $monthlyAgg[$month]['margin'] += $margin;
            }
        }

        $corridors = array_values(array_map(function (array $item): array {
            $rev = $item['gross_revenue_usd'];
            $marginPct = $rev > 0 ? round(($item['net_margin_usd'] / $rev) * 100, 2) : 0.0;
            $item['gross_revenue_usd'] = round($rev, 2);
            $item['processing_cost_usd'] = round($item['processing_cost_usd'], 2);
            $item['infra_cost_usd'] = round($item['infra_cost_usd'], 2);
            $item['total_cost_usd'] = round($item['total_cost_usd'], 2);
            $item['net_margin_usd'] = round($item['net_margin_usd'], 2);
            $item['net_margin_pct'] = $marginPct;
            $item['is_loss_making'] = $item['net_margin_usd'] < 0;

            return $item;
        }, $corridorAgg));

        // Sort worst margin first so loss-making corridors stand out immediately
        usort($corridors, fn (array $a, array $b): int => $a['net_margin_pct'] <=> $b['net_margin_pct']);

        $lossMaking = array_values(array_filter($corridors, fn (array $c): bool => $c['is_loss_making']));
        $lossAmountUsd = abs(array_sum(array_map(fn (array $c): float => $c['net_margin_usd'], $lossMaking)));

        ksort($monthlyAgg);
        $monthlyChart = [
            'labels' => array_keys($monthlyAgg),
            'revenue_usd' => array_values(array_map(fn (array $m): float => round($m['revenue'], 2), $monthlyAgg)),
            'cost_usd' => array_values(array_map(fn (array $m): float => round($m['cost'], 2), $monthlyAgg)),
            'margin_pct' => array_values(array_map(
                fn (array $m): float => $m['revenue'] > 0 ? round(($m['margin'] / $m['revenue']) * 100, 2) : 0.0,
                $monthlyAgg,
            )),
        ];

        // Channel-level combo chart
        $channelAgg = [];
        foreach ($corridors as $c) {
            $ch = $c['channel'];
            if (! isset($channelAgg[$ch])) {
                $channelAgg[$ch] = ['revenue' => 0.0, 'cost' => 0.0, 'margin' => 0.0];
            }
            $channelAgg[$ch]['revenue'] += $c['gross_revenue_usd'];
            $channelAgg[$ch]['cost'] += $c['total_cost_usd'];
            $channelAgg[$ch]['margin'] += $c['net_margin_usd'];
        }

        $channelChart = [
            'labels' => array_keys($channelAgg),
            'revenue_usd' => array_values(array_map(fn (array $m): float => round($m['revenue'], 2), $channelAgg)),
            'cost_usd' => array_values(array_map(fn (array $m): float => round($m['cost'], 2), $channelAgg)),
            'margin_pct' => array_values(array_map(
                fn (array $m): float => $m['revenue'] > 0 ? round(($m['margin'] / $m['revenue']) * 100, 2) : 0.0,
                $channelAgg,
            )),
        ];

        $overallMarginPct = $totalRevenueUsd > 0 ? round(($totalMarginUsd / $totalRevenueUsd) * 100, 2) : 0.0;

        return [
            'source' => $result['source'],
            'corridors' => $corridors,
            'loss_making' => $lossMaking,
            'kpis' => [
                'gross_revenue_usd' => round($totalRevenueUsd, 2),
                'total_cost_usd' => round($totalCostUsd, 2),
                'net_margin_usd' => round($totalMarginUsd, 2),
                'net_margin_pct' => $overallMarginPct,
                'loss_making_count' => count($lossMaking),
                'loss_amount_usd' => round($lossAmountUsd, 2),
            ],
            'charts' => [
                'monthly_combo' => $monthlyChart,
                'channel_combo' => $channelChart,
            ],
            'filters' => [
                'countries' => array_keys($countries),
                'channels' => array_keys($channels),
            ],
        ];
    }

    /**
     * Expected & Actual Fee Revenue Analytics powered 100% by BigQuery `revenue_summary_monthly`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getRevenueSummaryData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('revenue_summary_monthly', [], 5000, 'period_month', 'DESC');
        $allRows = $result['rows'];

        $countries = $this->distinctSorted($allRows, 'country');
        $channels = $this->distinctSorted($allRows, 'channel');
        $currencies = $this->distinctSorted($allRows, 'currency');

        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $selectedChannel = trim((string) ($filters['channel'] ?? 'all'));
        $selectedCurrency = trim((string) ($filters['currency'] ?? 'all'));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedCountry, $selectedChannel, $selectedCurrency): bool {
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($selectedChannel !== '' && $selectedChannel !== 'all' && (string) ($row['channel'] ?? '') !== $selectedChannel) {
                return false;
            }
            if ($selectedCurrency !== '' && $selectedCurrency !== 'all' && (string) ($row['currency'] ?? '') !== $selectedCurrency) {
                return false;
            }

            return true;
        }));

        $totalVolumeUsd = 0.0;
        $totalExpectedUsd = 0.0;
        $totalActualUsd = 0.0;
        $totalConcessionsUsd = 0.0;
        $totalLeakageUsd = 0.0;
        $totalTxns = 0;

        $monthly = [];
        $byChannel = [];
        $byCountry = [];

        foreach ($rows as $row) {
            $month = (string) ($row['period_month'] ?? '');
            $country = (string) ($row['country'] ?? 'Unknown');
            $channel = (string) ($row['channel'] ?? 'Unknown');
            $txns = (int) ($row['txn_count'] ?? 0);
            $vol = (float) ($row['gross_volume_usd'] ?? 0);
            $exp = (float) ($row['expected_revenue_usd'] ?? 0);
            $act = (float) ($row['actual_revenue_usd'] ?? 0);
            $conc = (float) ($row['concession_waived_usd'] ?? 0);
            $leak = (float) ($row['unauthorized_leakage_usd'] ?? 0);

            $totalTxns += $txns;
            $totalVolumeUsd += $vol;
            $totalExpectedUsd += $exp;
            $totalActualUsd += $act;
            $totalConcessionsUsd += $conc;
            $totalLeakageUsd += $leak;

            if ($month !== '') {
                if (! isset($monthly[$month])) {
                    $monthly[$month] = ['volume' => 0.0, 'expected' => 0.0, 'actual' => 0.0, 'concessions' => 0.0, 'leakage' => 0.0];
                }
                $monthly[$month]['volume'] += $vol;
                $monthly[$month]['expected'] += $exp;
                $monthly[$month]['actual'] += $act;
                $monthly[$month]['concessions'] += $conc;
                $monthly[$month]['leakage'] += $leak;
            }

            if (! isset($byChannel[$channel])) {
                $byChannel[$channel] = ['expected' => 0.0, 'actual' => 0.0, 'concessions' => 0.0, 'leakage' => 0.0, 'txns' => 0];
            }
            $byChannel[$channel]['expected'] += $exp;
            $byChannel[$channel]['actual'] += $act;
            $byChannel[$channel]['concessions'] += $conc;
            $byChannel[$channel]['leakage'] += $leak;
            $byChannel[$channel]['txns'] += $txns;

            if (! isset($byCountry[$country])) {
                $byCountry[$country] = ['expected' => 0.0, 'actual' => 0.0, 'concessions' => 0.0, 'leakage' => 0.0, 'volume' => 0.0];
            }
            $byCountry[$country]['expected'] += $exp;
            $byCountry[$country]['actual'] += $act;
            $byCountry[$country]['concessions'] += $conc;
            $byCountry[$country]['leakage'] += $leak;
            $byCountry[$country]['volume'] += $vol;
        }

        ksort($monthly);
        uasort($byChannel, fn (array $a, array $b): int => $b['expected'] <=> $a['expected']);
        uasort($byCountry, fn (array $a, array $b): int => $b['expected'] <=> $a['expected']);

        $captureRatePct = $totalExpectedUsd > 0 ? round(($totalActualUsd / $totalExpectedUsd) * 100, 2) : 100.0;
        $expectedBps = $totalVolumeUsd > 0 ? round(($totalExpectedUsd / $totalVolumeUsd) * 10000, 1) : 0.0;
        $actualBps = $totalVolumeUsd > 0 ? round(($totalActualUsd / $totalVolumeUsd) * 10000, 1) : 0.0;

        // Sort detail rows descending by period_month then expected_revenue_usd
        usort($rows, function (array $a, array $b): int {
            $cmp = strcmp((string) ($b['period_month'] ?? ''), (string) ($a['period_month'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }

            return ((float) ($b['expected_revenue_usd'] ?? 0)) <=> ((float) ($a['expected_revenue_usd'] ?? 0));
        });

        return [
            'source' => $result['source'],
            'rows' => array_slice($rows, 0, 250),
            'all_rows' => $rows,
            'filters' => [
                'country' => $selectedCountry ?: 'all',
                'channel' => $selectedChannel ?: 'all',
                'currency' => $selectedCurrency ?: 'all',
            ],
            'options' => [
                'countries' => $countries,
                'channels' => $channels,
                'currencies' => $currencies,
            ],
            'kpis' => [
                'total_txns' => $totalTxns,
                'total_volume_usd' => round($totalVolumeUsd, 2),
                'total_expected_usd' => round($totalExpectedUsd, 2),
                'total_actual_usd' => round($totalActualUsd, 2),
                'total_concessions_usd' => round($totalConcessionsUsd, 2),
                'total_leakage_usd' => round($totalLeakageUsd, 2),
                'total_variance_usd' => round($totalActualUsd - $totalExpectedUsd, 2),
                'capture_rate_pct' => $captureRatePct,
                'expected_bps' => $expectedBps,
                'actual_bps' => $actualBps,
                'top_country' => array_key_first($byCountry) ?? 'N/A',
                'top_channel' => array_key_first($byChannel) ?? 'N/A',
            ],
            'charts' => [
                'monthly' => [
                    'labels' => array_keys($monthly),
                    'expected_usd' => array_values(array_map(fn (array $m): float => round($m['expected'], 2), $monthly)),
                    'actual_usd' => array_values(array_map(fn (array $m): float => round($m['actual'], 2), $monthly)),
                    'concessions_usd' => array_values(array_map(fn (array $m): float => round($m['concessions'], 2), $monthly)),
                    'leakage_usd' => array_values(array_map(fn (array $m): float => round($m['leakage'], 2), $monthly)),
                    'capture_pct' => array_values(array_map(
                        fn (array $m): float => $m['expected'] > 0 ? round(($m['actual'] / $m['expected']) * 100, 2) : 100.0,
                        $monthly,
                    )),
                ],
                'by_channel' => [
                    'labels' => array_keys($byChannel),
                    'expected_usd' => array_values(array_map(fn (array $c): float => round($c['expected'], 2), $byChannel)),
                    'actual_usd' => array_values(array_map(fn (array $c): float => round($c['actual'], 2), $byChannel)),
                    'capture_pct' => array_values(array_map(
                        fn (array $c): float => $c['expected'] > 0 ? round(($c['actual'] / $c['expected']) * 100, 2) : 100.0,
                        $byChannel,
                    )),
                ],
                'by_country' => [
                    'labels' => array_keys($byCountry),
                    'expected_usd' => array_values(array_map(fn (array $c): float => round($c['expected'], 2), $byCountry)),
                    'actual_usd' => array_values(array_map(fn (array $c): float => round($c['actual'], 2), $byCountry)),
                    'leakage_usd' => array_values(array_map(fn (array $c): float => round($c['leakage'], 2), $byCountry)),
                ],
            ],
        ];
    }

    /**
     * Overcharging Exceptions powered 100% by BigQuery `fee_overcharge_exceptions`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getOverchargingData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('fee_overcharge_exceptions', [], 2000, 'overcharge_usd', 'DESC');
        $allRows = $result['rows'];

        $countries = $this->distinctSorted($allRows, 'country');
        $channels = $this->distinctSorted($allRows, 'channel');
        $statuses = $this->distinctSorted($allRows, 'refund_status');
        $causes = $this->distinctSorted($allRows, 'root_cause');

        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $selectedChannel = trim((string) ($filters['channel'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['refund_status'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedCountry, $selectedChannel, $selectedStatus, $search): bool {
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($selectedChannel !== '' && $selectedChannel !== 'all' && (string) ($row['channel'] ?? '') !== $selectedChannel) {
                return false;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && (string) ($row['refund_status'] ?? '') !== $selectedStatus) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['overcharge_id'] ?? ''),
                    (string) ($row['transaction_id'] ?? ''),
                    (string) ($row['customer_id'] ?? ''),
                    (string) ($row['root_cause'] ?? ''),
                    (string) ($row['country'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $totalOverchargeUsd = 0.0;
        $pendingRefundUsd = 0.0;
        $pendingRefundCount = 0;
        $refundedUsd = 0.0;
        $refundedCount = 0;
        $byCause = [];
        $byCountry = [];
        $byStatus = [];

        foreach ($rows as $row) {
            $ovc = (float) ($row['overcharge_usd'] ?? 0);
            $status = (string) ($row['refund_status'] ?? 'Pending Refund');
            $cause = (string) ($row['root_cause'] ?? 'Unclassified');
            $country = (string) ($row['country'] ?? 'Unknown');

            $totalOverchargeUsd += $ovc;
            if ($status === 'Refunded') {
                $refundedUsd += $ovc;
                $refundedCount++;
            } else {
                $pendingRefundUsd += $ovc;
                $pendingRefundCount++;
            }

            $byCause[$cause] = ($byCause[$cause] ?? 0.0) + $ovc;
            $byCountry[$country] = ($byCountry[$country] ?? 0.0) + $ovc;
            $byStatus[$status] = ($byStatus[$status] ?? 0) + 1;
        }

        arsort($byCause);
        arsort($byCountry);

        $count = count($rows);

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'country' => $selectedCountry ?: 'all',
                'channel' => $selectedChannel ?: 'all',
                'refund_status' => $selectedStatus ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'countries' => $countries,
                'channels' => $channels,
                'statuses' => $statuses,
                'causes' => $causes,
            ],
            'kpis' => [
                'total_overcharge_usd' => round($totalOverchargeUsd, 2),
                'total_cases' => $count,
                'pending_refund_usd' => round($pendingRefundUsd, 2),
                'pending_refund_count' => $pendingRefundCount,
                'refunded_usd' => round($refundedUsd, 2),
                'refunded_count' => $refundedCount,
                'avg_overcharge_usd' => $count > 0 ? round($totalOverchargeUsd / $count, 2) : 0.0,
                'top_root_cause' => array_key_first($byCause) ?? 'N/A',
            ],
            'charts' => [
                'by_cause' => [
                    'labels' => array_keys($byCause),
                    'values_usd' => array_values(array_map(fn (float $v): float => round($v, 2), $byCause)),
                ],
                'by_country' => [
                    'labels' => array_keys($byCountry),
                    'values_usd' => array_values(array_map(fn (float $v): float => round($v, 2), $byCountry)),
                ],
                'by_status' => [
                    'labels' => array_keys($byStatus),
                    'counts' => array_values($byStatus),
                ],
            ],
        ];
    }

    public const RECOVERY_STATUSES = [
        'Identified',
        'Invoiced',
        'Disputed',
        'Partially Recovered',
        'Recovered',
    ];

    /**
     * Revenue Recovery Pipeline powered 100% by BigQuery `revenue_recoveries`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getRecoveryData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('revenue_recoveries', [], 2000, 'shortfall_usd', 'DESC');
        $allRows = $result['rows'];

        $countries = $this->distinctSorted($allRows, 'country');
        $channels = $this->distinctSorted($allRows, 'channel');
        $owners = $this->distinctSorted($allRows, 'owner');

        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $selectedChannel = trim((string) ($filters['channel'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['recovery_status'] ?? 'all'));
        $selectedOwner = trim((string) ($filters['owner'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedCountry, $selectedChannel, $selectedStatus, $selectedOwner, $search): bool {
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($selectedChannel !== '' && $selectedChannel !== 'all' && (string) ($row['channel'] ?? '') !== $selectedChannel) {
                return false;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && (string) ($row['recovery_status'] ?? '') !== $selectedStatus) {
                return false;
            }
            if ($selectedOwner !== '' && $selectedOwner !== 'all' && (string) ($row['owner'] ?? '') !== $selectedOwner) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['recovery_id'] ?? ''),
                    (string) ($row['transaction_id'] ?? ''),
                    (string) ($row['customer_id'] ?? ''),
                    (string) ($row['owner'] ?? ''),
                    (string) ($row['country'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $totalShortfallUsd = 0.0;
        $totalRecoveredUsd = 0.0;
        $disputedUsd = 0.0;
        $disputedCount = 0;
        $statusAmounts = array_fill_keys(self::RECOVERY_STATUSES, 0.0);
        $statusCounts = array_fill_keys(self::RECOVERY_STATUSES, 0);
        $byOwner = [];

        foreach ($rows as $row) {
            $shortfall = (float) ($row['shortfall_usd'] ?? 0);
            $recovered = (float) ($row['recovered_usd'] ?? 0);
            $status = (string) ($row['recovery_status'] ?? 'Identified');
            $owner = (string) ($row['owner'] ?? 'Unassigned');

            $totalShortfallUsd += $shortfall;
            $totalRecoveredUsd += $recovered;

            if ($status === 'Disputed') {
                $disputedUsd += max(0.0, $shortfall - $recovered);
                $disputedCount++;
            }

            $statusAmounts[$status] = ($statusAmounts[$status] ?? 0.0) + $shortfall;
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;

            if (! isset($byOwner[$owner])) {
                $byOwner[$owner] = ['shortfall' => 0.0, 'recovered' => 0.0];
            }
            $byOwner[$owner]['shortfall'] += $shortfall;
            $byOwner[$owner]['recovered'] += $recovered;
        }

        uasort($byOwner, fn (array $a, array $b): int => $b['recovered'] <=> $a['recovered']);

        $outstandingUsd = max(0.0, $totalShortfallUsd - $totalRecoveredUsd);
        $recoveryRatePct = $totalShortfallUsd > 0 ? round(($totalRecoveredUsd / $totalShortfallUsd) * 100, 1) : 0.0;

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'country' => $selectedCountry ?: 'all',
                'channel' => $selectedChannel ?: 'all',
                'recovery_status' => $selectedStatus ?: 'all',
                'owner' => $selectedOwner ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'countries' => $countries,
                'channels' => $channels,
                'owners' => $owners,
                'statuses' => self::RECOVERY_STATUSES,
            ],
            'kpis' => [
                'total_shortfall_usd' => round($totalShortfallUsd, 2),
                'total_recovered_usd' => round($totalRecoveredUsd, 2),
                'outstanding_usd' => round($outstandingUsd, 2),
                'recovery_rate_pct' => $recoveryRatePct,
                'disputed_usd' => round($disputedUsd, 2),
                'disputed_count' => $disputedCount,
                'total_cases' => count($rows),
            ],
            'charts' => [
                'by_status' => [
                    'labels' => array_keys($statusAmounts),
                    'amounts_usd' => array_values(array_map(fn (float $v): float => round($v, 2), $statusAmounts)),
                    'counts' => array_values($statusCounts),
                ],
                'by_owner' => [
                    'labels' => array_keys($byOwner),
                    'shortfall_usd' => array_values(array_map(fn (array $o): float => round($o['shortfall'], 2), $byOwner)),
                    'recovered_usd' => array_values(array_map(fn (array $o): float => round($o['recovered'], 2), $byOwner)),
                ],
            ],
        ];
    }

    public function updateRecoveryStatus(string $recoveryId, string $status, float $shortfallUsd): void
    {
        $updates = ['recovery_status' => $status];

        if ($status === 'Recovered') {
            $updates['recovered_usd'] = round($shortfallUsd, 2);
        } elseif ($status === 'Partially Recovered') {
            $updates['recovered_usd'] = round($shortfallUsd * 0.5, 2);
        } elseif (in_array($status, ['Identified', 'Invoiced', 'Disputed'], true)) {
            $updates['recovered_usd'] = 0.0;
        }

        $this->bigQuery->updateTableRow('revenue_recoveries', 'recovery_id', $recoveryId, $updates);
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
