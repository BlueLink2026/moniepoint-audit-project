<?php

namespace App\Services;

use App\Support\PiiMasker;
use Carbon\CarbonImmutable;
use RuntimeException;

class AuditGovernanceService
{
    public const FINDING_STATUSES = [
        'Open',
        'In Remediation',
        'Pending Verification',
        'Closed',
    ];

    public const ACCESS_DECISIONS = [
        'Certified',
        'Pending',
        'Role Downgraded',
        'Revoked',
    ];

    public function __construct(
        private readonly BigQueryService $bigQuery,
        private readonly PiiMasker $piiMasker,
    ) {}

    /**
     * Mode-filtered audit findings register ('open', 'overdue', 'evidence') powered 100% by BigQuery `audit_findings_register`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getFindingsViewData(string $mode, array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('audit_findings_register', [], 500, 'financial_impact_usd', 'DESC');
        $allRows = $result['rows'];
        $today = CarbonImmutable::now('UTC')->startOfDay();

        $scoped = array_values(array_filter($allRows, function (array $row) use ($mode): bool {
            $status = (string) ($row['status'] ?? 'Open');
            $overdue = filter_var($row['is_overdue'] ?? false, FILTER_VALIDATE_BOOL);
            $hasEvidence = trim((string) ($row['evidence_ref'] ?? '')) !== '';

            return match ($mode) {
                'open' => $status !== 'Closed',
                'overdue' => $overdue && $status !== 'Closed',
                'evidence' => $status === 'Closed' || $status === 'Pending Verification' || $hasEvidence,
                default => true,
            };
        }));

        $domains = $this->distinctSorted($scoped, 'domain');
        $owners = $this->distinctSorted($scoped, 'owner');
        $countries = $this->distinctSorted($scoped, 'country');

        $selectedDomain = trim((string) ($filters['domain'] ?? 'all'));
        $selectedSeverity = trim((string) ($filters['severity'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['status'] ?? 'all'));
        $selectedOwner = trim((string) ($filters['owner'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = [];
        foreach ($scoped as $row) {
            if ($selectedDomain !== '' && $selectedDomain !== 'all' && (string) ($row['domain'] ?? '') !== $selectedDomain) {
                continue;
            }
            if ($selectedSeverity !== '' && $selectedSeverity !== 'all' && strcasecmp((string) ($row['severity'] ?? ''), $selectedSeverity) !== 0) {
                continue;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && (string) ($row['status'] ?? '') !== $selectedStatus) {
                continue;
            }
            if ($selectedOwner !== '' && $selectedOwner !== 'all' && (string) ($row['owner'] ?? '') !== $selectedOwner) {
                continue;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['finding_id'] ?? ''),
                    (string) ($row['title'] ?? ''),
                    (string) ($row['domain'] ?? ''),
                    (string) ($row['owner'] ?? ''),
                    (string) ($row['evidence_ref'] ?? ''),
                    (string) ($row['country'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    continue;
                }
            }

            $dueStr = (string) ($row['due_date'] ?? '');
            $daysOverdue = 0;
            if ($dueStr !== '' && (string) ($row['status'] ?? '') !== 'Closed') {
                try {
                    $dueDate = CarbonImmutable::parse($dueStr, 'UTC')->startOfDay();
                    if ($dueDate->lessThan($today)) {
                        $daysOverdue = (int) $dueDate->diffInDays($today);
                    }
                } catch (\Throwable) {
                    $daysOverdue = 0;
                }
            }
            $row['days_overdue'] = $daysOverdue;
            $rows[] = $row;
        }

        if ($mode === 'overdue') {
            usort($rows, fn (array $a, array $b): int => $b['days_overdue'] <=> $a['days_overdue']);
        }

        $totalImpactUsd = 0.0;
        $criticalCount = 0;
        $pendingVerification = 0;
        $closedCount = 0;
        $maxDaysOverdue = 0;
        $byDomain = [];
        $byOwner = [];
        $byStatus = [];

        foreach ($rows as $row) {
            $impact = (float) ($row['financial_impact_usd'] ?? 0);
            $sev = (string) ($row['severity'] ?? 'Medium');
            $status = (string) ($row['status'] ?? 'Open');
            $domain = (string) ($row['domain'] ?? 'General');
            $owner = (string) ($row['owner'] ?? 'Unassigned');

            $totalImpactUsd += $impact;
            if ($sev === 'Critical') {
                $criticalCount++;
            }
            if ($status === 'Pending Verification') {
                $pendingVerification++;
            }
            if ($status === 'Closed') {
                $closedCount++;
            }
            if ($row['days_overdue'] > $maxDaysOverdue) {
                $maxDaysOverdue = $row['days_overdue'];
            }

            $byDomain[$domain] = ($byDomain[$domain] ?? 0) + 1;
            $byOwner[$owner] = ($byOwner[$owner] ?? 0) + 1;
            $byStatus[$status] = ($byStatus[$status] ?? 0) + 1;
        }

        arsort($byDomain);
        arsort($byOwner);

        return [
            'source' => $result['source'],
            'mode' => $mode,
            'rows' => $rows,
            'filters' => [
                'domain' => $selectedDomain ?: 'all',
                'severity' => $selectedSeverity ?: 'all',
                'status' => $selectedStatus ?: 'all',
                'owner' => $selectedOwner ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'domains' => $domains,
                'owners' => $owners,
                'countries' => $countries,
                'severities' => ['Critical', 'High', 'Medium'],
                'statuses' => self::FINDING_STATUSES,
            ],
            'kpis' => [
                'total_count' => count($rows),
                'critical_count' => $criticalCount,
                'total_impact_usd' => round($totalImpactUsd, 2),
                'pending_verification' => $pendingVerification,
                'closed_count' => $closedCount,
                'max_days_overdue' => $maxDaysOverdue,
                'top_owner' => array_key_first($byOwner) ?? 'N/A',
            ],
            'charts' => [
                'domain_labels' => array_keys($byDomain),
                'domain_counts' => array_values($byDomain),
                'owner_labels' => array_keys($byOwner),
                'owner_counts' => array_values($byOwner),
                'status_labels' => array_keys($byStatus),
                'status_counts' => array_values($byStatus),
            ],
        ];
    }

    public function updateFindingStatus(string $findingId, string $status, ?string $verifierName = null): void
    {
        $updates = ['status' => $status];

        if ($status === 'Closed') {
            $updates['closed_date'] = CarbonImmutable::now('UTC')->format('Y-m-d');
            $updates['is_overdue'] = false;
            if ($verifierName !== null && $verifierName !== '') {
                $updates['verified_by'] = $verifierName;
            }
        }

        $this->bigQuery->updateTableRow('audit_findings_register', 'finding_id', $findingId, $updates);
    }

    /**
     * Automated CAATs Control Scripts powered 100% by live BigQuery `audit_control_scripts`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getControlScriptsData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('audit_control_scripts', [], 200, 'script_id', 'ASC');
        $allRows = $result['rows'];

        $domains = $this->distinctSorted($allRows, 'domain');
        $cadences = $this->distinctSorted($allRows, 'schedule_cadence');

        $selectedDomain = trim((string) ($filters['domain'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['status'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedDomain, $selectedStatus, $search): bool {
            if ($selectedDomain !== '' && $selectedDomain !== 'all' && (string) ($row['domain'] ?? '') !== $selectedDomain) {
                return false;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && strcasecmp((string) ($row['last_status'] ?? ''), $selectedStatus) !== 0) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['script_id'] ?? ''),
                    (string) ($row['name'] ?? ''),
                    (string) ($row['domain'] ?? ''),
                    (string) ($row['threshold_description'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $active = 0;
        $failing = 0;
        $warning = 0;
        $passing = 0;
        $exceptions = 0;

        foreach ($allRows as $row) {
            if (filter_var($row['is_active'] ?? true, FILTER_VALIDATE_BOOL)) {
                $active++;
            }
            $st = (string) ($row['last_status'] ?? 'Fail');
            if ($st === 'Pass') {
                $passing++;
            } elseif ($st === 'Warning') {
                $warning++;
            } else {
                $failing++;
            }
            $exceptions += (int) ($row['last_exception_count'] ?? 0);
        }

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'domain' => $selectedDomain ?: 'all',
                'status' => $selectedStatus ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'domains' => $domains,
                'cadences' => $cadences,
                'statuses' => ['Fail', 'Warning', 'Pass'],
            ],
            'kpis' => [
                'total_scripts' => count($allRows),
                'active_scripts' => $active,
                'failing_scripts' => $failing,
                'warning_scripts' => $warning,
                'passing_scripts' => $passing,
                'total_exceptions' => $exceptions,
            ],
        ];
    }

    /**
     * Execute a cataloged read-only CAATs control script directly on BigQuery,
     * mask PII columns, and update its run metadata in `audit_control_scripts`.
     *
     * @return array<string, mixed>
     */
    public function executeControlScript(string $scriptId): array
    {
        $catalog = $this->bigQuery->fetchTable('audit_control_scripts', [], 200, 'script_id', 'ASC');
        $script = collect($catalog['rows'])->firstWhere('script_id', $scriptId);

        if (! is_array($script) || empty($script['sql_query'])) {
            throw new RuntimeException("Control script [{$scriptId}] was not found.");
        }

        $sql = (string) $script['sql_query'];
        $started = microtime(true);
        $execution = $this->bigQuery->executeAuditSql($sql, [], 0);
        $elapsedMs = (int) round((microtime(true) - $started) * 1000);

        $rowCount = (int) $execution['row_count'];
        $newStatus = $rowCount === 0 ? 'Pass' : ((string) ($script['severity'] ?? 'High') === 'Medium' ? 'Warning' : 'Fail');

        // Persist updated telemetry back to BigQuery when live
        if ($this->bigQuery->isLiveBigQueryConfigured()) {
            $this->bigQuery->updateTableRow('audit_control_scripts', 'script_id', $scriptId, [
                'last_run_at' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s'),
                'last_status' => $newStatus,
                'last_exception_count' => $rowCount,
            ]);
        }

        // Mask sensitive PII fields in preview rows
        $maskedRows = array_map(fn (array $r): array => $this->maskRowPii($r), array_slice($execution['rows'], 0, 25));
        $columns = $maskedRows !== [] ? array_keys($maskedRows[0]) : [];

        return [
            'script_id' => $scriptId,
            'name' => (string) ($script['name'] ?? $scriptId),
            'domain' => (string) ($script['domain'] ?? ''),
            'sql' => $sql,
            'source' => $execution['source'],
            'row_count' => $rowCount,
            'status' => $newStatus,
            'elapsed_ms' => $elapsedMs,
            'columns' => $columns,
            'rows' => $maskedRows,
        ];
    }

