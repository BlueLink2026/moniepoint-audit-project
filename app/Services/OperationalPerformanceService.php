<?php

namespace App\Services;

class OperationalPerformanceService
{
    public function __construct(
        private readonly BigQueryService $bigQuery,
    ) {}

    /**
     * PRD 6: Channel Uptime & Incidents (Uptime % scorecards, MTTR, incident timeline, SLA breaches).
     *
     * @return array<string, mixed>
     */
    public function getChannelUptimeData(): array
    {
        $result = $this->bigQuery->fetchTable('channel_uptime_incidents', [], 2000, 'incident_date', 'DESC');
        $rows = $result['rows'];

        $count = count($rows);
        $uptimeSum = 0.0;
        $downtimeTotal = 0;
        $mttrSum = 0;
        $slaBreaches = 0;
        $revenueImpactUsd = 0.0;
        $channelAgg = [];
        $monthlyAgg = [];
        $countries = [];

        foreach ($rows as $row) {
            $uptime = (float) ($row['uptime_pct'] ?? 99.9);
            $downtime = (int) ($row['downtime_minutes'] ?? 0);
            $mttr = (int) ($row['mttr_minutes'] ?? 0);
            $breached = (bool) ($row['sla_breached'] ?? false);
            $impact = (float) ($row['revenue_impact_usd'] ?? 0);
            $channel = (string) ($row['channel'] ?? 'Unknown');
            $month = (string) ($row['month_key'] ?? '');
            $country = (string) ($row['country'] ?? 'Unknown');

            $uptimeSum += $uptime;
            $downtimeTotal += $downtime;
            $mttrSum += $mttr;
            $revenueImpactUsd += $impact;
            $countries[$country] = true;
            if ($breached) {
                $slaBreaches++;
            }

            if (! isset($channelAgg[$channel])) {
                $channelAgg[$channel] = [
                    'channel' => $channel,
                    'uptime_sum' => 0.0,
                    'mttr_sum' => 0,
                    'downtime_total' => 0,
                    'incidents' => 0,
                    'sla_breaches' => 0,
                    'revenue_impact_usd' => 0.0,
                ];
            }

            $channelAgg[$channel]['uptime_sum'] += $uptime;
            $channelAgg[$channel]['mttr_sum'] += $mttr;
            $channelAgg[$channel]['downtime_total'] += $downtime;
            $channelAgg[$channel]['incidents']++;
            $channelAgg[$channel]['revenue_impact_usd'] += $impact;
            if ($breached) {
                $channelAgg[$channel]['sla_breaches']++;
            }

            if ($month !== '') {
                if (! isset($monthlyAgg[$month])) {
                    $monthlyAgg[$month] = ['uptime_sum' => 0.0, 'count' => 0, 'downtime' => 0, 'mttr_sum' => 0];
                }
                $monthlyAgg[$month]['uptime_sum'] += $uptime;
                $monthlyAgg[$month]['count']++;
                $monthlyAgg[$month]['downtime'] += $downtime;
                $monthlyAgg[$month]['mttr_sum'] += $mttr;
            }
        }

        $scorecards = array_values(array_map(function (array $c): array {
            $avgUptime = $c['incidents'] > 0 ? round($c['uptime_sum'] / $c['incidents'], 3) : 100.0;
            $avgMttr = $c['incidents'] > 0 ? (int) round($c['mttr_sum'] / $c['incidents']) : 0;

            return [
                'channel' => $c['channel'],
                'avg_uptime_pct' => $avgUptime,
                'avg_mttr_minutes' => $avgMttr,
                'downtime_minutes' => $c['downtime_total'],
                'incidents' => $c['incidents'],
                'sla_breaches' => $c['sla_breaches'],
                'revenue_impact_usd' => round($c['revenue_impact_usd'], 2),
                'meets_sla' => $avgUptime >= 99.900,
            ];
        }, $channelAgg));

        usort($scorecards, fn (array $a, array $b): int => $a['avg_uptime_pct'] <=> $b['avg_uptime_pct']);

        ksort($monthlyAgg);
        $monthlyChart = [
            'labels' => array_keys($monthlyAgg),
            'uptime_pct' => array_values(array_map(
                fn (array $m): float => $m['count'] > 0 ? round($m['uptime_sum'] / $m['count'], 3) : 99.9,
                $monthlyAgg,
            )),
            'mttr_minutes' => array_values(array_map(
                fn (array $m): int => $m['count'] > 0 ? (int) round($m['mttr_sum'] / $m['count']) : 0,
                $monthlyAgg,
            )),
            'downtime_minutes' => array_values(array_map(fn (array $m): int => $m['downtime'], $monthlyAgg)),
        ];

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'scorecards' => $scorecards,
            'kpis' => [
                'avg_uptime_pct' => $count > 0 ? round($uptimeSum / $count, 3) : 99.95,
                'avg_mttr_minutes' => $count > 0 ? (int) round($mttrSum / $count) : 0,
                'total_downtime_minutes' => $downtimeTotal,
                'sla_breaches' => $slaBreaches,
                'total_incidents' => $count,
                'revenue_impact_usd' => round($revenueImpactUsd, 2),
            ],
            'charts' => [
                'monthly' => $monthlyChart,
            ],
            'filters' => [
                'channels' => array_column($scorecards, 'channel'),
                'countries' => array_keys($countries),
                'severities' => ['Critical', 'High', 'Medium', 'Low'],
            ],
        ];
    }

    /**
     * PRD 14: People & Reward Review (Ghost workers, unauthorized salary spikes, compliance training).
     *
     * @return array<string, mixed>
     */
    public function getPeopleRewardData(): array
    {
        $result = $this->bigQuery->fetchTable('hr_payroll_review', [], 2000, 'review_month', 'DESC');
        $rows = $result['rows'];

        $totalReviewed = count($rows);
        $ghostWorkers = 0;
        $salarySpikes = 0;
        $overdueTraining = 0;
        $trainingPctSum = 0.0;
        $flaggedPayrollUsd = 0.0;
        $byCategory = [];
        $deptTraining = [];
        $countries = [];

        foreach ($rows as $row) {
            $category = (string) ($row['exception_category'] ?? 'Compliant');
            $dept = (string) ($row['department'] ?? 'Operations');
            $country = (string) ($row['country'] ?? 'Unknown');
            $trainingPct = (float) ($row['training_completion_pct'] ?? 100);
            $salary = (float) ($row['base_salary_usd'] ?? 0);

            $trainingPctSum += $trainingPct;
            $countries[$country] = true;
            $byCategory[$category] = ($byCategory[$category] ?? 0) + 1;

            if ((bool) ($row['ghost_worker_flag'] ?? false)) {
                $ghostWorkers++;
                $flaggedPayrollUsd += $salary;
            }
            if ((bool) ($row['unauthorized_spike_flag'] ?? false)) {
                $salarySpikes++;
                $flaggedPayrollUsd += max(0.0, $salary - (float) ($row['prev_salary_usd'] ?? $salary));
            }
            if ((bool) ($row['training_overdue_flag'] ?? false)) {
                $overdueTraining++;
            }

            if (! isset($deptTraining[$dept])) {
                $deptTraining[$dept] = ['sum' => 0.0, 'count' => 0, 'overdue' => 0];
            }
            $deptTraining[$dept]['sum'] += $trainingPct;
            $deptTraining[$dept]['count']++;
            if ((bool) ($row['training_overdue_flag'] ?? false)) {
                $deptTraining[$dept]['overdue']++;
            }
        }

        $deptRates = [];
        foreach ($deptTraining as $dept => $stats) {
            $deptRates[$dept] = round($stats['count'] > 0 ? $stats['sum'] / $stats['count'] : 0, 1);
        }
        asort($deptRates);

        // Sort anomalies to top of table
        usort($rows, function (array $a, array $b): int {
            $score = fn (array $r): int => match ((string) ($r['severity'] ?? 'Low')) {
                'Critical' => 4,
                'High' => 3,
                'Medium' => 2,
                default => 1,
            };

            return $score($b) <=> $score($a);
        });

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'kpis' => [
                'total_reviewed' => $totalReviewed,
                'ghost_workers' => $ghostWorkers,
                'salary_spikes' => $salarySpikes,
                'overdue_training' => $overdueTraining,
                'avg_training_pct' => $totalReviewed > 0 ? round($trainingPctSum / $totalReviewed, 1) : 100.0,
                'flagged_payroll_usd' => round($flaggedPayrollUsd, 2),
            ],
            'charts' => [
                'category_labels' => array_keys($byCategory),
                'category_counts' => array_values($byCategory),
                'dept_labels' => array_keys($deptRates),
                'dept_completion_pct' => array_values($deptRates),
            ],
            'filters' => [
                'categories' => array_keys($byCategory),
                'departments' => array_keys($deptTraining),
                'countries' => array_keys($countries),
            ],
        ];
    }

    /**
     * Channel Failure Rates powered 100% by live BigQuery `channel_failure_rates` view.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getFailureRatesData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('channel_failure_rates', [], 5000, 'period_month', 'DESC');
        $allRows = $result['rows'];

        $countries = $this->distinctSorted($allRows, 'country');
        $channels = $this->distinctSorted($allRows, 'channel');
        $segments = $this->distinctSorted($allRows, 'customer_segment');
        $products = $this->distinctSorted($allRows, 'product');

        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $selectedChannel = trim((string) ($filters['channel'] ?? 'all'));
        $selectedSegment = trim((string) ($filters['customer_segment'] ?? 'all'));
        $selectedProduct = trim((string) ($filters['product'] ?? 'all'));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedCountry, $selectedChannel, $selectedSegment, $selectedProduct): bool {
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($selectedChannel !== '' && $selectedChannel !== 'all' && (string) ($row['channel'] ?? '') !== $selectedChannel) {
                return false;
            }
            if ($selectedSegment !== '' && $selectedSegment !== 'all' && (string) ($row['customer_segment'] ?? '') !== $selectedSegment) {
                return false;
            }
            if ($selectedProduct !== '' && $selectedProduct !== 'all' && (string) ($row['product'] ?? '') !== $selectedProduct) {
                return false;
            }

            return true;
        }));

        $totalTxns = 0;
        $totalSuccess = 0;
        $totalFailed = 0;
        $totalPending = 0;
        $failedVolUsd = 0.0;
        $monthly = [];
        $byChannel = [];

        foreach ($rows as $row) {
            $month = (string) ($row['period_month'] ?? '');
            $channel = (string) ($row['channel'] ?? 'Unknown');
            $txns = (int) ($row['total_txns'] ?? 0);
            $succ = (int) ($row['success_count'] ?? 0);
            $fail = (int) ($row['failed_count'] ?? 0);
            $pend = (int) ($row['pending_count'] ?? 0);
            $fVol = (float) ($row['failed_volume_usd'] ?? 0);

            $totalTxns += $txns;
            $totalSuccess += $succ;
            $totalFailed += $fail;
            $totalPending += $pend;
            $failedVolUsd += $fVol;

            if ($month !== '') {
                if (! isset($monthly[$month])) {
                    $monthly[$month] = ['txns' => 0, 'failed' => 0, 'pending' => 0];
                }
                $monthly[$month]['txns'] += $txns;
                $monthly[$month]['failed'] += $fail;
                $monthly[$month]['pending'] += $pend;
            }

            if (! isset($byChannel[$channel])) {
                $byChannel[$channel] = ['txns' => 0, 'failed' => 0, 'pending' => 0, 'failed_vol' => 0.0];
            }
            $byChannel[$channel]['txns'] += $txns;
            $byChannel[$channel]['failed'] += $fail;
            $byChannel[$channel]['pending'] += $pend;
            $byChannel[$channel]['failed_vol'] += $fVol;
        }

        ksort($monthly);
        $channelRates = [];
        foreach ($byChannel as $ch => $stat) {
            $channelRates[$ch] = $stat['txns'] > 0 ? round(($stat['failed'] / $stat['txns']) * 100, 2) : 0.0;
        }
        arsort($channelRates);

        usort($rows, fn (array $a, array $b): int => ((float) ($b['failure_rate_pct'] ?? 0)) <=> ((float) ($a['failure_rate_pct'] ?? 0)));

        $overallFailPct = $totalTxns > 0 ? round(($totalFailed / $totalTxns) * 100, 2) : 0.0;
        $overallPendPct = $totalTxns > 0 ? round(($totalPending / $totalTxns) * 100, 2) : 0.0;

        return [
            'source' => $result['source'],
            'rows' => array_slice($rows, 0, 250),
            'all_rows' => $rows,
            'filters' => [
                'country' => $selectedCountry ?: 'all',
                'channel' => $selectedChannel ?: 'all',
                'customer_segment' => $selectedSegment ?: 'all',
                'product' => $selectedProduct ?: 'all',
            ],
            'options' => [
                'countries' => $countries,
                'channels' => $channels,
                'segments' => $segments,
                'products' => $products,
            ],
            'kpis' => [
                'total_txns' => $totalTxns,
                'failed_count' => $totalFailed,
                'pending_count' => $totalPending,
                'failure_rate_pct' => $overallFailPct,
                'pending_rate_pct' => $overallPendPct,
                'failed_volume_usd' => round($failedVolUsd, 2),
                'worst_channel' => array_key_first($channelRates) ?? 'N/A',
                'worst_channel_rate' => (float) (reset($channelRates) ?: 0.0),
            ],
            'charts' => [
                'monthly' => [
                    'labels' => array_keys($monthly),
                    'failure_pct' => array_values(array_map(fn (array $m): float => $m['txns'] > 0 ? round(($m['failed'] / $m['txns']) * 100, 2) : 0.0, $monthly)),
                    'pending_pct' => array_values(array_map(fn (array $m): float => $m['txns'] > 0 ? round(($m['pending'] / $m['txns']) * 100, 2) : 0.0, $monthly)),
                ],
                'by_channel' => [
                    'labels' => array_keys($channelRates),
                    'failure_pct' => array_values($channelRates),
                ],
            ],
        ];
    }

    /**
     * Processing Delays powered 100% by live BigQuery `channel_processing_delays`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getProcessingDelaysData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('channel_processing_delays', [], 2000, 'event_date', 'DESC');
        $allRows = $result['rows'];

        $countries = $this->distinctSorted($allRows, 'country');
        $channels = $this->distinctSorted($allRows, 'channel');
        $partners = $this->distinctSorted($allRows, 'settlement_partner');
        $statuses = $this->distinctSorted($allRows, 'status');

        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $selectedChannel = trim((string) ($filters['channel'] ?? 'all'));
        $selectedPartner = trim((string) ($filters['partner'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['status'] ?? 'all'));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedCountry, $selectedChannel, $selectedPartner, $selectedStatus): bool {
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($selectedChannel !== '' && $selectedChannel !== 'all' && (string) ($row['channel'] ?? '') !== $selectedChannel) {
                return false;
            }
            if ($selectedPartner !== '' && $selectedPartner !== 'all' && (string) ($row['settlement_partner'] ?? '') !== $selectedPartner) {
                return false;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && (string) ($row['status'] ?? '') !== $selectedStatus) {
                return false;
            }

            return true;
        }));

        $count = count($rows);
        $avgSum = 0;
        $p95Sum = 0;
        $delayedTxns = 0;
        $slaBreaches = 0;
        $byChannel = [];
        $byReason = [];

        foreach ($rows as $row) {
            $avg = (int) ($row['avg_latency_ms'] ?? 0);
            $p95 = (int) ($row['p95_latency_ms'] ?? 0);
            $sla = (int) ($row['sla_threshold_ms'] ?? 2500);
            $txns = (int) ($row['txn_count_delayed'] ?? 0);
            $breach = filter_var($row['sla_breached'] ?? false, FILTER_VALIDATE_BOOL);
            $channel = (string) ($row['channel'] ?? 'Unknown');
            $reason = (string) ($row['delay_reason'] ?? 'Unknown');

            $avgSum += $avg;
            $p95Sum += $p95;
            $delayedTxns += $txns;
            if ($breach) {
                $slaBreaches++;
            }

            if (! isset($byChannel[$channel])) {
                $byChannel[$channel] = ['avg_sum' => 0, 'p95_sum' => 0, 'sla_sum' => 0, 'count' => 0];
            }
            $byChannel[$channel]['avg_sum'] += $avg;
            $byChannel[$channel]['p95_sum'] += $p95;
            $byChannel[$channel]['sla_sum'] += $sla;
            $byChannel[$channel]['count']++;

            $byReason[$reason] = ($byReason[$reason] ?? 0) + 1;
        }

        arsort($byReason);
        $channelLabels = array_keys($byChannel);
        $channelAvg = [];
        $channelP95 = [];
        $channelSla = [];
        foreach ($byChannel as $stat) {
            $c = max(1, $stat['count']);
            $channelAvg[] = (int) round($stat['avg_sum'] / $c);
            $channelP95[] = (int) round($stat['p95_sum'] / $c);
            $channelSla[] = (int) round($stat['sla_sum'] / $c);
        }

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'country' => $selectedCountry ?: 'all',
                'channel' => $selectedChannel ?: 'all',
                'partner' => $selectedPartner ?: 'all',
                'status' => $selectedStatus ?: 'all',
            ],
            'options' => [
                'countries' => $countries,
                'channels' => $channels,
                'partners' => $partners,
                'statuses' => $statuses,
            ],
            'kpis' => [
                'total_events' => $count,
                'avg_latency_ms' => $count > 0 ? (int) round($avgSum / $count) : 0,
                'p95_latency_ms' => $count > 0 ? (int) round($p95Sum / $count) : 0,
                'sla_breaches' => $slaBreaches,
                'delayed_txns' => $delayedTxns,
                'top_reason' => array_key_first($byReason) ?? 'N/A',
            ],
            'charts' => [
                'channel_labels' => $channelLabels,
                'channel_avg_ms' => $channelAvg,
                'channel_p95_ms' => $channelP95,
                'channel_sla_ms' => $channelSla,
                'reason_labels' => array_keys($byReason),
                'reason_counts' => array_values($byReason),
            ],
        ];
    }

    /**
     * Data Freshness Monitor powered 100% by live BigQuery `data_freshness_monitor` view (`__TABLES__`).
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getDataFreshnessData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('data_freshness_monitor', [], 200, 'hours_since_update', 'ASC');
        $allRows = $result['rows'];

        $selectedType = trim((string) ($filters['table_type'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['freshness_status'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedType, $selectedStatus, $search): bool {
            if ($selectedType !== '' && $selectedType !== 'all' && strcasecmp((string) ($row['table_type'] ?? ''), $selectedType) !== 0) {
                return false;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && strcasecmp((string) ($row['freshness_status'] ?? ''), $selectedStatus) !== 0) {
                return false;
            }
            if ($search !== '' && ! str_contains(strtolower((string) ($row['table_name'] ?? '')), $search)) {
                return false;
            }

            return true;
        }));

        $freshCount = 0;
        $watchCount = 0;
        $staleCount = 0;
        $tableCount = 0;
        $viewCount = 0;
        $totalRows = 0;
        $totalSizeMb = 0.0;

        foreach ($rows as $row) {
            $status = (string) ($row['freshness_status'] ?? 'Fresh');
            $type = (string) ($row['table_type'] ?? 'TABLE');
            $totalRows += (int) ($row['row_count'] ?? 0);
            $totalSizeMb += (float) ($row['size_mb'] ?? 0);

            if ($type === 'VIEW') {
                $viewCount++;
            } else {
                $tableCount++;
            }

            if ($status === 'Fresh') {
                $freshCount++;
            } elseif ($status === 'Watch') {
                $watchCount++;
            } else {
                $staleCount++;
            }
        }

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'table_type' => $selectedType ?: 'all',
                'freshness_status' => $selectedStatus ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'kpis' => [
                'total_assets' => count($rows),
                'table_count' => $tableCount,
                'view_count' => $viewCount,
                'fresh_count' => $freshCount,
                'watch_count' => $watchCount,
                'stale_count' => $staleCount,
                'total_rows' => $totalRows,
                'total_size_mb' => round($totalSizeMb, 3),
            ],
            'charts' => [
                'status_labels' => ['Fresh (<=24h)', 'Watch (24-72h)', 'Stale (>72h)'],
                'status_counts' => [$freshCount, $watchCount, $staleCount],
                'type_labels' => ['Tables', 'Views'],
                'type_counts' => [$tableCount, $viewCount],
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
