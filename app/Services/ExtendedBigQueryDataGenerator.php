<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class ExtendedBigQueryDataGenerator
{
    private const MARKETS = [
        ['name' => 'United States', 'code' => 'US', 'currency' => 'USD', 'partner' => 'ACH'],
        ['name' => 'Nigeria', 'code' => 'NG', 'currency' => 'NGN', 'partner' => 'NIBSS'],
        ['name' => 'United Kingdom', 'code' => 'GB', 'currency' => 'GBP', 'partner' => 'Faster Payments'],
        ['name' => 'India', 'code' => 'IN', 'currency' => 'INR', 'partner' => 'UPI'],
        ['name' => 'Ghana', 'code' => 'GH', 'currency' => 'GHS', 'partner' => 'GhIPSS'],
        ['name' => 'Germany', 'code' => 'DE', 'currency' => 'EUR', 'partner' => 'SEPA'],
        ['name' => 'Canada', 'code' => 'CA', 'currency' => 'CAD', 'partner' => 'Stripe'],
        ['name' => 'France', 'code' => 'FR', 'currency' => 'EUR', 'partner' => 'SEPA'],
    ];

    private const CHANNELS = ['Card/POS', 'Bank Transfer', 'Mobile App', 'Web Checkout', 'API/Direct Debit', 'ATM'];

    private CarbonImmutable $anchor;

    public function __construct(?CarbonImmutable $anchor = null)
    {
        $this->anchor = $anchor ?? CarbonImmutable::now('UTC')->startOfDay();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function generateTable(string $tableName, string $dataset = 'transactions'): array
    {
        mt_srand(crc32('moniepoint_v2_'.$tableName));

        return match ($tableName) {
            'fee_overcharge_exceptions' => $this->feeOverchargeExceptions(),
            'revenue_recoveries' => $this->revenueRecoveries(),
            'partner_settlement_differences' => $this->partnerSettlementDifferences(),
            'card_lifecycle_audit' => $this->cardLifecycleAudit(),
            'card_usage_exceptions' => $this->cardUsageExceptions(),
            'channel_processing_delays' => $this->channelProcessingDelays(),
            'audit_findings_register' => $this->auditFindingsRegister(),
            'audit_control_scripts' => $this->auditControlScripts($dataset),
            'access_reviews' => $this->accessReviews(),
            'data_governance_catalog' => $this->dataGovernanceCatalog($dataset),
            default => [],
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function feeOverchargeExceptions(): array
    {
        $segments = ['Retail', 'SME', 'Corporate'];
        $causes = ['Duplicate Fee Posting', 'Wrong FX Spread Tier Applied', 'Uncapped Percentage Fee', 'Stale Tariff Override', 'Cross-Border Surcharge Misapplied'];
        $statuses = ['Pending Refund', 'Refund Approved', 'Refunded', 'Under Investigation'];
        $rows = [];

        for ($i = 1; $i <= 85; $i++) {
            $m = self::MARKETS[mt_rand(0, count(self::MARKETS) - 1)];
            $date = $this->anchor->subDays(mt_rand(1, 360));
            $amount = round(mt_rand(400, 42000) + mt_rand(0, 99) / 100, 2);
            $expected = round(min(150.0, max(2.50, $amount * 0.0085)), 2);
            $overcharge = round(mt_rand(450, 9500) / 100, 2);
            $actual = round($expected + $overcharge, 2);

            $rows[] = [
                'overcharge_id' => sprintf('OVC-%s-%04d', $date->format('Y'), $i),
                'transaction_id' => sprintf('TXN-%06d', 20000 + $i * 19),
                'transaction_date' => $date->format('Y-m-d'),
                'customer_id' => sprintf('CUST-%04d', mt_rand(1000, 4999)),
                'customer_segment' => $segments[mt_rand(0, count($segments) - 1)],
                'country' => $m['name'],
                'channel' => self::CHANNELS[mt_rand(0, count(self::CHANNELS) - 1)],
                'currency' => $m['currency'],
                'amount_usd' => $amount,
                'expected_fee_usd' => $expected,
                'actual_fee_usd' => $actual,
                'overcharge_usd' => $overcharge,
                'root_cause' => $causes[mt_rand(0, count($causes) - 1)],
                'refund_status' => $statuses[mt_rand(0, count($statuses) - 1)],
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function revenueRecoveries(): array
    {
        $owners = ['Daniel Okafor', 'Amina Adeyemi', 'Kemi Balogun', 'Samuel Mensah', 'Priya Subramanian'];
        $statuses = ['Identified', 'Invoiced', 'Disputed', 'Partially Recovered', 'Recovered'];
        $rows = [];

        for ($i = 1; $i <= 90; $i++) {
            $m = self::MARKETS[mt_rand(0, count(self::MARKETS) - 1)];
            $date = $this->anchor->subDays(mt_rand(5, 300));
            $shortfall = round(mt_rand(120, 8400) + mt_rand(0, 99) / 100, 2);
            $status = $statuses[mt_rand(0, count($statuses) - 1)];
            $recovered = match ($status) {
                'Recovered' => $shortfall,
                'Partially Recovered' => round($shortfall * (mt_rand(35, 75) / 100), 2),
                default => 0.00,
            };

            $rows[] = [
                'recovery_id' => sprintf('RCV-%s-%04d', $date->format('Y'), $i),
                'transaction_id' => sprintf('TXN-%06d', 1000 + $i * 43),
                'identified_date' => $date->format('Y-m-d'),
                'customer_id' => sprintf('CUST-%04d', mt_rand(1000, 4999)),
                'country' => $m['name'],
                'channel' => self::CHANNELS[mt_rand(0, count(self::CHANNELS) - 1)],
                'currency' => $m['currency'],
                'shortfall_usd' => $shortfall,
                'recovered_usd' => $recovered,
                'recovery_status' => $status,
                'owner' => $owners[mt_rand(0, count($owners) - 1)],
                'target_date' => $date->addDays(mt_rand(20, 75))->format('Y-m-d'),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function partnerSettlementDifferences(): array
    {
        $partners = ['NIBSS', 'Interswitch', 'Paystack', 'Stripe', 'ACH', 'SWIFT', 'SEPA', 'Faster Payments', 'UPI'];
        $types = ['Short-Pay', 'Over-Pay', 'FX Rounding Variance', 'Duplicate Fee Deduction', 'Missing Batch Leg'];
        $statuses = ['Open', 'Dispute Raised', 'Partner Acknowledged', 'Resolved'];
        $rows = [];

        for ($i = 1; $i <= 120; $i++) {
            $m = self::MARKETS[mt_rand(0, count(self::MARKETS) - 1)];
            $date = $this->anchor->subDays(mt_rand(1, 180));
            $ledger = round(mt_rand(4500, 240000) + mt_rand(0, 99) / 100, 2);
            $type = $types[mt_rand(0, count($types) - 1)];
            $delta = round(mt_rand(45, 9200) + mt_rand(0, 99) / 100, 2);
            $partnerAmt = $type === 'Over-Pay' ? round($ledger + $delta, 2) : round(max(100.0, $ledger - $delta), 2);
            $diff = round($partnerAmt - $ledger, 2);

            $rows[] = [
                'diff_id' => sprintf('SDF-%s-%04d', $date->format('Y'), $i),
                'settlement_date' => $date->format('Y-m-d'),
                'batch_ref' => sprintf('BCH-%s-%05d', $m['code'], 50000 + $i * 11),
                'settlement_partner' => $partners[mt_rand(0, count($partners) - 1)],
                'country' => $m['name'],
                'currency' => $m['currency'],
                'channel' => self::CHANNELS[mt_rand(0, count(self::CHANNELS) - 1)],
                'ledger_amount_usd' => $ledger,
                'partner_settled_amount_usd' => $partnerAmt,
                'difference_usd' => $diff,
                'variance_type' => $type,
                'status' => $statuses[mt_rand(0, count($statuses) - 1)],
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function cardLifecycleAudit(): array
    {
        $schemes = ['Visa', 'Mastercard', 'Verve'];
        $types = ['Debit', 'Virtual', 'Business'];
        $rows = [];

        for ($i = 1; $i <= 150; $i++) {
            $m = self::MARKETS[mt_rand(0, count(self::MARKETS) - 1)];
            $roll = mt_rand(1, 100);
            if ($roll <= 22) {
                $daysToExpiry = -mt_rand(1, 120);
                $bucket = 'Expired';
                $status = mt_rand(1, 100) <= 35 ? 'Active (Breach)' : 'Expired';
                $afterExpiry = $status === 'Active (Breach)' ? mt_rand(1, 14) : 0;
            } elseif ($roll <= 48) {
                $daysToExpiry = mt_rand(1, 30);
                $bucket = '0-30 Days';
                $status = 'Renewal Pending';
                $afterExpiry = 0;
            } elseif ($roll <= 68) {
                $daysToExpiry = mt_rand(31, 60);
                $bucket = '31-60 Days';
                $status = 'Active';
                $afterExpiry = 0;
            } elseif ($roll <= 84) {
                $daysToExpiry = mt_rand(61, 90);
                $bucket = '61-90 Days';
                $status = 'Active';
                $afterExpiry = 0;
            } else {
                $daysToExpiry = mt_rand(91, 720);
                $bucket = 'Active';
                $status = 'Active';
                $afterExpiry = 0;
            }

            $expiry = $this->anchor->addDays($daysToExpiry);
            $issue = $expiry->subYears(3);
            $scheme = $schemes[mt_rand(0, count($schemes) - 1)];
            $bin = match ($scheme) {
                'Visa' => '4532',
                'Mastercard' => '5399',
                default => '5061',
            };

            $rows[] = [
                'card_token' => sprintf('CRD-%s-%05d', $m['code'], 10000 + $i * 7),
                'masked_pan' => sprintf('%s **** **** %04d', $bin, mt_rand(1000, 9999)),
                'customer_id' => sprintf('CUST-%04d', mt_rand(1000, 4999)),
                'country' => $m['name'],
                'card_scheme' => $scheme,
                'card_type' => $types[mt_rand(0, count($types) - 1)],
                'issue_date' => $issue->format('Y-m-d'),
                'expiry_date' => $expiry->format('Y-m-d'),
                'days_to_expiry' => $daysToExpiry,
                'expiry_bucket' => $bucket,
                'card_status' => $status,
                'txns_after_expiry' => $afterExpiry,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function cardUsageExceptions(): array
    {
        $schemes = ['Visa', 'Mastercard', 'Verve'];
        $types = ['Expired Card Authorization', 'Blocked Card Attempt', 'PIN Retry Burst', 'Cross-Border Velocity', 'High-Risk MCC Usage'];
        $statuses = ['Open', 'Card Blocked', 'Customer Verified', 'Escalated'];
        $rows = [];

        for ($i = 1; $i <= 110; $i++) {
            $m = self::MARKETS[mt_rand(0, count(self::MARKETS) - 1)];
            $date = $this->anchor->subDays(mt_rand(0, 180));
            $type = $types[mt_rand(0, count($types) - 1)];
            $amount = round(mt_rand(80, 18500) + mt_rand(0, 99) / 100, 2);
            $attempts = $type === 'PIN Retry Burst' ? mt_rand(5, 19) : mt_rand(1, 6);
            $severity = match (true) {
                $type === 'Expired Card Authorization' || $amount >= 10000 => 'Critical',
                $type === 'Blocked Card Attempt' || $attempts >= 8 => 'High',
                default => 'Medium',
            };

            $rows[] = [
                'exception_id' => sprintf('CUE-%s-%04d', $date->format('Y'), $i),
                'event_date' => $date->format('Y-m-d'),
                'card_token' => sprintf('CRD-%s-%05d', $m['code'], 10000 + mt_rand(1, 150) * 7),
                'masked_pan' => sprintf('5399 **** **** %04d', mt_rand(1000, 9999)),
                'customer_id' => sprintf('CUST-%04d', mt_rand(1000, 4999)),
                'country' => $m['name'],
                'currency' => $m['currency'],
                'card_scheme' => $schemes[mt_rand(0, count($schemes) - 1)],
                'exception_type' => $type,
                'amount_usd' => $amount,
                'attempt_count' => $attempts,
                'severity' => $severity,
                'status' => $statuses[mt_rand(0, count($statuses) - 1)],
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function channelProcessingDelays(): array
    {
        $reasons = ['Upstream Switch Queue', 'ISO 8583 Retries', 'Fraud Scoring Timeout', 'Settlement Batch Contention', 'TLS Handshake Latency'];
        $statuses = ['Resolved', 'Monitoring', 'Investigating'];
        $rows = [];
        $seq = 1;

        for ($mIdx = 11; $mIdx >= 0; $mIdx--) {
            $monthStart = $this->anchor->subMonths($mIdx)->startOfMonth();
            foreach (self::CHANNELS as $cIdx => $channel) {
                $market = self::MARKETS[($mIdx + $cIdx) % count(self::MARKETS)];
                $sla = match ($channel) {
                    'Card/POS', 'ATM' => 2500,
                    'API/Direct Debit' => 1800,
                    default => 3000,
                };
                $breach = mt_rand(1, 100) <= 38;
                $avg = $breach ? mt_rand($sla + 300, $sla + 4200) : mt_rand(650, $sla - 200);
                $p95 = (int) round($avg * (mt_rand(135, 190) / 100));

                $rows[] = [
                    'delay_id' => sprintf('DLY-%s-%04d', $monthStart->format('Y'), $seq++),
                    'event_date' => $monthStart->addDays(mt_rand(1, 26))->format('Y-m-d'),
                    'month_key' => $monthStart->format('Y-m'),
                    'country' => $market['name'],
                    'channel' => $channel,
                    'settlement_partner' => $market['partner'],
                    'txn_count_delayed' => mt_rand(18, 640),
                    'avg_latency_ms' => $avg,
                    'p95_latency_ms' => $p95,
                    'sla_threshold_ms' => $sla,
                    'sla_breached' => $breach,
                    'delay_reason' => $reasons[mt_rand(0, count($reasons) - 1)],
                    'status' => $mIdx <= 1 ? $statuses[mt_rand(0, 2)] : 'Resolved',
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function auditFindingsRegister(): array
    {
        $templates = [
            ['Reconciliation', 'Unreconciled NIBSS credits exceeding 14-day SLA', 'Critical'],
            ['Revenue Assurance', 'Unauthorized POS MDR fee waivers without approval', 'High'],
            ['Compliance & KYC', 'Tier 1 wallets exceeding $1,000 daily transaction cap', 'Critical'],
            ['Fraud & AML', 'Unactioned sub-$10k structuring clusters across branches', 'Critical'],
            ['Compliance & KYC', 'Self-approved core banking GL manual journals', 'Critical'],
            ['Operational Performance', 'POS terminal switch timeout SLA breaches', 'High'],
            ['Compliance & KYC', 'Active cards transacting past expiry date', 'High'],
            ['Audit & Remediation', 'Ghost worker indicators on regional payroll run', 'Critical'],
            ['Reconciliation', 'FX rounding settlement differences on SWIFT batches', 'Medium'],
            ['Customer & Geography', 'Elevated Web Checkout failure rates in emerging rails', 'Medium'],
        ];
        $owners = ['Daniel Okafor', 'Amina Adeyemi', 'Kemi Balogun', 'Samuel Mensah', 'Priya Subramanian'];
        $verifiers = ['Amina Adeyemi', 'Chief Audit Officer', 'VP Internal Audit'];
        $rows = [];

        for ($i = 1; $i <= 60; $i++) {
            [$domain, $title, $sev] = $templates[($i - 1) % count($templates)];
            $m = self::MARKETS[mt_rand(0, count(self::MARKETS) - 1)];
            $opened = $this->anchor->subDays(mt_rand(15, 220));
            $roll = mt_rand(1, 100);

            if ($roll <= 32) {
                $status = 'Closed';
                $due = $opened->addDays(45);
                $closed = $due->subDays(mt_rand(1, 12));
                $isOverdue = false;
                $evidenceRef = sprintf('EVD-2026-%04d.pdf', $i);
                $evidenceSummary = 'Reconciled ledger extract, system patch ticket, and sign-off memo verified.';
                $verifiedBy = $verifiers[mt_rand(0, count($verifiers) - 1)];
            } elseif ($roll <= 58) {
                $status = 'In Remediation';
                $due = $this->anchor->subDays(mt_rand(3, 35));
                $closed = null;
                $isOverdue = true;
                $evidenceRef = '';
                $evidenceSummary = 'Pending final control re-test evidence from operations.';
                $verifiedBy = '';
            } elseif ($roll <= 78) {
                $status = 'Open';
                $due = $this->anchor->addDays(mt_rand(10, 50));
                $closed = null;
                $isOverdue = false;
                $evidenceRef = '';
                $evidenceSummary = 'Root-cause ticket assigned to engineering.';
                $verifiedBy = '';
            } else {
                $status = 'Pending Verification';
                $due = $this->anchor->addDays(mt_rand(3, 20));
                $closed = null;
                $isOverdue = false;
                $evidenceRef = sprintf('EVD-2026-%04d.pdf', $i);
                $evidenceSummary = 'Remediation proof uploaded; awaiting independent audit sign-off.';
                $verifiedBy = '';
            }

            $rows[] = [
                'finding_id' => sprintf('FND-2026-%03d', $i),
                'domain' => $domain,
                'title' => $title.' ('.$m['name'].')',
                'severity' => $sev,
                'country' => $m['name'],
                'financial_impact_usd' => round(mt_rand(2500, 185000) + mt_rand(0, 99) / 100, 2),
                'owner' => $owners[mt_rand(0, count($owners) - 1)],
                'status' => $status,
                'opened_date' => $opened->format('Y-m-d'),
                'due_date' => $due->format('Y-m-d'),
                'is_overdue' => $isOverdue,
                'closed_date' => $closed ? $closed->format('Y-m-d') : '',
                'evidence_ref' => $evidenceRef,
                'evidence_summary' => $evidenceSummary,
                'verified_by' => $verifiedBy,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function auditControlScripts(string $dataset): array
    {
        $nowTs = $this->anchor->format('Y-m-d').' 08:00:00';
        $scripts = [
            ['CTL-001', 'Unauthorized Fee Undercharging', 'Revenue Assurance', 'Hourly', 'High', "SELECT transaction_id, country, channel, fee_shortfall_usd FROM `{$dataset}.fee_leakage_exceptions` ORDER BY fee_shortfall_usd DESC LIMIT 50", 'Flag any fee shortfall > $0 without valid concession', 'Fail', 313, 'Daniel Okafor'],
            ['CTL-002', 'Fee Overcharging Tariff Check', 'Revenue Assurance', 'Daily', 'Medium', "SELECT overcharge_id, country, channel, overcharge_usd, refund_status FROM `{$dataset}.fee_overcharge_exceptions` ORDER BY overcharge_usd DESC LIMIT 50", 'Flag any charged fee exceeding contracted tariff', 'Fail', 85, 'Daniel Okafor'],
            ['CTL-003', 'Aged Unreconciled 14+ Days', 'Reconciliation', 'Daily', 'Critical', "SELECT transaction_id, settlement_partner, country, amount_usd, days_unreconciled FROM `{$dataset}.reconciliation_aging` WHERE days_unreconciled >= 14 ORDER BY amount_usd DESC LIMIT 50", 'Escalate unmatched settlements aged 14+ days', 'Fail', 112, 'Amina Adeyemi'],
            ['CTL-004', 'Partner Settlement Short-Pay Check', 'Reconciliation', 'Daily', 'High', "SELECT diff_id, settlement_partner, ledger_amount_usd, partner_settled_amount_usd, difference_usd FROM `{$dataset}.partner_settlement_differences` WHERE difference_usd < 0 ORDER BY difference_usd ASC LIMIT 50", 'Detect partner clearing short-pays > $50', 'Fail', 94, 'Samuel Mensah'],
            ['CTL-005', 'Sub-$10k Structuring Detection', 'Fraud & AML', 'Hourly', 'Critical', "SELECT transaction_id, customer_id, country, amount_usd, detected_fraud_type FROM `{$dataset}.fraud_alerts` WHERE LOWER(detected_fraud_type) LIKE '%structur%' ORDER BY amount_usd DESC LIMIT 50", 'Detect transactions clustered between $9,000 and $9,999', 'Fail', 40, 'Amina Adeyemi'],
            ['CTL-006', 'Late-Night High-Value Monitor', 'Fraud & AML', 'Hourly', 'High', "SELECT transaction_id, customer_id, country, amount_usd, detected_fraud_type FROM `{$dataset}.fraud_alerts` WHERE LOWER(detected_fraud_type) LIKE '%late%' ORDER BY amount_usd DESC LIMIT 50", 'Flag retail/SME transfers > $10,000 between 00:00 and 04:59 UTC', 'Fail', 56, 'Daniel Okafor'],
            ['CTL-007', 'Tier 1 KYC > $1,000 Limit Breach', 'Compliance & KYC', 'Hourly', 'Critical', "SELECT transaction_id, customer_id, country, kyc_tier, amount_usd, compliance_flag FROM `{$dataset}.kyc_limit_breaches` WHERE kyc_tier = 'Tier 1' AND amount_usd > 1000 ORDER BY amount_usd DESC LIMIT 50", 'Block or review Tier 1 transactions exceeding $1,000', 'Fail', 96, 'Kemi Balogun'],
            ['CTL-008', 'Missing ID & Expired KYC Documents', 'Compliance & KYC', 'Daily', 'High', "SELECT kyc_status, country, COUNT(*) AS breach_count, ROUND(SUM(amount_usd), 2) AS total_usd FROM `{$dataset}.public_transactions` WHERE kyc_status != 'Complete' GROUP BY 1, 2 ORDER BY breach_count DESC LIMIT 50", 'Zero active transactions allowed with Missing_ID or Expired_Doc', 'Fail', 680, 'Kemi Balogun'],
            ['CTL-009', 'GL Self-Approval SoD Control', 'Compliance & KYC', 'Daily', 'Critical', "SELECT exception_id, journal_ref, gl_account, preparer_name, approver_name, amount_usd FROM `{$dataset}.gl_doa_exceptions` WHERE is_self_approved = TRUE ORDER BY amount_usd DESC LIMIT 50", 'Zero maker-checker self-approved GL journals permitted', 'Fail', 41, 'Amina Adeyemi'],
            ['CTL-010', 'Expired Card Authorization Guard', 'Compliance & KYC', 'Daily', 'High', "SELECT card_token, masked_pan, country, expiry_date, txns_after_expiry FROM `{$dataset}.card_lifecycle_audit` WHERE txns_after_expiry > 0 ORDER BY txns_after_expiry DESC LIMIT 50", 'Zero transactions allowed on expired cards', 'Fail', 14, 'Samuel Mensah'],
            ['CTL-011', 'Channel Uptime 99.90% SLA Monitor', 'Operational Performance', 'Hourly', 'High', "SELECT channel, country, uptime_pct, mttr_minutes, revenue_impact_usd FROM `{$dataset}.channel_uptime_incidents` WHERE sla_breached = TRUE ORDER BY uptime_pct ASC LIMIT 50", 'Channel availability must remain >= 99.90%', 'Warning', 38, 'Priya Subramanian'],
            ['CTL-012', 'Regulatory CAR & Liquidity Floor', 'Operational Performance', 'Monthly', 'Critical', "SELECT period_month, entity_region, car_pct, liquidity_ratio_pct, npl_ratio_pct, cost_to_income_pct FROM `{$dataset}.financial_regulatory_ratios` WHERE any_breach = TRUE ORDER BY period_month DESC LIMIT 50", 'CAR >= 15%, Liquidity >= 30%, NPL <= 5%, CTI <= 60%', 'Warning', 11, 'Amina Adeyemi'],
            ['CTL-013', 'Payroll Ghost Worker & Spike Check', 'Audit & Remediation', 'Monthly', 'Critical', "SELECT review_id, employee_id, country, department, exception_category, base_salary_usd, salary_variance_pct FROM `{$dataset}.hr_payroll_review` WHERE ghost_worker_flag = TRUE OR unauthorized_spike_flag = TRUE ORDER BY base_salary_usd DESC LIMIT 50", 'Verify zero ghost workers or unapproved > 20% salary spikes', 'Fail', 52, 'Kemi Balogun'],
            ['CTL-014', 'Loss-Making Corridor Economics', 'Operational Performance', 'Monthly', 'Medium', "SELECT country, channel, currency, ROUND(SUM(net_margin_usd), 2) AS net_margin_usd FROM `{$dataset}.cost_to_serve_analysis` GROUP BY 1, 2, 3 HAVING SUM(net_margin_usd) < 0 ORDER BY net_margin_usd ASC LIMIT 50", 'Alert when channel net margin turns negative', 'Warning', 3, 'Daniel Okafor'],
        ];

        return array_map(fn (array $s): array => [
            'script_id' => $s[0],
            'name' => $s[1],
            'domain' => $s[2],
            'schedule_cadence' => $s[3],
            'severity' => $s[4],
            'sql_query' => $s[5],
            'threshold_description' => $s[6],
            'last_run_at' => $nowTs,
            'last_status' => $s[7],
            'last_exception_count' => $s[8],
            'owner' => $s[9],
            'is_active' => true,
        ], $scripts);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function accessReviews(): array
    {
        $names = ['Tunde Bakare', 'Sarah Jenkins', 'Priya Nair', 'Chinedu Eze', 'Marcus Weber', 'Kwame Mensah', 'Claire Moreau', 'Ngozi Nwosu', 'Ethan Campbell', 'Zainab Bello', 'Lukas Schneider', 'Rohan Patel'];
        $depts = ['Treasury & FX', 'Core Banking Ops', 'Payment Engineering', 'Risk & Compliance', 'Internal Audit', 'Finance Control'];
        $systems = ['Core Banking Ledger', 'BigQuery Audit Warehouse', 'Card Switch Portal', 'Settlement Gateway', 'HR & Payroll Console'];
        $roles = ['Super Admin', 'GL Approver L3', 'BigQuery Data Viewer', 'Settlement Operator', 'Card Ops Manager', 'Read-Only Analyst'];
        $decisions = ['Certified', 'Certified', 'Pending', 'Role Downgraded', 'Revoked'];
        $rows = [];

        for ($i = 1; $i <= 45; $i++) {
            $name = $names[($i - 1) % count($names)];
            $slug = strtolower(str_replace(' ', '.', $name));
            $decision = $decisions[mt_rand(0, count($decisions) - 1)];
            $role = $roles[mt_rand(0, count($roles) - 1)];
            $privileged = in_array($role, ['Super Admin', 'GL Approver L3', 'Card Ops Manager'], true);
            $due = $this->anchor->addDays(mt_rand(-10, 25));

            $rows[] = [
                'review_id' => sprintf('ACR-2026-%03d', $i),
                'campaign_quarter' => $i <= 30 ? '2026-Q4' : '2026-Q3',
                'user_name' => $name,
                'user_email' => "{$slug}@moniepoint.com",
                'department' => $depts[mt_rand(0, count($depts) - 1)],
                'system_name' => $systems[mt_rand(0, count($systems) - 1)],
                'system_role' => $role,
                'privileged_access' => $privileged,
                'reviewer_name' => $i % 2 === 0 ? 'Amina Adeyemi' : 'Daniel Okafor',
                'decision' => $decision,
                'due_date' => $due->format('Y-m-d'),
                'reviewed_at' => $decision === 'Pending' ? '' : $this->anchor->subDays(mt_rand(1, 14))->format('Y-m-d'),
                'notes' => match ($decision) {
                    'Revoked' => 'Role removed following department transfer.',
                    'Role Downgraded' => 'Reduced from write privileges to read-only viewer.',
                    'Certified' => 'Least-privilege access confirmed by line manager.',
                    default => 'Awaiting quarterly manager attestation.',
                },
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function dataGovernanceCatalog(string $dataset): array
    {
        $assets = [
            ['public_transactions', 'VIEW', 'Core Ledger', 'Data Engineering Lead', 'Confidential PII', 2555, true, 'Compliant'],
            ['fee_leakage_exceptions', 'VIEW', 'Revenue Assurance', 'Revenue Assurance Lead', 'Confidential PII', 2555, true, 'Compliant'],
            ['fee_overcharge_exceptions', 'TABLE', 'Revenue Assurance', 'Revenue Assurance Lead', 'Confidential PII', 2555, true, 'Compliant'],
            ['revenue_summary_monthly', 'VIEW', 'Revenue Assurance', 'Finance Analytics', 'Internal Financial', 2555, false, 'Compliant'],
            ['revenue_recoveries', 'TABLE', 'Revenue Assurance', 'Treasury Control', 'Confidential PII', 1825, true, 'Compliant'],
            ['fraud_alerts', 'VIEW', 'Fraud & AML', 'Head of Financial Crime', 'Restricted Compliance', 2555, true, 'Compliant'],
            ['fraud_risk_scores', 'VIEW', 'Fraud & AML', 'Head of Financial Crime', 'Restricted Compliance', 2555, true, 'Compliant'],
            ['reconciliation_aging', 'VIEW', 'Reconciliation', 'Settlement Ops Lead', 'Internal Financial', 1825, true, 'Compliant'],
            ['partner_settlement_differences', 'TABLE', 'Reconciliation', 'Settlement Ops Lead', 'Internal Financial', 1825, false, 'Compliant'],
            ['fee_reconciliation_summary', 'VIEW', 'Reconciliation', 'Finance Control', 'Internal Financial', 1825, false, 'Compliant'],
            ['kyc_limit_breaches', 'VIEW', 'Compliance & KYC', 'Chief Compliance Officer', 'Restricted Compliance', 2555, true, 'Compliant'],
            ['gl_doa_exceptions', 'TABLE', 'Compliance & KYC', 'Financial Controller', 'Restricted Compliance', 2555, true, 'Compliant'],
            ['card_lifecycle_audit', 'TABLE', 'Compliance & KYC', 'Card Operations Lead', 'Confidential PII', 1825, true, 'Review Due'],
            ['card_usage_exceptions', 'TABLE', 'Compliance & KYC', 'Card Operations Lead', 'Restricted Compliance', 1825, true, 'Compliant'],
            ['channel_uptime_incidents', 'TABLE', 'Operational Performance', 'SRE Platform Lead', 'Operational', 1095, false, 'Compliant'],
            ['channel_failure_rates', 'VIEW', 'Operational Performance', 'SRE Platform Lead', 'Operational', 1095, false, 'Compliant'],
            ['channel_processing_delays', 'TABLE', 'Operational Performance', 'Payments Infra Lead', 'Operational', 1095, false, 'Compliant'],
            ['cost_to_serve_analysis', 'TABLE', 'Operational Performance', 'FP&A Lead', 'Internal Financial', 1825, false, 'Compliant'],
            ['financial_regulatory_ratios', 'TABLE', 'Operational Performance', 'Chief Risk Officer', 'Restricted Compliance', 3650, false, 'Compliant'],
            ['data_freshness_monitor', 'VIEW', 'Operational Performance', 'Data Platform SRE', 'Operational', 365, false, 'Compliant'],
            ['geography_currency_summary', 'VIEW', 'Customer & Geography', 'Global Growth Analytics', 'Internal Financial', 1825, false, 'Compliant'],
            ['customer_behaviour_concentration', 'VIEW', 'Customer & Geography', 'Risk Analytics', 'Confidential PII', 1825, true, 'Compliant'],
            ['audit_findings_register', 'TABLE', 'Audit & Remediation', 'Chief Audit Office', 'Restricted Compliance', 3650, false, 'Compliant'],
            ['audit_control_scripts', 'TABLE', 'Audit & Remediation', 'Continuous Audit Lead', 'Internal Financial', 2555, false, 'Compliant'],
            ['access_reviews', 'TABLE', 'Audit & Remediation', 'IAM Governance Lead', 'Confidential PII', 2555, true, 'Review Due'],
            ['hr_payroll_review', 'TABLE', 'Audit & Remediation', 'People Audit Lead', 'Confidential PII', 2555, true, 'Compliant'],
            ['risk_audit_plans', 'TABLE', 'Audit & Remediation', 'Chief Audit Office', 'Restricted Compliance', 2555, false, 'Compliant'],
            ['data_governance_catalog', 'TABLE', 'Audit & Remediation', 'Data Protection Officer', 'Internal Financial', 2555, false, 'Compliant'],
        ];

        $rows = [];
        foreach ($assets as $idx => $a) {
            $rows[] = [
                'asset_id' => sprintf('GOV-%03d', $idx + 1),
                'dataset_name' => $dataset,
                'table_name' => $a[0],
                'asset_type' => $a[1],
                'domain' => $a[2],
                'data_owner' => $a[3],
                'pii_classification' => $a[4],
                'retention_days' => $a[5],
                'masking_enforced' => $a[6],
                'last_attested_at' => $this->anchor->subDays($a[7] === 'Review Due' ? 110 : mt_rand(5, 65))->format('Y-m-d'),
                'compliance_status' => $a[7],
            ];
        }

        return $rows;
    }
}
