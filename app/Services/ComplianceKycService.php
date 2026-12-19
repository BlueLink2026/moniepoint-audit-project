<?php

namespace App\Services;

use App\Models\AuditCaseDisposition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ComplianceKycService
{
    public const KYC_STATUSES = ['Open', 'Customer Contacted', 'Account Restricted', 'Remediated'];

    public const GL_STATUSES = ['Open', 'Under Review', 'Escalated', 'Remediated'];

    public const CARD_EXCEPTION_STATUSES = ['Open', 'Card Blocked', 'Customer Verified', 'Escalated'];

    public function __construct(
        private readonly BigQueryService $bigQuery,
    ) {}

    /**
     * PRD 2: KYC & AML Exceptions (Tier 1 > $1,000 breaches, Missing_ID / Expired_Doc tracking).
     *
     * @return array<string, mixed>
     */
    public function getKycExceptionsData(): array
    {
        $result = $this->bigQuery->fetchTable('kyc_limit_breaches', [], 2000, 'breach_date', 'DESC', null, true);
        $overrides = AuditCaseDisposition::query()
            ->where('module', 'kyc_limit_breaches')
            ->pluck('status', 'record_id')
            ->all();

        $rows = array_map(function (array $row) use ($overrides): array {
            $id = (string) ($row['breach_id'] ?? '');
            if ($id !== '' && isset($overrides[$id])) {
                $row['status'] = $overrides[$id];
            }

            return $row;
        }, $result['rows']);

        $totalExposureUsd = 0.0;
        $tier1Breaches = 0;
        $missingIdCount = 0;
        $expiredDocCount = 0;
        $openCount = 0;
        $byDocStatus = [];
        $byCountry = [];
        $countries = [];

        foreach ($rows as $row) {
            $amount = (float) ($row['txn_amount_usd'] ?? 0);
            $tier = (string) ($row['kyc_tier'] ?? 'Tier 1');
            $doc = (string) ($row['doc_status'] ?? 'Missing_ID');
            $country = (string) ($row['country'] ?? 'Unknown');
            $status = (string) ($row['status'] ?? 'Open');

            $totalExposureUsd += $amount;
            $countries[$country] = true;

            if ($tier === 'Tier 1' && $amount > 1000) {
                $tier1Breaches++;
            }
            if ($doc === 'Missing_ID') {
                $missingIdCount++;
            }
            if ($doc === 'Expired_Doc') {
                $expiredDocCount++;
            }
            if (strtolower($status) !== 'remediated') {
                $openCount++;
            }

            $byDocStatus[$doc] = ($byDocStatus[$doc] ?? 0) + 1;
            $byCountry[$country] = ($byCountry[$country] ?? 0.0) + $amount;
        }

        arsort($byDocStatus);
        arsort($byCountry);

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'kpis' => [
                'total_breaches' => count($rows),
                'open_breaches' => $openCount,
                'tier1_over_1000' => $tier1Breaches,
                'missing_id_count' => $missingIdCount,
                'expired_doc_count' => $expiredDocCount,
                'total_exposure_usd' => round($totalExposureUsd, 2),
            ],
            'charts' => [
                'doc_labels' => array_keys($byDocStatus),
                'doc_counts' => array_values($byDocStatus),
                'country_labels' => array_keys($byCountry),
                'country_usd' => array_values(array_map(fn (float $v): float => round($v, 2), $byCountry)),
            ],
            'filters' => [
                'doc_statuses' => array_keys($byDocStatus),
                'countries' => array_keys($countries),
                'statuses' => self::KYC_STATUSES,
            ],
        ];
    }

    /**
     * PRD 11: GL & Delegation of Authority (DOA) Exceptions.
     *
     * @return array<string, mixed>
     */
    public function getGlDoaData(): array
    {
        $result = $this->bigQuery->fetchTable('gl_doa_exceptions', [], 2000, 'posting_date', 'DESC', null, true);
        $overrides = AuditCaseDisposition::query()
            ->where('module', 'gl_doa_exceptions')
            ->pluck('status', 'record_id')
            ->all();

        $rows = array_map(function (array $row) use ($overrides): array {
            $id = (string) ($row['exception_id'] ?? '');
            if ($id !== '' && isset($overrides[$id])) {
                $row['status'] = $overrides[$id];
            }

            return $row;
        }, $result['rows']);

        $totalFlaggedUsd = 0.0;
        $totalExcessUsd = 0.0;
        $selfApprovedCount = 0;
        $limitExceededCount = 0;
        $criticalCount = 0;
        $byType = [];
        $byLevel = [];
        $countries = [];

        foreach ($rows as $row) {
            $amount = (float) ($row['amount_usd'] ?? 0);
            $excess = (float) ($row['excess_amount_usd'] ?? 0);
            $isSelf = (bool) ($row['is_self_approved'] ?? false);
            $type = (string) ($row['exception_type'] ?? 'DOA Limit Exceeded');
            $level = (string) ($row['approver_level'] ?? 'L2 Manager');
            $severity = (string) ($row['severity'] ?? 'High');
            $country = (string) ($row['country'] ?? 'Unknown');

            $totalFlaggedUsd += $amount;
            $totalExcessUsd += $excess;
            $countries[$country] = true;

            if ($isSelf) {
                $selfApprovedCount++;
            }
            if ($excess > 0) {
                $limitExceededCount++;
            }
            if ($severity === 'Critical') {
                $criticalCount++;
            }

            $byType[$type] = ($byType[$type] ?? 0) + 1;
            $byLevel[$level] = ($byLevel[$level] ?? 0.0) + $excess;
        }

        arsort($byType);
        arsort($byLevel);

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'kpis' => [
                'total_exceptions' => count($rows),
                'total_flagged_usd' => round($totalFlaggedUsd, 2),
                'total_excess_usd' => round($totalExcessUsd, 2),
                'self_approved_count' => $selfApprovedCount,
                'limit_exceeded_count' => $limitExceededCount,
                'critical_count' => $criticalCount,
            ],
            'charts' => [
                'type_labels' => array_keys($byType),
                'type_counts' => array_values($byType),
                'level_labels' => array_keys($byLevel),
                'level_excess_usd' => array_values(array_map(fn (float $v): float => round($v, 2), $byLevel)),
            ],
            'filters' => [
                'types' => array_keys($byType),
                'countries' => array_keys($countries),
                'statuses' => self::GL_STATUSES,
            ],
        ];
    }

    /**
     * Consolidated Real-Time Compliance Dashboard combining KYC, GL/DOA, and Statutory Ratios.
     *
     * @return array<string, mixed>
     */
    public function getRealTimeComplianceData(): array
    {
        $kyc = $this->getKycExceptionsData();
        $gl = $this->getGlDoaData();
        $ratios = $this->bigQuery->fetchTable('financial_regulatory_ratios', [], 500, 'period_date', 'DESC');

        $latestByEntity = [];
        foreach ($ratios['rows'] as $row) {
            $entity = (string) ($row['entity_region'] ?? '');
            if ($entity !== '' && ! isset($latestByEntity[$entity])) {
                $latestByEntity[$entity] = $row;
            }
        }

        $activeRatioBreaches = count(array_filter($latestByEntity, fn (array $r): bool => (bool) ($r['any_breach'] ?? false)));

        $totalControls = 3;
        $healthyControls = ($kyc['kpis']['open_breaches'] === 0 ? 1 : 0)
            + ($gl['kpis']['self_approved_count'] === 0 ? 1 : 0)
            + ($activeRatioBreaches === 0 ? 1 : 0);

        return [
            'kyc' => $kyc,
            'gl' => $gl,
            'latest_ratios' => array_values($latestByEntity),
            'active_ratio_breaches' => $activeRatioBreaches,
            'compliance_score_pct' => round(max(62, 100 - ($kyc['kpis']['open_breaches'] * 0.12) - ($gl['kpis']['self_approved_count'] * 0.25) - ($activeRatioBreaches * 3.5)), 1),
            'healthy_controls' => $healthyControls,
            'total_controls' => $totalControls,
        ];
    }

    public function updateKycStatus(string $breachId, string $status, ?int $userId = null): void
    {
        AuditCaseDisposition::updateOrCreate(
            ['module' => 'kyc_limit_breaches', 'record_id' => $breachId],
            ['status' => $status, 'updated_by' => $userId],
        );

        if (Schema::hasTable('bq_kyc_limit_breaches')) {
            DB::table('bq_kyc_limit_breaches')
                ->where('breach_id', $breachId)
                ->update(['status' => $status]);
        }
    }

    public function updateGlStatus(string $exceptionId, string $status, ?int $userId = null): void
    {
        AuditCaseDisposition::updateOrCreate(
            ['module' => 'gl_doa_exceptions', 'record_id' => $exceptionId],
            ['status' => $status, 'updated_by' => $userId],
        );

        if (Schema::hasTable('bq_gl_doa_exceptions')) {
            DB::table('bq_gl_doa_exceptions')
                ->where('exception_id', $exceptionId)
                ->update(['status' => $status]);
        }
    }

    /**
     * Focused KYC compliance datasets for Expired Documents ('expired') and
     * Incomplete Verification ('incomplete') powered 100% by BigQuery `kyc_limit_breaches`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getFilteredKycViewData(string $mode, array $filters = []): array
    {
        $base = $this->getKycExceptionsData();
        $scopedRows = array_values(array_filter($base['rows'], function (array $row) use ($mode): bool {
            $doc = (string) ($row['doc_status'] ?? '');

            return $mode === 'expired'
                ? $doc === 'Expired_Doc'
                : $doc !== 'Expired_Doc';
        }));

        $countries = $this->distinctSorted($scopedRows, 'country');
        $tiers = $this->distinctSorted($scopedRows, 'kyc_tier');

        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $selectedTier = trim((string) ($filters['kyc_tier'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['status'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($scopedRows, function (array $row) use ($selectedCountry, $selectedTier, $selectedStatus, $search): bool {
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($selectedTier !== '' && $selectedTier !== 'all' && (string) ($row['kyc_tier'] ?? '') !== $selectedTier) {
                return false;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && (string) ($row['status'] ?? '') !== $selectedStatus) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['breach_id'] ?? ''),
                    (string) ($row['customer_id'] ?? ''),
                    (string) ($row['breach_type'] ?? ''),
                    (string) ($row['country'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $totalExposureUsd = 0.0;
        $openCount = 0;
        $tier1Over1000 = 0;
        $missingIdCount = 0;
        $byCountry = [];
        $byTier = [];

        foreach ($rows as $row) {
            $amount = (float) ($row['txn_amount_usd'] ?? 0);
            $country = (string) ($row['country'] ?? 'Unknown');
            $tier = (string) ($row['kyc_tier'] ?? 'Tier 1');
            $doc = (string) ($row['doc_status'] ?? '');
            $status = (string) ($row['status'] ?? 'Open');

            $totalExposureUsd += $amount;
            if (strtolower($status) !== 'remediated') {
                $openCount++;
            }
            if ($tier === 'Tier 1' && $amount > 1000) {
                $tier1Over1000++;
            }
            if ($doc === 'Missing_ID') {
                $missingIdCount++;
            }

            $byCountry[$country] = ($byCountry[$country] ?? 0.0) + $amount;
            $byTier[$tier] = ($byTier[$tier] ?? 0) + 1;
        }

        arsort($byCountry);
        ksort($byTier);

        return [
            'source' => $base['source'],
            'mode' => $mode,
            'rows' => $rows,
            'filters' => [
                'country' => $selectedCountry ?: 'all',
                'kyc_tier' => $selectedTier ?: 'all',
                'status' => $selectedStatus ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'countries' => $countries,
                'tiers' => $tiers,
                'statuses' => self::KYC_STATUSES,
            ],
            'kpis' => [
                'total_cases' => count($rows),
                'open_cases' => $openCount,
                'total_exposure_usd' => round($totalExposureUsd, 2),
                'tier1_over_1000' => $tier1Over1000,
                'missing_id_count' => $missingIdCount,
                'top_country' => array_key_first($byCountry) ?? 'N/A',
            ],
            'charts' => [
                'country_labels' => array_keys($byCountry),
                'country_usd' => array_values(array_map(fn (float $v): float => round($v, 2), $byCountry)),
                'tier_labels' => array_keys($byTier),
                'tier_counts' => array_values($byTier),
            ],
        ];
    }

    /**
     * Card Expiration lifecycle audit powered 100% by BigQuery `card_lifecycle_audit`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getCardExpirationData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('card_lifecycle_audit', [], 2000, 'days_to_expiry', 'ASC');
        $allRows = $result['rows'];

        $buckets = ['Expired', '0-30 Days', '31-60 Days', '61-90 Days', 'Active'];
        $schemes = $this->distinctSorted($allRows, 'card_scheme');
        $countries = $this->distinctSorted($allRows, 'country');
        $statuses = $this->distinctSorted($allRows, 'card_status');

        $selectedBucket = trim((string) ($filters['expiry_bucket'] ?? 'all'));
        $selectedScheme = trim((string) ($filters['card_scheme'] ?? 'all'));
        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['card_status'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedBucket, $selectedScheme, $selectedCountry, $selectedStatus, $search): bool {
            if ($selectedBucket !== '' && $selectedBucket !== 'all' && (string) ($row['expiry_bucket'] ?? '') !== $selectedBucket) {
                return false;
            }
            if ($selectedScheme !== '' && $selectedScheme !== 'all' && (string) ($row['card_scheme'] ?? '') !== $selectedScheme) {
                return false;
            }
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && (string) ($row['card_status'] ?? '') !== $selectedStatus) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['card_token'] ?? ''),
                    (string) ($row['masked_pan'] ?? ''),
                    (string) ($row['customer_id'] ?? ''),
                    (string) ($row['country'] ?? ''),
                    (string) ($row['card_scheme'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $bucketCounts = array_fill_keys($buckets, 0);
        $schemeCounts = [];
        $expiredCount = 0;
        $breachCards = 0;
        $postExpiryTxns = 0;
        $expiring30 = 0;

        foreach ($rows as $row) {
            $bucket = (string) ($row['expiry_bucket'] ?? 'Active');
            $scheme = (string) ($row['card_scheme'] ?? 'Visa');
            $after = (int) ($row['txns_after_expiry'] ?? 0);

            $bucketCounts[$bucket] = ($bucketCounts[$bucket] ?? 0) + 1;
            $schemeCounts[$scheme] = ($schemeCounts[$scheme] ?? 0) + 1;

            if ($bucket === 'Expired') {
                $expiredCount++;
            } elseif ($bucket === '0-30 Days') {
                $expiring30++;
            }

            if ($after > 0) {
                $breachCards++;
                $postExpiryTxns += $after;
            }
        }

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'expiry_bucket' => $selectedBucket ?: 'all',
                'card_scheme' => $selectedScheme ?: 'all',
                'country' => $selectedCountry ?: 'all',
                'card_status' => $selectedStatus ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'buckets' => $buckets,
                'schemes' => $schemes,
                'countries' => $countries,
                'statuses' => $statuses,
            ],
            'kpis' => [
                'total_cards' => count($rows),
                'expired_cards' => $expiredCount,
                'breach_cards' => $breachCards,
                'post_expiry_txns' => $postExpiryTxns,
                'expiring_30d' => $expiring30,
            ],
            'charts' => [
                'bucket_labels' => array_keys($bucketCounts),
                'bucket_counts' => array_values($bucketCounts),
                'scheme_labels' => array_keys($schemeCounts),
                'scheme_counts' => array_values($schemeCounts),
            ],
        ];
    }

    /**
     * Card Usage Exceptions powered 100% by BigQuery `card_usage_exceptions`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getCardUsageExceptionsData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('card_usage_exceptions', [], 2000, 'event_date', 'DESC');
        $allRows = $result['rows'];

        $types = $this->distinctSorted($allRows, 'exception_type');
        $countries = $this->distinctSorted($allRows, 'country');

        $selectedType = trim((string) ($filters['exception_type'] ?? 'all'));
        $selectedSeverity = trim((string) ($filters['severity'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['status'] ?? 'all'));
        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedType, $selectedSeverity, $selectedStatus, $selectedCountry, $search): bool {
            if ($selectedType !== '' && $selectedType !== 'all' && (string) ($row['exception_type'] ?? '') !== $selectedType) {
                return false;
            }
            if ($selectedSeverity !== '' && $selectedSeverity !== 'all' && strcasecmp((string) ($row['severity'] ?? ''), $selectedSeverity) !== 0) {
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
                    (string) ($row['exception_id'] ?? ''),
                    (string) ($row['card_token'] ?? ''),
                    (string) ($row['customer_id'] ?? ''),
                    (string) ($row['exception_type'] ?? ''),
                    (string) ($row['country'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $totalExposureUsd = 0.0;
        $criticalHighCount = 0;
        $openCount = 0;
        $totalAttempts = 0;
        $byType = [];
        $bySeverity = ['Critical' => 0, 'High' => 0, 'Medium' => 0];

        foreach ($rows as $row) {
            $amount = (float) ($row['amount_usd'] ?? 0);
            $sev = (string) ($row['severity'] ?? 'Medium');
            $status = (string) ($row['status'] ?? 'Open');
            $type = (string) ($row['exception_type'] ?? 'Other');
            $attempts = (int) ($row['attempt_count'] ?? 1);

            $totalExposureUsd += $amount;
            $totalAttempts += $attempts;
            if (in_array($sev, ['Critical', 'High'], true)) {
                $criticalHighCount++;
            }
            if (in_array($status, ['Open', 'Escalated'], true)) {
                $openCount++;
            }

            $byType[$type] = ($byType[$type] ?? 0) + 1;
            $bySeverity[$sev] = ($bySeverity[$sev] ?? 0) + 1;
        }

        arsort($byType);

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'exception_type' => $selectedType ?: 'all',
                'severity' => $selectedSeverity ?: 'all',
                'status' => $selectedStatus ?: 'all',
                'country' => $selectedCountry ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'types' => $types,
                'severities' => ['Critical', 'High', 'Medium'],
                'statuses' => self::CARD_EXCEPTION_STATUSES,
                'countries' => $countries,
            ],
            'kpis' => [
                'total_exceptions' => count($rows),
                'critical_high_count' => $criticalHighCount,
                'total_exposure_usd' => round($totalExposureUsd, 2),
                'open_count' => $openCount,
                'total_attempts' => $totalAttempts,
                'top_exception_type' => array_key_first($byType) ?? 'N/A',
            ],
            'charts' => [
                'type_labels' => array_keys($byType),
                'type_counts' => array_values($byType),
                'severity_labels' => array_keys($bySeverity),
                'severity_counts' => array_values($bySeverity),
            ],
        ];
    }

    public function updateCardUsageStatus(string $exceptionId, string $status): void
    {
        $this->bigQuery->updateTableRow('card_usage_exceptions', 'exception_id', $exceptionId, [
            'status' => $status,
        ]);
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
