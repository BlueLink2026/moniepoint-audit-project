<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class ExecutiveOverviewService
{
    public function __construct(
        private readonly BigQueryService $bigQuery,
    ) {}

    /**
     * Aggregate all KPIs, aging breakdown, control priorities, and latest ratios
     * for the Executive Overview landing page (PRD 1).
     *
     * @return array<string, mixed>
     */
    public function getOverviewData(): array
    {
        $reconData = $this->bigQuery->fetchTable('reconciliation_aging', [], 2000);
        $feeData = $this->bigQuery->fetchTable('fee_leakage_exceptions', [], 2000);
        $fraudData = $this->bigQuery->fetchTable('fraud_alerts', [], 2000);
        $kycData = $this->bigQuery->fetchTable('kyc_limit_breaches', [], 2000);
        $glData = $this->bigQuery->fetchTable('gl_doa_exceptions', [], 2000);
        $hrData = $this->bigQuery->fetchTable('hr_payroll_review', [], 2000);
        $plansData = $this->bigQuery->fetchTable('risk_audit_plans', [], 500);
        $uptimeData = $this->bigQuery->fetchTable('channel_uptime_incidents', [], 1000);
        $ratiosData = $this->bigQuery->fetchTable('financial_regulatory_ratios', ['entity_region' => 'Global Consolidated'], 50, 'period_date', 'ASC');

        $reconRows = $reconData['rows'];
        $feeRows = $feeData['rows'];
        $fraudRows = $fraudData['rows'];
        $kycRows = $kycData['rows'];
        $glRows = $glData['rows'];
        $hrRows = $hrData['rows'];
        $planRows = $plansData['rows'];
        $uptimeRows = $uptimeData['rows'];

        // 1. Unreconciled Exposure & Aging Buckets
        $buckets = [
            '0-2 Days' => ['label' => '0 to 2 days', 'status' => 'Pending Match', 'count' => 0, 'amount_usd' => 0.0, 'bar_class' => 'bg-sky-400'],
            '3-6 Days' => ['label' => '3 to 6 days', 'status' => 'Investigating', 'count' => 0, 'amount_usd' => 0.0, 'bar_class' => 'bg-[#0052FF]'],
            '7-13 Days' => ['label' => '7 to 13 days', 'status' => 'Escalated', 'count' => 0, 'amount_usd' => 0.0, 'bar_class' => 'bg-[#0047AB]'],
            '14+ Days' => ['label' => '14+ days', 'status' => 'Critical Escalation', 'count' => 0, 'amount_usd' => 0.0, 'bar_class' => 'bg-[#0B2545]'],
        ];

        $totalUnreconciledUsd = 0.0;
        $partnerTotals = [];

        foreach ($reconRows as $row) {
            $amount = $this->numericValue($row, ['amount_usd', 'unreconciled_amount_usd', 'exposure_usd', 'amount']);
            $days = (int) $this->numericValue($row, ['days_unmatched', 'aging_days', 'days_aged']);
            $rawBucket = (string) $this->stringValue($row, ['aging_bucket', 'age_bucket'], '');
            $bucketKey = $this->normalizeAgingBucket($rawBucket, $days);

            $buckets[$bucketKey]['count']++;
            $buckets[$bucketKey]['amount_usd'] += $amount;
            $totalUnreconciledUsd += $amount;

            $partner = $this->stringValue($row, ['settlement_partner', 'partner', 'rail'], 'Other');
            $partnerTotals[$partner] = ($partnerTotals[$partner] ?? 0.0) + $amount;
        }

        arsort($partnerTotals);
        $topPartners = [];
        foreach (array_slice($partnerTotals, 0, 4, true) as $partnerName => $partnerUsd) {
            $topPartners[] = [
                'partner' => $partnerName,
                'amount_usd' => round($partnerUsd, 2),
                'share_pct' => $totalUnreconciledUsd > 0 ? round(($partnerUsd / $totalUnreconciledUsd) * 100, 1) : 0.0,
            ];
        }

        $agingBreakdown = [];
        foreach ($buckets as $key => $bucket) {
            $pct = $totalUnreconciledUsd > 0 ? round(($bucket['amount_usd'] / $totalUnreconciledUsd) * 100, 1) : 0.0;
            $agingBreakdown[] = [
                'key' => $key,
                'label' => $bucket['label'],
                'status' => $bucket['status'],
                'count' => $bucket['count'],
                'amount_usd' => round($bucket['amount_usd'], 2),
                'share_pct' => $pct,
                'bar_class' => $bucket['bar_class'],
            ];
        }

        // 2. Potential Fee Leakage
        $totalLeakageUsd = 0.0;
        $openLeakageCount = 0;
        $channelLeakage = [];

        foreach ($feeRows as $row) {
            $shortfall = $this->numericValue($row, ['shortfall_usd', 'fee_shortfall_usd', 'leakage_usd', 'leakage_amount_usd']);
            $status = strtolower($this->stringValue($row, ['status'], 'open'));
            $channel = $this->stringValue($row, ['channel', 'payment_channel'], 'POS Terminal');

            $totalLeakageUsd += $shortfall;
            if (! in_array($status, ['resolved', 'closed'], true)) {
                $openLeakageCount++;
            }
            $channelLeakage[$channel] = ($channelLeakage[$channel] ?? 0.0) + $shortfall;
        }
        arsort($channelLeakage);
        $topLeakageChannel = array_key_first($channelLeakage) ?? 'POS Terminal';

        // 3. Fraud Alerts
        $totalFraudCount = count($fraudRows);
        $fraudExposureUsd = 0.0;
        $highRiskFraudCount = 0;
        $openFraudCount = 0;
        $fraudByType = [];

        foreach ($fraudRows as $row) {
            $amount = $this->numericValue($row, ['amount_usd', 'txn_amount_usd', 'amount']);
            $risk = (int) $this->numericValue($row, ['risk_score', 'score']);
            $triage = strtolower($this->stringValue($row, ['triage_status', 'status'], 'new'));
            $type = $this->stringValue($row, ['alert_type', 'rule_type', 'pattern'], 'Late-Night High-Value');

            $fraudExposureUsd += $amount;
            if ($risk >= 85) {
                $highRiskFraudCount++;
            }
            if (! in_array($triage, ['false positive', 'closed', 'resolved'], true)) {
                $openFraudCount++;
            }
            $fraudByType[$type] = ($fraudByType[$type] ?? 0) + 1;
        }
        arsort($fraudByType);

        // 4. Control Priorities Matrix (Critical Findings, Completed Checks, Overdue Actions)
        $priorities = $this->buildControlPriorities(
            $agingBreakdown,
            $feeRows,
            $fraudRows,
            $kycRows,
            $glRows,
            $hrRows,
            $planRows,
            $uptimeRows,
        );

        // 5. Latest Global Regulatory Ratios Snapshot
        $latestRatio = null;
        if ($ratiosData['rows'] !== []) {
            $latestRatio = end($ratiosData['rows']);
        }

        return [
            'sources' => [
                'reconciliation' => $reconData['source'],
                'fee_leakage' => $feeData['source'],
                'fraud' => $fraudData['source'],
                'ratios' => $ratiosData['source'],
            ],
            'hero' => [
                'unreconciled_usd' => round($totalUnreconciledUsd, 2),
                'unreconciled_count' => count($reconRows),
                'aged_14_plus_count' => $buckets['14+ Days']['count'],
                'aged_14_plus_usd' => round($buckets['14+ Days']['amount_usd'], 2),
                'fee_leakage_usd' => round($totalLeakageUsd, 2),
                'fee_leakage_count' => count($feeRows),
                'open_leakage_count' => $openLeakageCount,
                'top_leakage_channel' => $topLeakageChannel,
                'fraud_alerts_count' => $totalFraudCount,
                'fraud_open_count' => $openFraudCount,
                'fraud_high_risk_count' => $highRiskFraudCount,
                'fraud_exposure_usd' => round($fraudExposureUsd, 2),
                'top_fraud_pattern' => array_key_first($fraudByType) ?? 'Late-Night High-Value',
            ],
            'aging_breakdown' => $agingBreakdown,
            'top_partners' => $topPartners,
            'priorities' => $priorities,
            'latest_ratio' => $latestRatio,
            'synced_at' => CarbonImmutable::now()->format('M j, Y H:i').' UTC',
        ];
    }

    /**
     * Build detailed 24-month Financial & Regulatory Ratios dataset (PRD 12).
     *
     * @return array<string, mixed>
     */
    public function getFinancialRatiosData(?string $entityRegion = null): array
    {
        $all = $this->bigQuery->fetchTable('financial_regulatory_ratios', [], 500, 'period_date', 'ASC');
        $rows = $all['rows'];

        $entities = array_values(array_unique(array_map(
            fn (array $row): string => (string) ($row['entity_region'] ?? 'Global Consolidated'),
            $rows,
        )));

        if ($entities === []) {
            $entities = ['Global Consolidated'];
        }

        $selectedEntity = ($entityRegion !== null && in_array($entityRegion, $entities, true))
            ? $entityRegion
            : (in_array('Global Consolidated', $entities, true) ? 'Global Consolidated' : $entities[0]);

        $series = array_values(array_filter(
            $rows,
            fn (array $row): bool => (string) ($row['entity_region'] ?? '') === $selectedEntity,
        ));

        usort($series, fn (array $a, array $b): int => strcmp((string) ($a['period_month'] ?? ''), (string) ($b['period_month'] ?? '')));

        $latest = $series !== [] ? $series[count($series) - 1] : null;
        $previous = count($series) >= 2 ? $series[count($series) - 2] : null;

        $breachMonthsCount = count(array_filter($series, fn (array $r): bool => (bool) ($r['any_breach'] ?? false)));

        $entitySummary = [];
        foreach ($entities as $entityName) {
            $entityRows = array_values(array_filter($rows, fn (array $r): bool => (string) ($r['entity_region'] ?? '') === $entityName));
            usort($entityRows, fn (array $a, array $b): int => strcmp((string) ($a['period_month'] ?? ''), (string) ($b['period_month'] ?? '')));
            $lastRow = $entityRows !== [] ? end($entityRows) : null;
            $breaches = count(array_filter($entityRows, fn (array $r): bool => (bool) ($r['any_breach'] ?? false)));

            $entitySummary[] = [
                'entity_region' => $entityName,
                'latest_car' => $lastRow ? (float) $lastRow['car_pct'] : 0.0,
                'latest_liquidity' => $lastRow ? (float) $lastRow['liquidity_ratio_pct'] : 0.0,
                'latest_npl' => $lastRow ? (float) $lastRow['npl_ratio_pct'] : 0.0,
                'latest_cti' => $lastRow ? (float) $lastRow['cost_to_income_pct'] : 0.0,
                'breach_months' => $breaches,
                'latest_breach' => $lastRow ? (bool) ($lastRow['any_breach'] ?? false) : false,
            ];
        }

        $chartPayload = [
            'labels' => array_map(fn (array $r): string => (string) $r['period_month'], $series),
            'car' => array_map(fn (array $r): float => (float) $r['car_pct'], $series),
            'carThreshold' => array_map(fn (array $r): float => (float) $r['car_threshold_pct'], $series),
            'carBreaches' => array_map(fn (array $r): bool => (bool) $r['car_breach'], $series),
            'liquidity' => array_map(fn (array $r): float => (float) $r['liquidity_ratio_pct'], $series),
            'liquidityThreshold' => array_map(fn (array $r): float => (float) $r['liquidity_threshold_pct'], $series),
            'liquidityBreaches' => array_map(fn (array $r): bool => (bool) $r['liquidity_breach'], $series),
            'npl' => array_map(fn (array $r): float => (float) $r['npl_ratio_pct'], $series),
            'nplThreshold' => array_map(fn (array $r): float => (float) $r['npl_threshold_pct'], $series),
            'nplBreaches' => array_map(fn (array $r): bool => (bool) $r['npl_breach'], $series),
            'cti' => array_map(fn (array $r): float => (float) $r['cost_to_income_pct'], $series),
            'ctiThreshold' => array_map(fn (array $r): float => (float) $r['cti_threshold_pct'], $series),
            'ctiBreaches' => array_map(fn (array $r): bool => (bool) $r['cti_breach'], $series),
        ];

        return [
            'source' => $all['source'],
            'entities' => $entities,
            'selected_entity' => $selectedEntity,
            'series' => $series,
            'series_desc' => array_reverse($series),
            'latest' => $latest,
            'previous' => $previous,
            'breach_months_count' => $breachMonthsCount,
            'entity_summary' => $entitySummary,
            'chart_payload' => $chartPayload,
        ];
    }

    /**
     * Build Critical Findings dataset from live BigQuery `audit_findings_register`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getCriticalFindingsData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('audit_findings_register', [], 500, 'financial_impact_usd', 'DESC');
        $allRows = $result['rows'];

        $domains = $this->distinctSorted($allRows, 'domain');
        $countries = $this->distinctSorted($allRows, 'country');
        $statuses = $this->distinctSorted($allRows, 'status');

        $selectedSeverity = trim((string) ($filters['severity'] ?? 'all'));
        $selectedDomain = trim((string) ($filters['domain'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['status'] ?? 'all'));
        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $filtered = array_values(array_filter($allRows, function (array $row) use ($selectedSeverity, $selectedDomain, $selectedStatus, $selectedCountry, $search): bool {
            if ($selectedSeverity !== '' && $selectedSeverity !== 'all' && strcasecmp((string) ($row['severity'] ?? ''), $selectedSeverity) !== 0) {
                return false;
            }
            if ($selectedDomain !== '' && $selectedDomain !== 'all' && (string) ($row['domain'] ?? '') !== $selectedDomain) {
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
                    (string) ($row['finding_id'] ?? ''),
                    (string) ($row['title'] ?? ''),
                    (string) ($row['domain'] ?? ''),
                    (string) ($row['owner'] ?? ''),
                    (string) ($row['country'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $openCriticalCount = 0;
        $overdueCount = 0;
        $pendingVerificationCount = 0;
        $closedCount = 0;
        $totalImpactUsd = 0.0;
        $domainBuckets = [];
        $severityBuckets = ['Critical' => 0, 'High' => 0, 'Medium' => 0];
        $statusBuckets = ['Open' => 0, 'In Remediation' => 0, 'Pending Verification' => 0, 'Closed' => 0];

        foreach ($filtered as $row) {
            $severity = (string) ($row['severity'] ?? 'Medium');
            $status = (string) ($row['status'] ?? 'Open');
            $domain = (string) ($row['domain'] ?? 'General');
            $impact = (float) ($row['financial_impact_usd'] ?? 0);
            $isOverdue = filter_var($row['is_overdue'] ?? false, FILTER_VALIDATE_BOOL);

            if ($status !== 'Closed') {
                $totalImpactUsd += $impact;
                if ($severity === 'Critical') {
                    $openCriticalCount++;
                }
            } else {
                $closedCount++;
            }

            if ($isOverdue && $status !== 'Closed') {
                $overdueCount++;
            }
            if ($status === 'Pending Verification') {
                $pendingVerificationCount++;
            }

            $severityBuckets[$severity] = ($severityBuckets[$severity] ?? 0) + 1;
            $statusBuckets[$status] = ($statusBuckets[$status] ?? 0) + 1;

            if (! isset($domainBuckets[$domain])) {
                $domainBuckets[$domain] = ['count' => 0, 'critical' => 0, 'impact_usd' => 0.0];
            }
            $domainBuckets[$domain]['count']++;
            if ($severity === 'Critical') {
                $domainBuckets[$domain]['critical']++;
            }
            $domainBuckets[$domain]['impact_usd'] += $impact;
        }

        uasort($domainBuckets, fn (array $a, array $b): int => $b['impact_usd'] <=> $a['impact_usd']);

        return [
            'source' => $result['source'],
            'rows' => $filtered,
            'total_rows' => count($allRows),
            'filters' => [
                'severity' => $selectedSeverity ?: 'all',
                'domain' => $selectedDomain ?: 'all',
                'status' => $selectedStatus ?: 'all',
                'country' => $selectedCountry ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'severities' => ['Critical', 'High', 'Medium'],
                'domains' => $domains,
                'countries' => $countries,
                'statuses' => $statuses,
            ],
            'kpis' => [
                'open_critical_count' => $openCriticalCount,
                'overdue_count' => $overdueCount,
                'total_impact_usd' => round($totalImpactUsd, 2),
                'pending_verification_count' => $pendingVerificationCount,
                'closed_count' => $closedCount,
                'filtered_count' => count($filtered),
            ],
            'chart_payload' => [
                'domainLabels' => array_keys($domainBuckets),
                'domainCounts' => array_map(fn (array $d): int => $d['count'], array_values($domainBuckets)),
                'domainImpacts' => array_map(fn (array $d): float => round($d['impact_usd'], 2), array_values($domainBuckets)),
                'severityLabels' => array_keys($severityBuckets),
                'severityCounts' => array_values($severityBuckets),
                'statusLabels' => array_keys($statusBuckets),
                'statusCounts' => array_values($statusBuckets),
            ],
        ];
    }

    /**
     * Build Control Health scorecard from live BigQuery `audit_control_scripts` & domain telemetry.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getControlHealthData(array $filters = []): array
    {
        $scriptsResult = $this->bigQuery->fetchTable('audit_control_scripts', [], 200, 'last_exception_count', 'DESC');
        $uptimeResult = $this->bigQuery->fetchTable('channel_uptime_incidents', [], 500);
        $ratiosResult = $this->bigQuery->fetchTable('financial_regulatory_ratios', ['entity_region' => 'Global Consolidated'], 24, 'period_date', 'DESC');

        $allScripts = $scriptsResult['rows'];
        $domains = $this->distinctSorted($allScripts, 'domain');
        $cadences = $this->distinctSorted($allScripts, 'schedule_cadence');

        $selectedDomain = trim((string) ($filters['domain'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['status'] ?? 'all'));
        $selectedCadence = trim((string) ($filters['cadence'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $filtered = array_values(array_filter($allScripts, function (array $row) use ($selectedDomain, $selectedStatus, $selectedCadence, $search): bool {
            if ($selectedDomain !== '' && $selectedDomain !== 'all' && (string) ($row['domain'] ?? '') !== $selectedDomain) {
                return false;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && strcasecmp((string) ($row['last_status'] ?? ''), $selectedStatus) !== 0) {
                return false;
            }
            if ($selectedCadence !== '' && $selectedCadence !== 'all' && strcasecmp((string) ($row['schedule_cadence'] ?? ''), $selectedCadence) !== 0) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['script_id'] ?? ''),
                    (string) ($row['name'] ?? ''),
                    (string) ($row['domain'] ?? ''),
                    (string) ($row['owner'] ?? ''),
                    (string) ($row['threshold_description'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $totalControls = count($allScripts);
        $activeControls = 0;
        $passCount = 0;
        $warningCount = 0;
        $failCount = 0;
        $totalExceptions = 0;
        $domainHealth = [];
        $cadenceCounts = [];

        foreach ($allScripts as $row) {
            $isActive = filter_var($row['is_active'] ?? true, FILTER_VALIDATE_BOOL);
            if ($isActive) {
                $activeControls++;
            }

            $status = (string) ($row['last_status'] ?? 'Fail');
            $domain = (string) ($row['domain'] ?? 'General');
            $cadence = (string) ($row['schedule_cadence'] ?? 'Daily');
            $exceptions = (int) ($row['last_exception_count'] ?? 0);
            $totalExceptions += $exceptions;

            if (! isset($domainHealth[$domain])) {
                $domainHealth[$domain] = ['pass' => 0, 'warning' => 0, 'fail' => 0, 'exceptions' => 0, 'total' => 0];
            }
            $domainHealth[$domain]['total']++;
            $domainHealth[$domain]['exceptions'] += $exceptions;

            if (strcasecmp($status, 'Pass') === 0) {
                $passCount++;
                $domainHealth[$domain]['pass']++;
            } elseif (strcasecmp($status, 'Warning') === 0) {
                $warningCount++;
                $domainHealth[$domain]['warning']++;
            } else {
                $failCount++;
                $domainHealth[$domain]['fail']++;
            }

            $cadenceCounts[$cadence] = ($cadenceCounts[$cadence] ?? 0) + 1;
        }

        // Compute uptime & regulatory compliance rates for blended operational control score
        $uptimeRows = $uptimeResult['rows'];
        $avgUptime = count($uptimeRows) > 0
            ? round(array_sum(array_map(fn (array $r): float => (float) ($r['uptime_pct'] ?? 99.9), $uptimeRows)) / count($uptimeRows), 2)
            : 0.0;

        $ratioRows = $ratiosResult['rows'];
        $compliantRatioMonths = count(array_filter($ratioRows, fn (array $r): bool => ! filter_var($r['any_breach'] ?? false, FILTER_VALIDATE_BOOL)));
        $ratioCompliancePct = count($ratioRows) > 0
            ? round(($compliantRatioMonths / count($ratioRows)) * 100, 1)
            : 100.0;

        $scriptHealthPct = $totalControls > 0
            ? round((($passCount + ($warningCount * 0.5)) / $totalControls) * 100, 1)
            : 0.0;

        return [
            'source' => $scriptsResult['source'],
            'rows' => $filtered,
            'filters' => [
                'domain' => $selectedDomain ?: 'all',
                'status' => $selectedStatus ?: 'all',
                'cadence' => $selectedCadence ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'domains' => $domains,
                'cadences' => $cadences,
                'statuses' => ['Fail', 'Warning', 'Pass'],
            ],
            'kpis' => [
                'total_controls' => $totalControls,
                'active_controls' => $activeControls,
                'pass_count' => $passCount,
                'warning_count' => $warningCount,
                'fail_count' => $failCount,
                'script_health_pct' => $scriptHealthPct,
                'total_exceptions' => $totalExceptions,
                'avg_uptime_pct' => $avgUptime,
                'ratio_compliance_pct' => $ratioCompliancePct,
            ],
            'domain_health' => $domainHealth,
            'chart_payload' => [
                'domainLabels' => array_keys($domainHealth),
                'domainPass' => array_map(fn (array $d): int => $d['pass'], array_values($domainHealth)),
                'domainWarning' => array_map(fn (array $d): int => $d['warning'], array_values($domainHealth)),
                'domainFail' => array_map(fn (array $d): int => $d['fail'], array_values($domainHealth)),
                'domainExceptions' => array_map(fn (array $d): int => $d['exceptions'], array_values($domainHealth)),
                'cadenceLabels' => array_keys($cadenceCounts),
                'cadenceCounts' => array_values($cadenceCounts),
            ],
        ];
    }

    /**
     * Build multi-month Executive Trends from live BigQuery views (`revenue_summary_monthly`,
     * `channel_failure_rates`, and `financial_regulatory_ratios`).
     *
     * @return array<string, mixed>
     */
    public function getTrendsData(?string $country = null, ?string $entityRegion = null): array
    {
        $revenueResult = $this->bigQuery->fetchTable('revenue_summary_monthly', [], 5000, 'period_month', 'ASC');
        $failureResult = $this->bigQuery->fetchTable('channel_failure_rates', [], 5000, 'period_month', 'ASC');
        $ratiosData = $this->getFinancialRatiosData($entityRegion);

        $revRows = $revenueResult['rows'];
        $failRows = $failureResult['rows'];

        $countries = $this->distinctSorted($revRows, 'country');
        $selectedCountry = ($country !== null && $country !== '' && $country !== 'all' && in_array($country, $countries, true))
            ? $country
            : 'all';

        // Aggregate Revenue & Leakage by period_month
        $monthlyRevenue = [];
        foreach ($revRows as $row) {
            if ($selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                continue;
            }
            $month = (string) ($row['period_month'] ?? '');
            if ($month === '') {
                continue;
            }
            if (! isset($monthlyRevenue[$month])) {
                $monthlyRevenue[$month] = [
                    'period_month' => $month,
                    'txn_count' => 0,
                    'gross_volume_usd' => 0.0,
                    'expected_revenue_usd' => 0.0,
                    'actual_revenue_usd' => 0.0,
                    'concession_waived_usd' => 0.0,
                    'unauthorized_leakage_usd' => 0.0,
                ];
            }
            $monthlyRevenue[$month]['txn_count'] += (int) ($row['txn_count'] ?? 0);
            $monthlyRevenue[$month]['gross_volume_usd'] += (float) ($row['gross_volume_usd'] ?? 0);
            $monthlyRevenue[$month]['expected_revenue_usd'] += (float) ($row['expected_revenue_usd'] ?? 0);
            $monthlyRevenue[$month]['actual_revenue_usd'] += (float) ($row['actual_revenue_usd'] ?? 0);
            $monthlyRevenue[$month]['concession_waived_usd'] += (float) ($row['concession_waived_usd'] ?? 0);
            $monthlyRevenue[$month]['unauthorized_leakage_usd'] += (float) ($row['unauthorized_leakage_usd'] ?? 0);
        }
        ksort($monthlyRevenue);

        // Aggregate Failure & Pending rates by period_month
        $monthlyFailures = [];
        foreach ($failRows as $row) {
            if ($selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                continue;
            }
            $month = (string) ($row['period_month'] ?? '');
            if ($month === '') {
                continue;
            }
            if (! isset($monthlyFailures[$month])) {
                $monthlyFailures[$month] = [
                    'total_txns' => 0,
                    'success_count' => 0,
                    'failed_count' => 0,
                    'pending_count' => 0,
                    'failed_volume_usd' => 0.0,
                ];
            }
            $monthlyFailures[$month]['total_txns'] += (int) ($row['total_txns'] ?? 0);
            $monthlyFailures[$month]['success_count'] += (int) ($row['success_count'] ?? 0);
            $monthlyFailures[$month]['failed_count'] += (int) ($row['failed_count'] ?? 0);
            $monthlyFailures[$month]['pending_count'] += (int) ($row['pending_count'] ?? 0);
            $monthlyFailures[$month]['failed_volume_usd'] += (float) ($row['failed_volume_usd'] ?? 0);
        }
        ksort($monthlyFailures);

        $allMonths = array_values(array_unique(array_merge(array_keys($monthlyRevenue), array_keys($monthlyFailures))));
        sort($allMonths);

        $combinedSeries = [];
        $totalVolumeUsd = 0.0;
        $totalExpectedUsd = 0.0;
        $totalActualUsd = 0.0;
        $totalLeakageUsd = 0.0;
        $totalTxns = 0;
        $totalFailed = 0;

        foreach ($allMonths as $month) {
            $rev = $monthlyRevenue[$month] ?? [
                'txn_count' => 0,
                'gross_volume_usd' => 0.0,
                'expected_revenue_usd' => 0.0,
                'actual_revenue_usd' => 0.0,
                'concession_waived_usd' => 0.0,
                'unauthorized_leakage_usd' => 0.0,
            ];
            $fail = $monthlyFailures[$month] ?? [
                'total_txns' => 0,
                'success_count' => 0,
                'failed_count' => 0,
                'pending_count' => 0,
                'failed_volume_usd' => 0.0,
            ];

            $capturePct = $rev['expected_revenue_usd'] > 0
                ? round(($rev['actual_revenue_usd'] / $rev['expected_revenue_usd']) * 100, 2)
                : 100.0;
            $failRatePct = $fail['total_txns'] > 0
                ? round(($fail['failed_count'] / $fail['total_txns']) * 100, 2)
                : 0.0;
            $pendingRatePct = $fail['total_txns'] > 0
                ? round(($fail['pending_count'] / $fail['total_txns']) * 100, 2)
                : 0.0;

            $totalVolumeUsd += $rev['gross_volume_usd'];
            $totalExpectedUsd += $rev['expected_revenue_usd'];
            $totalActualUsd += $rev['actual_revenue_usd'];
            $totalLeakageUsd += $rev['unauthorized_leakage_usd'];
            $totalTxns += $fail['total_txns'];
            $totalFailed += $fail['failed_count'];

            $combinedSeries[] = [
                'period_month' => $month,
                'txn_count' => $fail['total_txns'] > 0 ? $fail['total_txns'] : $rev['txn_count'],
                'gross_volume_usd' => round($rev['gross_volume_usd'], 2),
                'expected_revenue_usd' => round($rev['expected_revenue_usd'], 2),
                'actual_revenue_usd' => round($rev['actual_revenue_usd'], 2),
                'concession_waived_usd' => round($rev['concession_waived_usd'], 2),
                'unauthorized_leakage_usd' => round($rev['unauthorized_leakage_usd'], 2),
                'capture_rate_pct' => $capturePct,
                'failed_count' => $fail['failed_count'],
                'failure_rate_pct' => $failRatePct,
                'pending_rate_pct' => $pendingRatePct,
                'failed_volume_usd' => round($fail['failed_volume_usd'], 2),
            ];
        }

        $latestMonthRow = $combinedSeries !== [] ? $combinedSeries[count($combinedSeries) - 1] : null;
        $overallCapturePct = $totalExpectedUsd > 0 ? round(($totalActualUsd / $totalExpectedUsd) * 100, 2) : 0.0;
        $overallFailurePct = $totalTxns > 0 ? round(($totalFailed / $totalTxns) * 100, 2) : 0.0;

        return [
            'source' => $revenueResult['source'],
            'countries' => $countries,
            'selected_country' => $selectedCountry,
            'series' => $combinedSeries,
            'series_desc' => array_reverse($combinedSeries),
            'ratios' => $ratiosData,
            'kpis' => [
                'months_tracked' => count($combinedSeries),
                'latest_month' => $latestMonthRow['period_month'] ?? 'N/A',
                'total_volume_usd' => round($totalVolumeUsd, 2),
                'overall_capture_rate_pct' => $overallCapturePct,
                'total_leakage_usd' => round($totalLeakageUsd, 2),
                'overall_failure_rate_pct' => $overallFailurePct,
                'breach_months_count' => $ratiosData['breach_months_count'],
            ],
            'chart_payload' => [
                'labels' => array_map(fn (array $r): string => $r['period_month'], $combinedSeries),
                'grossVolume' => array_map(fn (array $r): float => $r['gross_volume_usd'], $combinedSeries),
                'expectedRevenue' => array_map(fn (array $r): float => $r['expected_revenue_usd'], $combinedSeries),
                'actualRevenue' => array_map(fn (array $r): float => $r['actual_revenue_usd'], $combinedSeries),
                'leakage' => array_map(fn (array $r): float => $r['unauthorized_leakage_usd'], $combinedSeries),
                'captureRate' => array_map(fn (array $r): float => $r['capture_rate_pct'], $combinedSeries),
                'failureRate' => array_map(fn (array $r): float => $r['failure_rate_pct'], $combinedSeries),
                'pendingRate' => array_map(fn (array $r): float => $r['pending_rate_pct'], $combinedSeries),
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

    /**
     * Build categorized Control Priorities (Critical Findings, Completed Checks, Overdue Actions).
     *
     * @param  array<int, array<string, mixed>>  $agingBreakdown
     * @param  array<int, array<string, mixed>>  $feeRows
     * @param  array<int, array<string, mixed>>  $fraudRows
     * @param  array<int, array<string, mixed>>  $kycRows
     * @param  array<int, array<string, mixed>>  $glRows
     * @param  array<int, array<string, mixed>>  $hrRows
     * @param  array<int, array<string, mixed>>  $planRows
     * @param  array<int, array<string, mixed>>  $uptimeRows
     * @return array<string, mixed>
     */
    private function buildControlPriorities(
        array $agingBreakdown,
        array $feeRows,
        array $fraudRows,
        array $kycRows,
        array $glRows,
        array $hrRows,
        array $planRows,
        array $uptimeRows,
    ): array {
        $aged14 = collect($agingBreakdown)->firstWhere('key', '14+ Days') ?? ['count' => 0, 'amount_usd' => 0.0];

        $selfApprovedGl = array_values(array_filter($glRows, fn (array $r): bool => (bool) ($r['is_self_approved'] ?? false)));
        $selfApprovedGlUsd = array_sum(array_map(fn (array $r): float => (float) ($r['amount_usd'] ?? 0), $selfApprovedGl));

        $criticalKyc = array_values(array_filter($kycRows, fn (array $r): bool => strtolower((string) ($r['severity'] ?? '')) === 'critical'
            || (string) ($r['doc_status'] ?? '') === 'Missing_ID'));

        $ghostWorkers = array_values(array_filter($hrRows, fn (array $r): bool => (bool) ($r['ghost_worker_flag'] ?? false)));

        $today = CarbonImmutable::now()->format('Y-m-d');
        $overduePlans = array_values(array_filter($planRows, fn (array $r): bool => (string) ($r['cycle_status'] ?? '') !== 'Completed'
            && (string) ($r['remediation_deadline'] ?? '9999-12-31') < $today));

        $overdueTraining = array_values(array_filter($hrRows, fn (array $r): bool => (bool) ($r['training_overdue_flag'] ?? false)));
        $slaBreaches = array_values(array_filter($uptimeRows, fn (array $r): bool => (bool) ($r['sla_breached'] ?? false)
            && (string) ($r['status'] ?? '') !== 'Resolved'));

        $completedPlans = array_values(array_filter($planRows, fn (array $r): bool => (string) ($r['cycle_status'] ?? '') === 'Completed'));
        $compliantPayroll = array_values(array_filter($hrRows, fn (array $r): bool => (string) ($r['exception_category'] ?? '') === 'Compliant'));
        $resolvedFeeChecks = array_values(array_filter($feeRows, fn (array $r): bool => strtolower((string) ($r['status'] ?? '')) === 'resolved'));
        $triagedFraud = array_values(array_filter($fraudRows, fn (array $r): bool => in_array(strtolower((string) ($r['triage_status'] ?? '')), ['false positive', 'confirmed fraud', 'escalated to aml'], true)));

        $items = [
            // Critical Findings
            [
                'id' => 'CP-01',
                'category' => 'critical',
                'category_label' => 'Critical Finding',
                'domain' => 'Reconciliation',
                'title' => 'Settlements unmatched for 14+ days',
                'detail' => sprintf('%d partner breaks exceeding escalation SLA', (int) $aged14['count']),
                'count' => (int) $aged14['count'],
                'impact_usd' => (float) $aged14['amount_usd'],
                'severity' => 'Critical',
                'route' => 'reconciliation.aging',
                'cta' => 'Review aging',
            ],
            [
                'id' => 'CP-02',
                'category' => 'critical',
                'category_label' => 'Critical Finding',
                'domain' => 'Compliance & KYC',
                'title' => 'Self-approved core banking GL journals',
                'detail' => sprintf('%d maker-checker DOA violations flagged', count($selfApprovedGl)),
                'count' => count($selfApprovedGl),
                'impact_usd' => round($selfApprovedGlUsd, 2),
                'severity' => 'Critical',
                'route' => 'compliance.gl-doa',
                'cta' => 'Inspect GL DOA',
            ],
            [
                'id' => 'CP-03',
                'category' => 'critical',
                'category_label' => 'Critical Finding',
                'domain' => 'Compliance & KYC',
                'title' => 'Tier 1 KYC > $1,000 & Missing ID exceptions',
                'detail' => sprintf('%d high-priority customer accounts require restriction review', count($criticalKyc)),
                'count' => count($criticalKyc),
                'impact_usd' => round(array_sum(array_map(fn (array $r): float => (float) ($r['txn_amount_usd'] ?? 0), $criticalKyc)), 2),
                'severity' => 'High',
                'route' => 'compliance.kyc',
                'cta' => 'Review KYC queue',
            ],
            [
                'id' => 'CP-04',
                'category' => 'critical',
                'category_label' => 'Critical Finding',
                'domain' => 'Operational Performance',
                'title' => 'Payroll ghost worker & duplicate bank flags',
                'detail' => sprintf('%d employee payroll records flagged for HR forensics', count($ghostWorkers)),
                'count' => count($ghostWorkers),
                'impact_usd' => round(array_sum(array_map(fn (array $r): float => (float) ($r['base_salary_usd'] ?? 0), $ghostWorkers)), 2),
                'severity' => 'Critical',
                'route' => 'operations.people',
                'cta' => 'Inspect payroll',
            ],

            // Overdue Actions
            [
                'id' => 'CP-05',
                'category' => 'overdue',
                'category_label' => 'Overdue Action',
                'domain' => 'Audit & Remediation',
                'title' => 'Audit remediation plans past target deadline',
                'detail' => sprintf('%d business unit remediation items require executive follow-up', count($overduePlans)),
                'count' => count($overduePlans),
                'impact_usd' => null,
                'severity' => 'High',
                'route' => 'audit.planning',
                'cta' => 'Open audit plan',
            ],
            [
                'id' => 'CP-06',
                'category' => 'overdue',
                'category_label' => 'Overdue Action',
                'domain' => 'Operational Performance',
                'title' => 'Overdue mandatory compliance training',
                'detail' => sprintf('%d staff members past regulatory training completion date', count($overdueTraining)),
                'count' => count($overdueTraining),
                'impact_usd' => null,
                'severity' => 'Medium',
                'route' => 'operations.people',
                'cta' => 'View training status',
            ],
            [
                'id' => 'CP-07',
                'category' => 'overdue',
                'category_label' => 'Overdue Action',
                'domain' => 'Operational Performance',
                'title' => 'Open channel SLA post-mortems',
                'detail' => sprintf('%d uptime incidents still awaiting closure sign-off', count($slaBreaches)),
                'count' => count($slaBreaches),
                'impact_usd' => round(array_sum(array_map(fn (array $r): float => (float) ($r['revenue_impact_usd'] ?? 0), $slaBreaches)), 2),
                'severity' => 'High',
                'route' => 'operations.uptime',
                'cta' => 'Review incidents',
            ],

            // Completed Checks
            [
                'id' => 'CP-08',
                'category' => 'completed',
                'category_label' => 'Completed Check',
                'domain' => 'Audit & Remediation',
                'title' => 'Completed risk-based audit cycles',
                'detail' => sprintf('%d business unit assurance reviews signed off in current cycle', count($completedPlans)),
                'count' => count($completedPlans),
                'impact_usd' => null,
                'severity' => 'Passed',
                'route' => 'audit.planning',
                'cta' => 'View completed',
            ],
            [
                'id' => 'CP-09',
                'category' => 'completed',
                'category_label' => 'Completed Check',
                'domain' => 'Revenue Assurance',
                'title' => 'Fee schedule shortfalls recovered or closed',
                'detail' => sprintf('%d billing exception cases reconciled and closed', count($resolvedFeeChecks)),
                'count' => count($resolvedFeeChecks),
                'impact_usd' => round(array_sum(array_map(fn (array $r): float => (float) ($r['shortfall_usd'] ?? 0), $resolvedFeeChecks)), 2),
                'severity' => 'Passed',
                'route' => 'revenue.fee-leakage',
                'cta' => 'Inspect ledger',
            ],
            [
                'id' => 'CP-10',
                'category' => 'completed',
                'category_label' => 'Completed Check',
                'domain' => 'Fraud & AML',
                'title' => 'Automated fraud alert triage completed',
                'detail' => sprintf('%d alerts dispositioned across Late-Night, Velocity, and Structuring', count($triagedFraud)),
                'count' => count($triagedFraud),
                'impact_usd' => null,
                'severity' => 'Passed',
                'route' => 'fraud.alerts',
                'cta' => 'View fraud log',
            ],
            [
                'id' => 'CP-11',
                'category' => 'completed',
                'category_label' => 'Completed Check',
                'domain' => 'Operational Performance',
                'title' => 'Verified compliant payroll & training records',
                'detail' => sprintf('%d employee payroll records passed automated controls', count($compliantPayroll)),
                'count' => count($compliantPayroll),
                'impact_usd' => null,
                'severity' => 'Passed',
                'route' => 'operations.people',
                'cta' => 'View HR review',
            ],
        ];

        $criticalItems = array_values(array_filter($items, fn (array $i): bool => $i['category'] === 'critical'));
        $overdueItems = array_values(array_filter($items, fn (array $i): bool => $i['category'] === 'overdue'));
        $completedItems = array_values(array_filter($items, fn (array $i): bool => $i['category'] === 'completed'));

        return [
            'summary' => [
                'critical_findings' => array_sum(array_column($criticalItems, 'count')),
                'completed_checks' => array_sum(array_column($completedItems, 'count')),
                'overdue_actions' => array_sum(array_column($overdueItems, 'count')),
            ],
            'items' => $items,
            'critical' => $criticalItems,
            'overdue' => $overdueItems,
            'completed' => $completedItems,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $keys
     */
    private function numericValue(array $row, array $keys, float $default = 0.0): float
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && is_numeric($row[$key])) {
                return (float) $row[$key];
            }
        }

        return $default;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $keys
     */
    private function stringValue(array $row, array $keys, string $default = ''): string
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && (string) $row[$key] !== '') {
                return (string) $row[$key];
            }
        }

        return $default;
    }

    private function normalizeAgingBucket(string $rawBucket, int $days): string
    {
        $normalized = strtolower(trim($rawBucket));

        if (str_contains($normalized, '14') || $days >= 14) {
            return '14+ Days';
        }
        if (str_contains($normalized, '7') || $days >= 7) {
            return '7-13 Days';
        }
        if (str_contains($normalized, '3') || $days >= 3) {
            return '3-6 Days';
        }

        return '0-2 Days';
    }
}
