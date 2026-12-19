<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class PrdDataGenerator
{
    /**
     * Country market hierarchy (US #1, Nigeria #2, UK #3, India #4, Ghana #5, Germany, Canada, France).
     *
     * @var array<int, array{name: string, code: string, currency: string, weight: float, partner: string, states: array<int, string>}>
     */
    private const MARKETS = [
        [
            'name' => 'United States',
            'code' => 'US',
            'currency' => 'USD',
            'weight' => 1.00,
            'partner' => 'ACH',
            'states' => ['California', 'Texas', 'New York', 'Florida', 'Illinois'],
        ],
        [
            'name' => 'Nigeria',
            'code' => 'NG',
            'currency' => 'NGN',
            'weight' => 0.86,
            'partner' => 'NIBSS',
            'states' => ['Lagos', 'Abuja FCT', 'Rivers', 'Kano', 'Oyo'],
        ],
        [
            'name' => 'United Kingdom',
            'code' => 'GB',
            'currency' => 'GBP',
            'weight' => 0.68,
            'partner' => 'Faster Payments',
            'states' => ['Greater London', 'Greater Manchester', 'West Midlands', 'Scotland'],
        ],
        [
            'name' => 'India',
            'code' => 'IN',
            'currency' => 'INR',
            'weight' => 0.56,
            'partner' => 'UPI',
            'states' => ['Maharashtra', 'Karnataka', 'Delhi NCR', 'Tamil Nadu'],
        ],
        [
            'name' => 'Ghana',
            'code' => 'GH',
            'currency' => 'GHS',
            'weight' => 0.42,
            'partner' => 'GhIPSS',
            'states' => ['Greater Accra', 'Ashanti', 'Western', 'Northern'],
        ],
        [
            'name' => 'Germany',
            'code' => 'DE',
            'currency' => 'EUR',
            'weight' => 0.36,
            'partner' => 'SEPA',
            'states' => ['Bavaria', 'Berlin', 'North Rhine-Westphalia', 'Hesse'],
        ],
        [
            'name' => 'Canada',
            'code' => 'CA',
            'currency' => 'CAD',
            'weight' => 0.31,
            'partner' => 'Stripe',
            'states' => ['Ontario', 'Quebec', 'British Columbia', 'Alberta'],
        ],
        [
            'name' => 'France',
            'code' => 'FR',
            'currency' => 'EUR',
            'weight' => 0.27,
            'partner' => 'SEPA',
            'states' => ['Ile-de-France', 'Auvergne-Rhone-Alpes', 'Provence-Alpes-Cote d Azur', 'Nouvelle-Aquitaine'],
        ],
    ];

    private const CHANNELS = [
        'POS Terminal',
        'Bank Transfer',
        'Card Acquiring',
        'Mobile App',
        'Open Banking API',
        'Cross-Border Wire',
    ];

    private CarbonImmutable $anchorDate;

    public function __construct(?CarbonImmutable $anchorDate = null)
    {
        $this->anchorDate = $anchorDate ?? CarbonImmutable::now()->startOfDay();
    }

    /**
     * Generate rows for a single named table.
     *
     * @return array<int, array<string, mixed>>
     */
    public function generateTable(string $tableName): array
    {
        mt_srand(crc32('moniepoint_audit_'.$tableName));

        return match ($tableName) {
            'channel_uptime_incidents' => $this->channelUptimeIncidents(),
            'gl_doa_exceptions' => $this->glDoaExceptions(),
            'financial_regulatory_ratios' => $this->financialRegulatoryRatios(),
            'risk_audit_plans' => $this->riskAuditPlans(),
            'hr_payroll_review' => $this->hrPayrollReview(),
            'transactions' => $this->transactions(),
            'fee_leakage_exceptions' => $this->feeLeakageExceptions(),
            'reconciliation_aging' => $this->reconciliationAging(),
            'kyc_limit_breaches' => $this->kycLimitBreaches(),
            'fraud_alerts' => $this->fraudAlerts(),
            'geography_currency_summary' => $this->geographyCurrencySummary(),
            'cost_to_serve_analysis' => $this->costToServeAnalysis(),
            default => [],
        };
    }

    /**
     * 1. PRD 6: Channel Uptime & Incidents (24-month global coverage).
     *
     * @return array<int, array<string, mixed>>
     */
    private function channelUptimeIncidents(): array
    {
        $rootCauses = [
            'NIBSS NIP Switch Timeout',
            'Core Ledger Lock Contention',
            'Card Scheme Gateway TLS Handshake Failure',
            'ISO 8583 Acquirer Queue Saturation',
            'Cloud Load Balancer Failover Delay',
            'SEPA Instant Clearing Window Degradation',
            'Database Read Replica Lag Spike',
            'Third-Party KYC Webhook Latency',
        ];
        $statuses = ['Resolved', 'Resolved', 'Resolved', 'Monitoring', 'Post-Mortem Open'];
        $rows = [];
        $seq = 1;

        for ($m = 23; $m >= 0; $m--) {
            $monthStart = $this->anchorDate->subMonths($m)->startOfMonth();
            $monthKey = $monthStart->format('Y-m');

            foreach (self::CHANNELS as $channelIndex => $channel) {
                $market = self::MARKETS[($m + $channelIndex) % count(self::MARKETS)];
                $incidentDate = $monthStart->addDays(mt_rand(1, 26))->format('Y-m-d');
                $isSevere = mt_rand(1, 100) <= 24;
                $downtime = $isSevere ? mt_rand(48, 215) : mt_rand(4, 38);
                $uptimePct = round(max(97.800, 100 - ($downtime / 43200) * 100), 3);
                $slaTarget = 99.900;
                $slaBreached = $uptimePct < $slaTarget;
                $mttr = (int) round($downtime * (mt_rand(68, 95) / 100));

                $severity = match (true) {
                    $downtime >= 130 => 'Critical',
                    $downtime >= 60 => 'High',
                    $downtime >= 20 => 'Medium',
                    default => 'Low',
                };

                $affectedTxns = (int) round($downtime * mt_rand(140, 620) * $market['weight']);
                $revenueImpact = round($affectedTxns * (mt_rand(18, 65) / 100), 2);

                $rows[] = [
                    'incident_id' => sprintf('INC-%s-%04d', $monthStart->format('Y'), $seq++),
                    'incident_date' => $incidentDate,
                    'month_key' => $monthKey,
                    'country' => $market['name'],
                    'channel' => $channel,
                    'uptime_pct' => $uptimePct,
                    'downtime_minutes' => $downtime,
                    'mttr_minutes' => max(3, $mttr),
                    'sla_target_pct' => $slaTarget,
                    'sla_breached' => $slaBreached,
                    'severity' => $severity,
                    'affected_transactions' => $affectedTxns,
                    'revenue_impact_usd' => $revenueImpact,
                    'root_cause' => $rootCauses[mt_rand(0, count($rootCauses) - 1)],
                    'status' => $m <= 1 ? $statuses[mt_rand(0, count($statuses) - 1)] : 'Resolved',
                ];
            }
        }

        return $rows;
    }

    /**
     * 2. PRD 11: GL & Delegation of Authority (DOA) Exceptions.
     *
     * @return array<int, array<string, mixed>>
     */
    private function glDoaExceptions(): array
    {
        $accounts = [
            '101200 - Nostro Settlement Clearing',
            '204500 - Merchant Payable Suspense',
            '501100 - Fee Waiver & Rebate Adjustment',
            '109400 - FX Revaluation Reserve',
            '210800 - Chargeback Loss Provision',
            '305200 - Intercompany Treasury Transfer',
            '402900 - Manual Commission Accrual',
        ];
        $staff = [
            ['id' => 'EMP-2014', 'name' => 'Tunde Bakare', 'level' => 'L1 Analyst', 'limit' => 25000.00],
            ['id' => 'EMP-2048', 'name' => 'Sarah Jenkins', 'level' => 'L2 Manager', 'limit' => 75000.00],
            ['id' => 'EMP-2091', 'name' => 'Priya Nair', 'level' => 'L2 Manager', 'limit' => 75000.00],
            ['id' => 'EMP-2117', 'name' => 'Chinedu Eze', 'level' => 'L3 Senior Manager', 'limit' => 200000.00],
            ['id' => 'EMP-2150', 'name' => 'Marcus Weber', 'level' => 'L3 Senior Manager', 'limit' => 200000.00],
            ['id' => 'EMP-2193', 'name' => 'Kwame Mensah', 'level' => 'L4 VP Finance', 'limit' => 500000.00],
            ['id' => 'EMP-2210', 'name' => 'Claire Moreau', 'level' => 'L2 Manager', 'limit' => 75000.00],
        ];
        $statuses = ['Open', 'Under Review', 'Escalated', 'Remediated'];
        $rows = [];

        for ($i = 1; $i <= 140; $i++) {
            $market = self::MARKETS[mt_rand(0, count(self::MARKETS) - 1)];
            $postingDate = $this->anchorDate->subDays(mt_rand(1, 720));
            $preparer = $staff[mt_rand(0, count($staff) - 1)];
            $isSelfApproved = mt_rand(1, 100) <= 28;
            $approver = $isSelfApproved ? $preparer : $staff[mt_rand(0, count($staff) - 1)];

            $doaLimit = $approver['limit'];
            $isLimitExceeded = ! $isSelfApproved || mt_rand(1, 100) <= 55;
            $amountUsd = $isLimitExceeded
                ? round($doaLimit * (mt_rand(115, 290) / 100), 2)
                : round($doaLimit * (mt_rand(35, 95) / 100), 2);
            $excessUsd = max(0.00, round($amountUsd - $doaLimit, 2));

            $exceptionType = match (true) {
                $isSelfApproved => 'Self-Approval',
                $excessUsd > 0 => 'DOA Limit Exceeded',
                mt_rand(0, 1) === 1 => 'Backdated Posting',
                default => 'Weekend Manual Journal',
            };

            $severity = match (true) {
                $isSelfApproved && $amountUsd >= 100000 => 'Critical',
                $excessUsd >= 150000 => 'Critical',
                $isSelfApproved || $excessUsd >= 40000 => 'High',
                default => 'Medium',
            };

            $rows[] = [
                'exception_id' => sprintf('GLD-%s-%04d', $postingDate->format('Y'), $i),
                'posting_date' => $postingDate->format('Y-m-d'),
                'journal_ref' => sprintf('JRN-%06d', 740000 + $i * 17),
                'gl_account' => $accounts[mt_rand(0, count($accounts) - 1)],
                'country' => $market['name'],
                'currency' => $market['currency'],
                'amount_usd' => $amountUsd,
                'doa_limit_usd' => $doaLimit,
                'excess_amount_usd' => $excessUsd,
                'preparer_id' => $preparer['id'],
                'preparer_name' => $preparer['name'],
                'approver_id' => $approver['id'],
                'approver_name' => $approver['name'],
                'approver_level' => $approver['level'],
                'exception_type' => $exceptionType,
                'is_self_approved' => $isSelfApproved,
                'severity' => $severity,
                'status' => $postingDate->greaterThan($this->anchorDate->subDays(90))
                    ? $statuses[mt_rand(0, 2)]
                    : $statuses[mt_rand(1, 3)],
            ];
        }

        return $rows;
    }

    /**
     * 3. PRD 12: Financial & Regulatory Ratios (24 months x 6 regulatory entities).
     *
     * @return array<int, array<string, mixed>>
     */
    private function financialRegulatoryRatios(): array
    {
        $entities = [
            ['name' => 'Global Consolidated', 'slug' => 'GLOBAL', 'car_base' => 17.4, 'liq_base' => 38.5, 'npl_base' => 3.4, 'cti_base' => 54.8, 'assets' => 4850000000],
            ['name' => 'Nigeria (CBN)', 'slug' => 'NG', 'car_base' => 16.2, 'liq_base' => 33.4, 'npl_base' => 4.3, 'cti_base' => 57.6, 'assets' => 1620000000],
            ['name' => 'United Kingdom (PRA/FCA)', 'slug' => 'UK', 'car_base' => 18.8, 'liq_base' => 42.1, 'npl_base' => 2.4, 'cti_base' => 51.2, 'assets' => 1180000000],
            ['name' => 'United States (OCC)', 'slug' => 'US', 'car_base' => 19.2, 'liq_base' => 44.0, 'npl_base' => 2.1, 'cti_base' => 49.5, 'assets' => 1340000000],
            ['name' => 'India (RBI)', 'slug' => 'IN', 'car_base' => 16.9, 'liq_base' => 35.8, 'npl_base' => 3.9, 'cti_base' => 56.1, 'assets' => 420000000],
            ['name' => 'Ghana (BoG)', 'slug' => 'GH', 'car_base' => 15.8, 'liq_base' => 32.2, 'npl_base' => 4.7, 'cti_base' => 59.4, 'assets' => 290000000],
        ];

        $carThreshold = 15.00;
        $liqThreshold = 30.00;
        $nplThreshold = 5.00;
        $ctiThreshold = 60.00;
        $rows = [];

        foreach ($entities as $entityIdx => $entity) {
            for ($m = 23; $m >= 0; $m--) {
                $periodDate = $this->anchorDate->subMonths($m)->startOfMonth();
                $periodMonth = $periodDate->format('Y-m');
                $step = 23 - $m;

                // Subtle macro seasonality + realistic stress dips so threshold lines are meaningful
                $wave = sin(($step + $entityIdx) / 3.2);
                $stressDip = ($m === 4 || $m === 5) && in_array($entity['slug'], ['NG', 'GH', 'GLOBAL'], true);

                $car = round($entity['car_base'] + $wave * 0.85 - ($stressDip ? 1.85 : 0) + (mt_rand(-25, 25) / 100), 2);
                $liq = round($entity['liq_base'] + $wave * 1.90 - ($stressDip ? 4.20 : 0) + (mt_rand(-60, 60) / 100), 2);
                $npl = round(max(1.20, $entity['npl_base'] - $wave * 0.45 + ($stressDip ? 1.15 : 0) + (mt_rand(-20, 20) / 100)), 2);
                $cti = round($entity['cti_base'] - ($step * 0.08) + $wave * 1.60 + ($stressDip ? 4.40 : 0) + (mt_rand(-45, 45) / 100), 2);

                $carBreach = $car < $carThreshold;
                $liqBreach = $liq < $liqThreshold;
                $nplBreach = $npl > $nplThreshold;
                $ctiBreach = $cti > $ctiThreshold;

                $assets = round($entity['assets'] * (1 + $step * 0.014), 2);
                $regCapital = round($assets * ($car / 100) * 0.62, 2);

                $rows[] = [
                    'ratio_id' => sprintf('RAT-%s-%s', $periodMonth, $entity['slug']),
                    'period_month' => $periodMonth,
                    'period_date' => $periodDate->format('Y-m-d'),
                    'entity_region' => $entity['name'],
                    'car_pct' => $car,
                    'car_threshold_pct' => $carThreshold,
                    'car_breach' => $carBreach,
                    'liquidity_ratio_pct' => $liq,
                    'liquidity_threshold_pct' => $liqThreshold,
                    'liquidity_breach' => $liqBreach,
                    'npl_ratio_pct' => $npl,
                    'npl_threshold_pct' => $nplThreshold,
                    'npl_breach' => $nplBreach,
                    'cost_to_income_pct' => $cti,
                    'cti_threshold_pct' => $ctiThreshold,
                    'cti_breach' => $ctiBreach,
                    'total_assets_usd' => $assets,
                    'regulatory_capital_usd' => $regCapital,
                    'any_breach' => $carBreach || $liqBreach || $nplBreach || $ctiBreach,
                ];
            }
        }

        return $rows;
    }

    /**
     * 4. PRD 10: Risk-Based Audit Plans.
     *
     * @return array<int, array<string, mixed>>
     */
    private function riskAuditPlans(): array
    {
        $units = [
            ['POS Acquiring & Agency Network', 'Nigeria', 92, 64, 'Daniel Okafor', 'In Fieldwork', 7, 'Review merchant terminal fee leakage, NIBSS settlement aging, and agent float controls.'],
            ['Cross-Border Treasury & FX', 'United Kingdom', 88, 68, 'Amina Adeyemi', 'Remediation', 5, 'Validate Nostro reconciliations, SWIFT settlement breaks, and FX spread postings.'],
            ['Core Banking & GL Operations', 'Global Consolidated', 86, 62, 'Daniel Okafor', 'In Fieldwork', 6, 'Test Delegation of Authority overrides, manual suspense journals, and maker-checker logs.'],
            ['KYC Onboarding & Sanctions Screening', 'United States', 84, 71, 'Kemi Balogun', 'Draft Report', 4, 'Evaluate Tier 1 transaction limits above $1,000, expired IDs, and OFAC screening latency.'],
            ['Card Issuing & Scheme Settlement', 'United Kingdom', 81, 74, 'Samuel Mensah', 'In Fieldwork', 3, 'Audit Visa/Mastercard interchange billing, chargeback reserves, and settlement reconciliation.'],
            ['Merchant Lending & Credit Underwriting', 'Nigeria', 90, 60, 'Amina Adeyemi', 'Remediation', 8, 'Assess NPL classification accuracy, collateral triggers, and automated scoring overrides.'],
            ['Open Banking API Gateway', 'Germany', 76, 78, 'Daniel Okafor', 'Completed', 1, 'Verify PSD2 SCA tokens, API uptime SLAs, and partner webhook authentication.'],
            ['Payroll & People Operations', 'Nigeria', 79, 65, 'Kemi Balogun', 'In Fieldwork', 5, 'Execute ghost worker verification, off-cycle salary spike testing, and training compliance.'],
            ['ACH & US Clearing Operations', 'United States', 83, 73, 'Samuel Mensah', 'Planned', 2, 'Inspect ACH return rate thresholds, NACHA compliance, and T+1 settlement reconciliation.'],
            ['UPI & Instant Payments Rail', 'India', 78, 72, 'Priya Subramanian', 'Draft Report', 3, 'Audit NPCI reconciliation timers, transaction timeout reversals, and fee schedule integrity.'],
            ['SEPA & European Treasury', 'France', 72, 81, 'Samuel Mensah', 'Completed', 1, 'Test SEPA Instant cut-off reconciliation and liquidity buffer reporting.'],
            ['Mobile Banking & Fraud Engine', 'Ghana', 85, 66, 'Daniel Okafor', 'In Fieldwork', 6, 'Review late-night high-value alerting thresholds and rapid velocity blocking rules.'],
            ['Cloud Infrastructure & IAM', 'Global Consolidated', 80, 77, 'Amina Adeyemi', 'Planned', 2, 'Validate production BigQuery read-only boundaries, key rotation, and privileged access logs.'],
            ['Chargebacks & Dispute Resolution', 'Canada', 69, 79, 'Kemi Balogun', 'Completed', 1, 'Examine representment win rates, provisional credit reversals, and SLA timelines.'],
            ['AML Transaction Monitoring', 'United States', 91, 67, 'Amina Adeyemi', 'Remediation', 6, 'Test sub-$10k structuring rule calibration and SAR filing timeliness.'],
            ['Enterprise Fee Billing Engine', 'Global Consolidated', 87, 63, 'Daniel Okafor', 'In Fieldwork', 7, 'Recompute contracted fee schedules against actual ledger postings across 8 markets.'],
            ['Third-Party Processor Governance', 'United Kingdom', 74, 76, 'Samuel Mensah', 'Planned', 2, 'Review Stripe, NIBSS, and clearing partner SLA adherence and failover readiness.'],
            ['Regulatory Capital & Liquidity Reporting', 'Nigeria', 82, 70, 'Amina Adeyemi', 'Draft Report', 4, 'Reconcile CBN CAR and liquidity returns to audited general ledger balances.'],
            ['Customer Data Privacy & PII Controls', 'Germany', 77, 82, 'Kemi Balogun', 'Completed', 0, 'Verify GDPR masking enforcement, export logging, and Viewer role restrictions.'],
            ['Enterprise Payroll & Bonus Governance', 'United Kingdom', 64, 84, 'Priya Subramanian', 'Completed', 1, 'Audit executive reward approvals against Remuneration Committee mandates.'],
            ['Agent Float & Liquidity Risk', 'Ghana', 84, 68, 'Daniel Okafor', 'Remediation', 4, 'Test super-agent overdraft caps and intraday prefunding reconciliation.'],
            ['API Partner Onboarding & KYB', 'India', 75, 74, 'Priya Subramanian', 'Planned', 2, 'Sample newly onboarded enterprise merchants for beneficial ownership verification.'],
            ['Disaster Recovery & Channel Resilience', 'Global Consolidated', 79, 75, 'Samuel Mensah', 'In Fieldwork', 3, 'Review MTTR trends and post-incident remediation closure across POS and Transfer rails.'],
            ['Tax Withholding & Statutory Remittance', 'Canada', 61, 86, 'Kemi Balogun', 'Completed', 0, 'Verify automated withholding tax accruals and timely statutory filings.'],
        ];

        $cycles = ['2025-Q3', '2025-Q4', '2026-Q1', '2026-Q2', '2026-Q3', '2026-Q4'];
        $rows = [];

        foreach ($units as $idx => $u) {
            [$bu, $region, $inherent, $control, $auditor, $status, $findings, $notes] = $u;
            $residual = (int) round(max(15, min(98, $inherent * (1 - ($control / 160)))));
            $rating = match (true) {
                $residual >= 52 => 'High',
                $residual >= 38 => 'Medium',
                default => 'Low',
            };

            $deadlineOffset = match ($status) {
                'Remediation' => mt_rand(-12, 35),
                'Completed' => mt_rand(-90, -15),
                default => mt_rand(15, 110),
            };

            $rows[] = [
                'plan_id' => sprintf('AUD-2026-%03d', $idx + 1),
                'business_unit' => $bu,
                'region' => $region,
                'audit_cycle' => $cycles[$idx % count($cycles)],
                'inherent_risk_score' => $inherent,
                'control_effectiveness_score' => $control,
                'residual_risk_score' => $residual,
                'risk_rating' => $rating,
                'assigned_auditor' => $auditor,
                'cycle_status' => $status,
                'open_findings' => $findings,
                'remediation_deadline' => $this->anchorDate->addDays($deadlineOffset)->format('Y-m-d'),
                'last_audited_at' => $this->anchorDate->subDays(mt_rand(45, 360))->format('Y-m-d'),
                'scope_notes' => $notes,
            ];
        }

        return $rows;
    }

    /**
     * 5. PRD 14: HR & Payroll Review (ghost worker checks, salary spikes, overdue compliance training).
     *
     * @return array<int, array<string, mixed>>
     */
    private function hrPayrollReview(): array
    {
        $firstNames = ['Olumide', 'Grace', 'Rohan', 'Hannah', 'Kojo', 'Lukas', 'Camille', 'Liam', 'Zainab', 'Ethan', 'Ananya', 'Ngozi', 'Sophie', 'David', 'Yusuf', 'Chloe'];
        $lastNames = ['Adebayo', 'Osei', 'Patel', 'Thompson', 'Schneider', 'Laurent', 'Nwosu', 'Williams', 'Sharma', 'Mensah', 'Bello', 'Martin', 'Campbell', 'Okafor', 'Davies', 'Kowalski'];
        $departments = ['Engineering', 'Payment Operations', 'Finance & Treasury', 'Risk & Compliance', 'Sales & Agency', 'Customer Experience', 'People & Culture', 'Legal'];
        $grades = ['G4 Associate', 'G5 Senior', 'G6 Lead', 'G7 Manager', 'G8 Director'];
        $statuses = ['Open', 'Investigating', 'Escalated to HR', 'Cleared'];
        $rows = [];

        for ($i = 1; $i <= 180; $i++) {
            $market = self::MARKETS[mt_rand(0, count(self::MARKETS) - 1)];
            $monthsBack = mt_rand(0, 23);
            $reviewMonth = $this->anchorDate->subMonths($monthsBack)->format('Y-m');
            $first = $firstNames[mt_rand(0, count($firstNames) - 1)];
            $last = $lastNames[mt_rand(0, count($lastNames) - 1)];
            $name = $first.' '.$last;
            $email = strtolower($first.'.'.$last.'.'.$i.'@moniepoint.com');
            $department = $departments[mt_rand(0, count($departments) - 1)];
            $grade = $grades[mt_rand(0, count($grades) - 1)];

            $prevSalary = round(mt_rand(3200, 14800) * (0.65 + $market['weight'] * 0.45), 2);
            $roll = mt_rand(1, 100);

            $ghostFlag = false;
            $spikeFlag = false;
            $trainingOverdue = false;

            if ($roll <= 10) {
                $category = 'Ghost Worker Indicator';
                $ghostFlag = true;
                $baseSalary = $prevSalary;
                $trainingPct = round(mt_rand(0, 25), 2);
                $daysOverdue = mt_rand(45, 160);
                $severity = 'Critical';
            } elseif ($roll <= 22) {
                $category = 'Unauthorized Salary Spike';
                $spikeFlag = true;
                $baseSalary = round($prevSalary * (mt_rand(128, 175) / 100), 2);
                $trainingPct = round(mt_rand(75, 100), 2);
                $daysOverdue = 0;
                $severity = 'High';
            } elseif ($roll <= 30) {
                $category = 'Duplicate Bank Account';
                $ghostFlag = true;
                $baseSalary = $prevSalary;
                $trainingPct = round(mt_rand(40, 85), 2);
                $daysOverdue = mt_rand(0, 35);
                $severity = 'Critical';
            } elseif ($roll <= 52) {
                $category = 'Overdue Compliance Training';
                $trainingOverdue = true;
                $baseSalary = round($prevSalary * (mt_rand(100, 106) / 100), 2);
                $trainingPct = round(mt_rand(20, 72), 2);
                $daysOverdue = mt_rand(12, 95);
                $severity = $daysOverdue > 45 ? 'High' : 'Medium';
            } elseif ($roll <= 58) {
                $category = 'Terminated Still Active';
                $ghostFlag = true;
                $baseSalary = $prevSalary;
                $trainingPct = 0.00;
                $daysOverdue = mt_rand(30, 120);
                $severity = 'Critical';
            } else {
                $category = 'Compliant';
                $baseSalary = round($prevSalary * (mt_rand(100, 108) / 100), 2);
                $trainingPct = round(mt_rand(92, 100), 2);
                $daysOverdue = 0;
                $severity = 'Low';
            }

            $variancePct = $prevSalary > 0 ? round((($baseSalary - $prevSalary) / $prevSalary) * 100, 2) : 0.00;

            $rows[] = [
                'review_id' => sprintf('HRR-%s-%04d', substr($reviewMonth, 0, 4), $i),
                'review_month' => $reviewMonth,
                'employee_id' => sprintf('EMP-%05d', 40000 + $i * 13),
                'employee_name' => $name,
                'employee_email' => $email,
                'country' => $market['name'],
                'department' => $department,
                'job_grade' => $grade,
                'base_salary_usd' => $baseSalary,
                'prev_salary_usd' => $prevSalary,
                'salary_variance_pct' => $variancePct,
                'exception_category' => $category,
                'ghost_worker_flag' => $ghostFlag,
                'unauthorized_spike_flag' => $spikeFlag,
                'training_overdue_flag' => $trainingOverdue,
                'training_completion_pct' => $trainingPct,
                'days_overdue' => $daysOverdue,
                'severity' => $severity,
                'status' => $category === 'Compliant' ? 'Cleared' : $statuses[mt_rand(0, 2)],
            ];
        }

        return $rows;
    }

    /**
     * 6. Core Transactions Ledger (2-year sample normalized to USD).
     *
     * @return array<int, array<string, mixed>>
     */
    private function transactions(): array
    {
        $rows = [];

        for ($i = 1; $i <= 600; $i++) {
            $market = $this->pickWeightedMarket();
            $date = $this->anchorDate->subDays(mt_rand(0, 720));
            $channel = self::CHANNELS[mt_rand(0, count(self::CHANNELS) - 1)];
            $state = $market['states'][mt_rand(0, count($market['states']) - 1)];
            $amountUsd = round(mt_rand(45, 48000) + (mt_rand(0, 99) / 100), 2);
            $feeRate = match ($channel) {
                'Cross-Border Wire' => 0.0185,
                'Card Acquiring' => 0.0150,
                'POS Terminal' => 0.0095,
                default => 0.0065,
            };
            $statusRoll = mt_rand(1, 100);
            $status = $statusRoll <= 93 ? 'Completed' : ($statusRoll <= 97 ? 'Failed' : 'Pending');

            $rows[] = [
                'transaction_id' => sprintf('TXN-%s-%06d', $date->format('Y'), 100000 + $i),
                'transaction_date' => $date->format('Y-m-d'),
                'month_key' => $date->format('Y-m'),
                'customer_id' => sprintf('CUS-%s-%05d', $market['code'], mt_rand(10000, 99999)),
                'country' => $market['name'],
                'state_region' => $state,
                'currency' => $market['currency'],
                'channel' => $channel,
                'settlement_partner' => $market['partner'],
                'amount_usd' => $amountUsd,
                'fee_usd' => round($amountUsd * $feeRate, 2),
                'status' => $status,
            ];
        }

        return $rows;
    }

    /**
     * 7. PRD 3: Fee Leakage Exceptions.
     *
     * @return array<int, array<string, mixed>>
     */
    private function feeLeakageExceptions(): array
    {
        $rules = [
            'Stale Merchant Pricing Tier',
            'FX Markup Override Missing',
            'Waived POS MDR Without Approval',
            'Cross-Border Fee Cap Misconfiguration',
            'Zero-Fee Legacy API Profile',
        ];
        $statuses = ['Open', 'Under Review', 'Recovery Initiated', 'Resolved'];
        $rows = [];

        for ($i = 1; $i <= 160; $i++) {
            $market = $this->pickWeightedMarket();
            $date = $this->anchorDate->subDays(mt_rand(1, 365));
            $channel = self::CHANNELS[mt_rand(0, count(self::CHANNELS) - 1)];
            $txnAmount = round(mt_rand(1200, 145000) + (mt_rand(0, 99) / 100), 2);
            $expectedFee = round($txnAmount * (mt_rand(110, 235) / 10000), 2);
            $chargedFee = round($expectedFee * (mt_rand(10, 68) / 100), 2);
            $shortfall = round(max(12.50, $expectedFee - $chargedFee), 2);

            $rows[] = [
                'exception_id' => sprintf('FLE-%s-%04d', $date->format('Y'), $i),
                'transaction_id' => sprintf('TXN-%s-%06d', $date->format('Y'), 200000 + $i * 7),
                'exception_date' => $date->format('Y-m-d'),
                'customer_id' => sprintf('CUS-%s-%05d', $market['code'], mt_rand(10000, 99999)),
                'country' => $market['name'],
                'currency' => $market['currency'],
                'channel' => $channel,
                'txn_amount_usd' => $txnAmount,
                'expected_fee_usd' => $expectedFee,
                'charged_fee_usd' => $chargedFee,
                'shortfall_usd' => $shortfall,
                'leakage_rule' => $rules[mt_rand(0, count($rules) - 1)],
                'status' => $date->greaterThan($this->anchorDate->subDays(60)) ? $statuses[mt_rand(0, 2)] : $statuses[mt_rand(1, 3)],
            ];
        }

        return $rows;
    }

    /**
     * 8. PRD 7 & 8: Reconciliation Aging.
     *
     * @return array<int, array<string, mixed>>
     */
    private function reconciliationAging(): array
    {
        $partners = [
            ['name' => 'ACH', 'country' => 'United States', 'currency' => 'USD'],
            ['name' => 'NIBSS', 'country' => 'Nigeria', 'currency' => 'NGN'],
            ['name' => 'SWIFT', 'country' => 'United Kingdom', 'currency' => 'GBP'],
            ['name' => 'SEPA', 'country' => 'Germany', 'currency' => 'EUR'],
            ['name' => 'Stripe', 'country' => 'United States', 'currency' => 'USD'],
            ['name' => 'Faster Payments', 'country' => 'United Kingdom', 'currency' => 'GBP'],
            ['name' => 'UPI', 'country' => 'India', 'currency' => 'INR'],
            ['name' => 'GhIPSS', 'country' => 'Ghana', 'currency' => 'GHS'],
        ];
        $reasons = [
            'Partner Settlement File Missing',
            'Amount Variance (FX Rounding)',
            'Duplicate Credit Leg Posted',
            'Cut-Off Timing Mismatch',
            'Unmapped Clearing Reference',
        ];
        $rows = [];

        for ($i = 1; $i <= 180; $i++) {
            $partner = $partners[mt_rand(0, count($partners) - 1)];
            $bucketRoll = mt_rand(1, 100);

            if ($bucketRoll <= 34) {
                $days = mt_rand(0, 2);
                $bucket = '0-2 Days';
                $status = 'Pending Match';
            } elseif ($bucketRoll <= 62) {
                $days = mt_rand(3, 6);
                $bucket = '3-6 Days';
                $status = 'Investigating';
            } elseif ($bucketRoll <= 82) {
                $days = mt_rand(7, 13);
                $bucket = '7-13 Days';
                $status = 'Escalated';
            } else {
                $days = mt_rand(14, 42);
                $bucket = '14+ Days';
                $status = 'Critical Escalation';
            }

            $valueDate = $this->anchorDate->subDays($days);
            $amountUsd = round(mt_rand(1850, 92000) + (mt_rand(0, 99) / 100), 2);

            $rows[] = [
                'recon_id' => sprintf('REC-%s-%04d', $valueDate->format('Y'), $i),
                'value_date' => $valueDate->format('Y-m-d'),
                'settlement_partner' => $partner['name'],
                'country' => $partner['country'],
                'currency' => $partner['currency'],
                'channel' => self::CHANNELS[mt_rand(0, count(self::CHANNELS) - 1)],
                'customer_id' => sprintf('CUS-%s-%05d', strtoupper(substr($partner['country'], 0, 2)), mt_rand(10000, 99999)),
                'amount_usd' => $amountUsd,
                'days_unmatched' => $days,
                'aging_bucket' => $bucket,
                'break_reason' => $reasons[mt_rand(0, count($reasons) - 1)],
                'status' => $status,
            ];
        }

        return $rows;
    }

    /**
     * 9. PRD 2: KYC Limit Breaches.
     *
     * @return array<int, array<string, mixed>>
     */
    private function kycLimitBreaches(): array
    {
        $docStatuses = ['Missing_ID', 'Expired_Doc', 'Unverified_Address', 'Sanctions_Review'];
        $statuses = ['Open', 'Customer Contacted', 'Account Restricted', 'Remediated'];
        $rows = [];

        for ($i = 1; $i <= 130; $i++) {
            $market = $this->pickWeightedMarket();
            $date = $this->anchorDate->subDays(mt_rand(1, 360));
            $docStatus = $docStatuses[mt_rand(0, count($docStatuses) - 1)];
            $isTier1 = mt_rand(1, 100) <= 72;
            $tier = $isTier1 ? 'Tier 1' : 'Tier 2';
            $limit = $isTier1 ? 1000.00 : 5000.00;
            $txnAmount = round($limit * (mt_rand(115, 680) / 100), 2);

            $breachType = $isTier1 ? 'Tier 1 > $1,000 Breach' : 'Tier 2 Velocity / Doc Breach';
            $severity = match (true) {
                $docStatus === 'Sanctions_Review' || $txnAmount >= 4500 => 'Critical',
                $docStatus === 'Missing_ID' || $txnAmount >= 2500 => 'High',
                default => 'Medium',
            };

            $custId = sprintf('CUS-%s-%05d', $market['code'], mt_rand(10000, 99999));

            $rows[] = [
                'breach_id' => sprintf('KYC-%s-%04d', $date->format('Y'), $i),
                'breach_date' => $date->format('Y-m-d'),
                'customer_id' => $custId,
                'customer_email' => strtolower(str_replace('-', '', $custId)).'@merchant-mail.example',
                'country' => $market['name'],
                'currency' => $market['currency'],
                'kyc_tier' => $tier,
                'breach_type' => $breachType,
                'txn_amount_usd' => $txnAmount,
                'tier_limit_usd' => $limit,
                'doc_status' => $docStatus,
                'severity' => $severity,
                'status' => $date->greaterThan($this->anchorDate->subDays(45)) ? $statuses[mt_rand(0, 2)] : $statuses[mt_rand(1, 3)],
            ];
        }

        return $rows;
    }

    /**
     * 10. PRD 4: Fraud Alerts.
     *
     * @return array<int, array<string, mixed>>
     */
    private function fraudAlerts(): array
    {
        $types = [
            'Late-Night High-Value',
            'Rapid Velocity',
            'Sub-$10k Structuring',
        ];
        $triageStatuses = ['New', 'Investigating', 'Escalated to AML', 'False Positive', 'Confirmed Fraud'];
        $rows = [];

        for ($i = 1; $i <= 160; $i++) {
            $market = $this->pickWeightedMarket();
            $date = $this->anchorDate->subDays(mt_rand(0, 240));
            $type = $types[mt_rand(0, count($types) - 1)];

            if ($type === 'Late-Night High-Value') {
                $hour = mt_rand(0, 4);
                $amountUsd = round(mt_rand(12500, 88000) + (mt_rand(0, 99) / 100), 2);
                $velocity = mt_rand(1, 4);
                $riskScore = mt_rand(74, 98);
            } elseif ($type === 'Rapid Velocity') {
                $hour = mt_rand(6, 23);
                $amountUsd = round(mt_rand(3200, 24000) + (mt_rand(0, 99) / 100), 2);
                $velocity = mt_rand(9, 34);
                $riskScore = mt_rand(68, 95);
            } else {
                $hour = mt_rand(8, 22);
                $amountUsd = round(mt_rand(9100, 9950) + (mt_rand(0, 99) / 100), 2);
                $velocity = mt_rand(3, 8);
                $riskScore = mt_rand(78, 99);
            }

            $rows[] = [
                'alert_id' => sprintf('FRD-%s-%04d', $date->format('Y'), $i),
                'alert_date' => $date->format('Y-m-d'),
                'transaction_hour' => $hour,
                'customer_id' => sprintf('CUS-%s-%05d', $market['code'], mt_rand(10000, 99999)),
                'country' => $market['name'],
                'currency' => $market['currency'],
                'channel' => self::CHANNELS[mt_rand(0, count(self::CHANNELS) - 1)],
                'alert_type' => $type,
                'amount_usd' => $amountUsd,
                'velocity_count' => $velocity,
                'risk_score' => $riskScore,
                'triage_status' => $date->greaterThan($this->anchorDate->subDays(30))
                    ? $triageStatuses[mt_rand(0, 2)]
                    : $triageStatuses[mt_rand(1, 4)],
            ];
        }

        return $rows;
    }

    /**
     * 11. PRD 9: Geography & Currency Summary (Country -> State/Region drill-down).
     *
     * @return array<int, array<string, mixed>>
     */
    private function geographyCurrencySummary(): array
    {
        $geoChannels = ['POS Terminal', 'Bank Transfer', 'Card Acquiring', 'Mobile App'];
        $rows = [];
        $seq = 1;

        foreach (self::MARKETS as $market) {
            foreach ($market['states'] as $stateIdx => $state) {
                $stateWeight = max(0.35, 1.0 - ($stateIdx * 0.16));

                foreach ($geoChannels as $channel) {
                    $txnCount = (int) round(mt_rand(28000, 62000) * $market['weight'] * $stateWeight);
                    $avgTicket = round(mt_rand(65, 340) * (0.75 + $market['weight'] * 0.35), 2);
                    $volumeUsd = round($txnCount * $avgTicket, 2);
                    $failureRate = round(mt_rand(35, 295) / 100, 3);

                    $rows[] = [
                        'summary_id' => sprintf('GEO-%s-%04d', $market['code'], $seq++),
                        'country' => $market['name'],
                        'country_code' => $market['code'],
                        'state_region' => $state,
                        'currency' => $market['currency'],
                        'channel' => $channel,
                        'txn_count' => $txnCount,
                        'volume_usd' => $volumeUsd,
                        'avg_ticket_usd' => $avgTicket,
                        'failure_rate_pct' => $failureRate,
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * 12. PRD 13: Cost-to-Serve Analysis (with realistic loss-making channels/corridors).
     *
     * @return array<int, array<string, mixed>>
     */
    private function costToServeAnalysis(): array
    {
        $ctsChannels = ['POS Terminal', 'Bank Transfer', 'Card Acquiring', 'Cross-Border Wire'];
        $rows = [];
        $seq = 1;

        for ($m = 5; $m >= 0; $m--) {
            $periodMonth = $this->anchorDate->subMonths($m)->format('Y-m');

            foreach (self::MARKETS as $market) {
                foreach ($ctsChannels as $channel) {
                    $txnCount = (int) round(mt_rand(18000, 95000) * $market['weight']);
                    $grossRevenue = round($txnCount * (mt_rand(145, 420) / 100), 2);

                    // Intentionally create realistic loss-making corridors for audit flagging
                    $forceLoss = ($market['code'] === 'GH' && $channel === 'Cross-Border Wire')
                        || ($market['code'] === 'IN' && $channel === 'POS Terminal')
                        || ($market['code'] === 'FR' && $channel === 'Card Acquiring' && $m <= 2);

                    if ($forceLoss) {
                        $processingCost = round($grossRevenue * (mt_rand(74, 88) / 100), 2);
                        $infraCost = round($grossRevenue * (mt_rand(24, 36) / 100), 2);
                    } else {
                        $processingCost = round($grossRevenue * (mt_rand(34, 58) / 100), 2);
                        $infraCost = round($grossRevenue * (mt_rand(12, 24) / 100), 2);
                    }

                    $totalCost = round($processingCost + $infraCost, 2);
                    $netMarginUsd = round($grossRevenue - $totalCost, 2);
                    $netMarginPct = $grossRevenue > 0 ? round(($netMarginUsd / $grossRevenue) * 100, 2) : 0.00;

                    $rows[] = [
                        'cts_id' => sprintf('CTS-%s-%s-%03d', $periodMonth, $market['code'], $seq++),
                        'period_month' => $periodMonth,
                        'country' => $market['name'],
                        'channel' => $channel,
                        'currency' => $market['currency'],
                        'txn_count' => $txnCount,
                        'gross_revenue_usd' => $grossRevenue,
                        'processing_cost_usd' => $processingCost,
                        'infra_cost_usd' => $infraCost,
                        'total_cost_usd' => $totalCost,
                        'net_margin_usd' => $netMarginUsd,
                        'net_margin_pct' => $netMarginPct,
                        'is_loss_making' => $netMarginUsd < 0,
                    ];
                }
            }
        }

        return $rows;
    }

    /**
     * @return array{name: string, code: string, currency: string, weight: float, partner: string, states: array<int, string>}
     */
    private function pickWeightedMarket(): array
    {
        $totalWeight = 0.0;
        foreach (self::MARKETS as $market) {
            $totalWeight += $market['weight'];
        }

        $target = (mt_rand(0, 10000) / 10000) * $totalWeight;
        $running = 0.0;

        foreach (self::MARKETS as $market) {
            $running += $market['weight'];
            if ($target <= $running) {
                return $market;
            }
        }

        return self::MARKETS[0];
    }
}