    /**
     * Quarterly Privileged Access Reviews powered 100% by live BigQuery `access_reviews`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getAccessReviewsData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('access_reviews', [], 500, 'due_date', 'ASC');
        $allRows = $result['rows'];

        $systems = $this->distinctSorted($allRows, 'system_name');
        $departments = $this->distinctSorted($allRows, 'department');
        $quarters = $this->distinctSorted($allRows, 'campaign_quarter');

        $selectedSystem = trim((string) ($filters['system_name'] ?? 'all'));
        $selectedDecision = trim((string) ($filters['decision'] ?? 'all'));
        $selectedQuarter = trim((string) ($filters['campaign_quarter'] ?? 'all'));
        $privilegedOnly = ($filters['privileged'] ?? 'all') === '1';
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedSystem, $selectedDecision, $selectedQuarter, $privilegedOnly, $search): bool {
            if ($selectedSystem !== '' && $selectedSystem !== 'all' && (string) ($row['system_name'] ?? '') !== $selectedSystem) {
                return false;
            }
            if ($selectedDecision !== '' && $selectedDecision !== 'all' && (string) ($row['decision'] ?? '') !== $selectedDecision) {
                return false;
            }
            if ($selectedQuarter !== '' && $selectedQuarter !== 'all' && (string) ($row['campaign_quarter'] ?? '') !== $selectedQuarter) {
                return false;
            }
            if ($privilegedOnly && ! filter_var($row['privileged_access'] ?? false, FILTER_VALIDATE_BOOL)) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['review_id'] ?? ''),
                    (string) ($row['user_name'] ?? ''),
                    (string) ($row['department'] ?? ''),
                    (string) ($row['system_name'] ?? ''),
                    (string) ($row['system_role'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $privilegedCount = 0;
        $pendingCount = 0;
        $revokedOrDowngraded = 0;
        $certifiedCount = 0;
        $byDecision = array_fill_keys(self::ACCESS_DECISIONS, 0);
        $bySystem = [];

        foreach ($rows as $row) {
            $priv = filter_var($row['privileged_access'] ?? false, FILTER_VALIDATE_BOOL);
            $decision = (string) ($row['decision'] ?? 'Pending');
            $sys = (string) ($row['system_name'] ?? 'Core Banking');

            if ($priv) {
                $privilegedCount++;
            }
            if ($decision === 'Pending') {
                $pendingCount++;
            } elseif ($decision === 'Certified') {
                $certifiedCount++;
            } else {
                $revokedOrDowngraded++;
            }

            $byDecision[$decision] = ($byDecision[$decision] ?? 0) + 1;
            $bySystem[$sys] = ($bySystem[$sys] ?? 0) + 1;
        }

        arsort($bySystem);

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'system_name' => $selectedSystem ?: 'all',
                'decision' => $selectedDecision ?: 'all',
                'campaign_quarter' => $selectedQuarter ?: 'all',
                'privileged' => $privilegedOnly ? '1' : 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'systems' => $systems,
                'departments' => $departments,
                'quarters' => $quarters,
                'decisions' => self::ACCESS_DECISIONS,
            ],
            'kpis' => [
                'total_reviews' => count($rows),
                'privileged_count' => $privilegedCount,
                'pending_count' => $pendingCount,
                'certified_count' => $certifiedCount,
                'revoked_downgraded_count' => $revokedOrDowngraded,
            ],
            'charts' => [
                'decision_labels' => array_keys($byDecision),
                'decision_counts' => array_values($byDecision),
                'system_labels' => array_keys($bySystem),
                'system_counts' => array_values($bySystem),
            ],
        ];
    }

    public function updateAccessDecision(string $reviewId, string $decision, ?string $reviewerName = null): void
    {
        $updates = [
            'decision' => $decision,
            'reviewed_at' => $decision === 'Pending' ? null : CarbonImmutable::now('UTC')->format('Y-m-d'),
        ];

        if ($reviewerName !== null && $reviewerName !== '') {
            $updates['reviewer_name'] = $reviewerName;
        }

        $this->bigQuery->updateTableRow('access_reviews', 'review_id', $reviewId, $updates);
    }

    /**
     * Data Governance Catalog powered 100% by live BigQuery `data_governance_catalog`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getDataGovernanceData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('data_governance_catalog', [], 500, 'asset_id', 'ASC');
        $allRows = $result['rows'];

        $domains = $this->distinctSorted($allRows, 'domain');
        $classifications = $this->distinctSorted($allRows, 'pii_classification');

        $selectedDomain = trim((string) ($filters['domain'] ?? 'all'));
        $selectedClass = trim((string) ($filters['pii_classification'] ?? 'all'));
        $selectedStatus = trim((string) ($filters['compliance_status'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedDomain, $selectedClass, $selectedStatus, $search): bool {
            if ($selectedDomain !== '' && $selectedDomain !== 'all' && (string) ($row['domain'] ?? '') !== $selectedDomain) {
                return false;
            }
            if ($selectedClass !== '' && $selectedClass !== 'all' && (string) ($row['pii_classification'] ?? '') !== $selectedClass) {
                return false;
            }
            if ($selectedStatus !== '' && $selectedStatus !== 'all' && (string) ($row['compliance_status'] ?? '') !== $selectedStatus) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['asset_id'] ?? ''),
                    (string) ($row['table_name'] ?? ''),
                    (string) ($row['domain'] ?? ''),
                    (string) ($row['data_owner'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $piiAssets = 0;
        $maskedAssets = 0;
        $reviewDueCount = 0;
        $byClass = [];
        $byDomain = [];

        foreach ($rows as $row) {
            $cls = (string) ($row['pii_classification'] ?? 'Operational');
            $dom = (string) ($row['domain'] ?? 'General');
            $masked = filter_var($row['masking_enforced'] ?? false, FILTER_VALIDATE_BOOL);
            $status = (string) ($row['compliance_status'] ?? 'Compliant');

            if (str_contains($cls, 'PII') || str_contains($cls, 'Restricted')) {
                $piiAssets++;
            }
            if ($masked) {
                $maskedAssets++;
            }
            if ($status !== 'Compliant') {
                $reviewDueCount++;
            }

            $byClass[$cls] = ($byClass[$cls] ?? 0) + 1;
            $byDomain[$dom] = ($byDomain[$dom] ?? 0) + 1;
        }

        arsort($byClass);
        arsort($byDomain);

        $total = count($rows);

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'filters' => [
                'domain' => $selectedDomain ?: 'all',
                'pii_classification' => $selectedClass ?: 'all',
                'compliance_status' => $selectedStatus ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'domains' => $domains,
                'classifications' => $classifications,
                'statuses' => ['Compliant', 'Review Due'],
            ],
            'kpis' => [
                'total_assets' => $total,
                'pii_restricted_assets' => $piiAssets,
                'masked_assets' => $maskedAssets,
                'masking_coverage_pct' => $total > 0 ? round(($maskedAssets / $total) * 100, 1) : 0.0,
                'review_due_count' => $reviewDueCount,
            ],
            'charts' => [
                'class_labels' => array_keys($byClass),
                'class_counts' => array_values($byClass),
                'domain_labels' => array_keys($byDomain),
                'domain_counts' => array_values($byDomain),
            ],
        ];
    }

    public function attestGovernanceAsset(string $assetId): void
    {
        $this->bigQuery->updateTableRow('data_governance_catalog', 'asset_id', $assetId, [
            'compliance_status' => 'Compliant',
            'last_attested_at' => CarbonImmutable::now('UTC')->format('Y-m-d'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function maskRowPii(array $row): array
    {
        $masked = [];
        foreach ($row as $key => $val) {
            $lower = strtolower((string) $key);
            if ($val === null || $val === '') {
                $masked[$key] = $val;

                continue;
            }
            if (str_contains($lower, 'email')) {
                $masked[$key] = $this->piiMasker->maskEmail((string) $val);
            } elseif (in_array($lower, ['customer_id', 'employee_id'], true)) {
                $masked[$key] = $this->piiMasker->maskIdentifier((string) $val);
            } elseif (in_array($lower, ['employee_name', 'preparer_name', 'approver_name', 'user_name'], true)) {
                $masked[$key] = $this->piiMasker->maskName((string) $val);
            } else {
                $masked[$key] = $val;
            }
        }

        return $masked;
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
