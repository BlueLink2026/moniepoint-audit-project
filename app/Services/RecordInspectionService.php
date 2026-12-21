<?php

namespace App\Services;

use App\Models\AuditTrailEvent;
use App\Models\RiskAuditPlan;
use App\Support\CurrencyConverter;
use App\Support\EcommerceChannelMapper;
use App\Support\PiiMasker;
use Throwable;

class RecordInspectionService
{
    public function __construct(
        private readonly BigQueryService $bigQuery,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $pii,
    ) {}

    /**
     * Fetch rich, live BigQuery record details and supporting evidence for any clicked table row.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function inspect(string $type, string $id, array $context = []): array
    {
        return match ($type) {
            'customer' => $this->inspectCustomer($id),
            'transaction', 'fee_leakage', 'recon', 'fraud', 'risk_score', 'kyc' => $this->inspectTransaction($id, $type, $context),
            'finding' => $this->inspectFinding($id),
            'control_script' => $this->inspectControlScript($id),
            'overcharge' => $this->inspectOvercharge($id),
            'recovery' => $this->inspectRecovery($id),
            'difference' => $this->inspectDifference($id),
            'card' => $this->inspectCard($id),
            'card_exception' => $this->inspectCardException($id),
            'gl_doa' => $this->inspectGlDoa($id),
            'uptime' => $this->inspectUptime($id),
            'delay' => $this->inspectDelay($id),
            'payroll' => $this->inspectPayroll($id),
            'access_review' => $this->inspectAccessReview($id),
            'governance' => $this->inspectGovernance($id),
            'freshness' => $this->inspectFreshness($id),
            'revenue_period' => $this->inspectRevenuePeriod($context),
            'failure_cohort' => $this->inspectFailureCohort($context),
            'fee_recon_corridor' => $this->inspectFeeReconCorridor($context),
            'currency_corridor' => $this->inspectCurrencyCorridor($context),
            'state_transactions' => $this->inspectStateTransactions($context),
            'cost_corridor' => $this->inspectCostCorridor($context),
            'ratio_period' => $this->inspectRatioPeriod($context),
            'trend_period' => $this->inspectTrendPeriod($context),
            'audit_plan' => $this->inspectAuditPlan($id),
            'audit_trail' => $this->inspectAuditTrail($id),
            default => $this->emptyResponse('Record Details', $id),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectCustomer(string $customerId): array
    {
        $maskedId = $this->pii->maskIdentifier($customerId);

        if (! $this->bigQuery->isLiveBigQueryConfigured()) {
            return $this->fallbackInspection('Customer Profile', $maskedId, [
                'Customer Reference' => $maskedId,
                'Data Source' => 'Audit Ledger',
            ]);
        }

        $txns = $this->runParameterized(
            'SELECT transaction_id, transaction_date, transaction_timestamp, customer_segment, kyc_tier, kyc_status, country, state, channel, product, currency, amount_original, amount_usd, expected_fee_usd, actual_fee_usd, has_valid_concession, status, settlement_status, settlement_partner, days_unreconciled, is_fraud_flagged, fraud_reason FROM '.$this->bigQuery->qualifiedTable('unified_transactions').' WHERE customer_id = @cid ORDER BY transaction_timestamp DESC LIMIT 30',
            ['cid' => $customerId],
        );

        $cards = $this->runSafeParameterized(
            'SELECT card_token, masked_pan, card_scheme, card_type, expiry_date, card_status, txns_after_expiry FROM '.$this->bigQuery->qualifiedTable('card_lifecycle_audit').' WHERE customer_id = @cid LIMIT 10',
            ['cid' => $customerId],
        );

        $first = $txns[0] ?? [];
        $totalVol = array_sum(array_map(fn (array $t): float => (float) ($t['amount_usd'] ?? 0), $txns));
        $totalExpected = array_sum(array_map(fn (array $t): float => (float) ($t['expected_fee_usd'] ?? 0), $txns));
        $totalActual = array_sum(array_map(fn (array $t): float => (float) ($t['actual_fee_usd'] ?? 0), $txns));
        $failedCount = count(array_filter($txns, fn (array $t): bool => (string) ($t['status'] ?? '') === 'Failed'));
        $unreconCount = count(array_filter($txns, fn (array $t): bool => (string) ($t['settlement_status'] ?? '') === 'Unreconciled'));
        $fraudCount = count(array_filter($txns, fn (array $t): bool => filter_var($t['is_fraud_flagged'] ?? false, FILTER_VALIDATE_BOOL)));
        $txnCount = count($txns);
        $avgTicket = $txnCount > 0 ? $totalVol / $txnCount : 0.0;
        $failRate = $txnCount > 0 ? round(($failedCount / $txnCount) * 100, 1) : 0.0;

        $channels = [];
        $products = [];
        foreach ($txns as $t) {
            $ch = (string) ($t['channel'] ?? '');
            $pr = (string) ($t['product'] ?? '');
            if ($ch !== '') {
                $channels[$ch] = ($channels[$ch] ?? 0) + 1;
            }
            if ($pr !== '') {
                $products[$pr] = ($products[$pr] ?? 0) + 1;
            }
        }
        arsort($channels);
        arsort($products);

        $relatedRows = array_map(fn (array $t): array => [
            'cells' => [
                (string) ($t['transaction_date'] ?? ''),
                (string) ($t['transaction_id'] ?? ''),
                (string) ($t['channel'] ?? ''),
                (string) ($t['product'] ?? ''),
                $this->currency->format((float) ($t['amount_usd'] ?? 0)),
                $this->currency->format((float) ($t['actual_fee_usd'] ?? 0)),
                (string) ($t['status'] ?? ''),
                (string) ($t['settlement_partner'] ?? ''),
            ],
            'inspect' => ['type' => 'transaction', 'id' => (string) ($t['transaction_id'] ?? '')],
        ], array_slice($txns, 0, 15));

        return [
            'category' => 'Customer Profile',
            'title' => $maskedId,
            'subtitle' => trim(sprintf('%s | %s, %s', (string) ($first['customer_segment'] ?? 'Customer'), (string) ($first['country'] ?? 'Global'), (string) ($first['state'] ?? '')), ' |,'),
            'badge' => $fraudCount > 0 ? ['label' => "{$fraudCount} Fraud Flagged", 'tone' => 'danger'] : ['label' => $this->humanizeKycStatus((string) ($first['kyc_status'] ?? 'Verified')), 'tone' => ($first['kyc_status'] ?? '') === 'Complete' ? 'success' : 'warning'],
            'kpis' => [
                ['label' => 'Transaction Volume', 'value' => $this->currency->format($totalVol, null, true)],
                ['label' => 'Total Transactions', 'value' => number_format($txnCount)],
                ['label' => 'Average Value', 'value' => $this->currency->format($avgTicket)],
                ['label' => 'Failure Rate', 'value' => number_format($failRate, 1).'%'],
            ],
            'details' => [
                'Customer Reference' => $maskedId,
                'Customer Segment' => (string) ($first['customer_segment'] ?? 'Not Recorded'),
                'Market & Region' => trim(((string) ($first['country'] ?? '')).' / '.((string) ($first['state'] ?? '')), ' /'),
                'KYC Verification Tier' => (string) ($first['kyc_tier'] ?? 'Not Recorded'),
                'Identity Document Status' => $this->humanizeKycStatus((string) ($first['kyc_status'] ?? 'Not Recorded')),
                'Primary Channel' => (string) (array_key_first($channels) ?? 'Not Recorded'),
                'Primary Product' => (string) (array_key_first($products) ?? 'Not Recorded'),
                'Expected Fees (Total)' => $this->currency->format($totalExpected),
                'Actual Fees Collected' => $this->currency->format($totalActual),
                'Fee Variance' => $this->currency->format($totalActual - $totalExpected),
                'Failed Transactions' => number_format($failedCount),
                'Unmatched Settlements' => number_format($unreconCount),
                'Fraud Indicators' => number_format($fraudCount),
                'Monitored Cards Linked' => number_format(count($cards)),
            ],
            'related' => [
                'title' => 'Customer Transaction History (Click any row to inspect)',
                'columns' => ['Date', 'Transaction Ref', 'Channel', 'Product', 'Amount', 'Fee Charged', 'Status', 'Clearing Partner'],
                'rows' => $relatedRows,
            ],
            'ai_prompt' => "Provide an audit risk summary for customer {$customerId} covering transaction patterns, fee shortfalls, KYC compliance, and fraud indicators.",
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function inspectTransaction(string $txnId, string $sourceType, array $context = []): array
    {
        if (! $this->bigQuery->isLiveBigQueryConfigured()) {
            return $this->fallbackInspection('Transaction Audit Detail', $txnId, [
                'Transaction Reference' => $txnId,
                'Review Context' => ucwords(str_replace('_', ' ', $sourceType)),
            ]);
        }

        $rows = $this->runParameterized(
            'SELECT * FROM '.$this->bigQuery->qualifiedTable('unified_transactions').' WHERE transaction_id = @tid LIMIT 1',
            ['tid' => $txnId],
        );

        $txn = $rows[0] ?? null;

        if ($txn === null) {
            return $this->emptyResponse('Transaction Record', $txnId);
        }

        $customerId = (string) ($txn['customer_id'] ?? '');
        $maskedCustomer = $this->pii->maskIdentifier($customerId);
        $expectedFee = (float) ($txn['expected_fee_usd'] ?? 0);
        $actualFee = (float) ($txn['actual_fee_usd'] ?? 0);
        $feeVariance = $actualFee - $expectedFee;
        $fraudFlagged = filter_var($txn['is_fraud_flagged'] ?? false, FILTER_VALIDATE_BOOL);
        $concession = filter_var($txn['has_valid_concession'] ?? false, FILTER_VALIDATE_BOOL);

        $siblingTxns = $customerId !== ''
            ? $this->runSafeParameterized(
                'SELECT transaction_id, transaction_date, channel, product, amount_usd, actual_fee_usd, status, settlement_status FROM '.$this->bigQuery->qualifiedTable('unified_transactions').' WHERE customer_id = @cid AND transaction_id != @tid ORDER BY transaction_timestamp DESC LIMIT 8',
                ['cid' => $customerId, 'tid' => $txnId],
            )
            : [];

        $relatedRows = array_map(fn (array $t): array => [
            'cells' => [
                (string) ($t['transaction_date'] ?? ''),
                (string) ($t['transaction_id'] ?? ''),
                (string) ($t['channel'] ?? ''),
                (string) ($t['product'] ?? ''),
                $this->currency->format((float) ($t['amount_usd'] ?? 0)),
                $this->currency->format((float) ($t['actual_fee_usd'] ?? 0)),
                (string) ($t['status'] ?? ''),
                (string) ($t['settlement_status'] ?? ''),
            ],
            'inspect' => ['type' => 'transaction', 'id' => (string) ($t['transaction_id'] ?? '')],
        ], $siblingTxns);

        $categoryLabel = match ($sourceType) {
            'fee_leakage' => 'Fee Undercharging Detail',
            'recon' => 'Unreconciled Payment Detail',
            'fraud', 'risk_score' => 'Suspicious Transaction Detail',
            'kyc' => 'KYC Compliance Breach Detail',
            default => 'Transaction Audit Record',
        };

        return [
            'category' => $categoryLabel,
            'title' => $txnId,
            'subtitle' => sprintf('%s | %s, %s | %s', (string) ($txn['transaction_date'] ?? ''), (string) ($txn['country'] ?? ''), (string) ($txn['state'] ?? ''), (string) ($txn['channel'] ?? '')),
            'badge' => $fraudFlagged
                ? ['label' => 'Fraud Flagged', 'tone' => 'danger']
                : ((string) ($txn['status'] ?? '') === 'Success' ? ['label' => 'Completed', 'tone' => 'success'] : ['label' => (string) ($txn['status'] ?? 'Review'), 'tone' => 'warning']),
            'pivot' => $customerId !== '' ? [
                'label' => "View Full Customer Profile ({$maskedCustomer})",
                'type' => 'customer',
                'id' => $customerId,
            ] : null,
            'kpis' => [
                ['label' => 'Transaction Value', 'value' => $this->currency->format((float) ($txn['amount_usd'] ?? 0))],
                ['label' => 'Expected Fee', 'value' => $this->currency->format($expectedFee)],
                ['label' => 'Actual Fee Charged', 'value' => $this->currency->format($actualFee)],
                ['label' => 'Days Unmatched', 'value' => number_format((int) ($txn['days_unreconciled'] ?? 0)).' days'],
            ],
            'details' => [
                'Transaction Reference' => $txnId,
                'Transaction Timestamp' => (string) ($txn['transaction_timestamp'] ?? $txn['transaction_date'] ?? ''),
                'Customer Reference' => $maskedCustomer,
                'Customer Segment' => (string) ($txn['customer_segment'] ?? ''),
                'Market & Region' => trim(((string) ($txn['country'] ?? '')).' / '.((string) ($txn['state'] ?? '')), ' /'),
                'Payment Channel' => (string) ($txn['channel'] ?? ''),
                'Product Line' => (string) ($txn['product'] ?? ''),
                'Original Amount' => number_format((float) ($txn['amount_original'] ?? 0), 2).' '.((string) ($txn['currency'] ?? '')),
                'FX Rate Applied' => number_format((float) ($txn['fx_rate_to_usd'] ?? 1), 6),
                'Fee Variance' => $this->currency->format($feeVariance),
                'Approved Fee Waiver' => $concession ? 'Yes (Valid Concession)' : 'No',
                'Transaction Status' => (string) ($txn['status'] ?? ''),
                'Settlement Status' => (string) ($txn['settlement_status'] ?? ''),
                'Clearing Partner' => (string) ($txn['settlement_partner'] ?? ''),
                'KYC Verification Tier' => (string) ($txn['kyc_tier'] ?? ''),
                'Identity Document Status' => $this->humanizeKycStatus((string) ($txn['kyc_status'] ?? '')),
                'Fraud Alert Triggered' => $fraudFlagged ? 'Yes' : 'No',
                'Fraud Indicator' => (string) ($txn['fraud_reason'] ?? 'None'),
            ],
            'related' => [
                'title' => "Other Recent Activity for Customer {$maskedCustomer}",
                'columns' => ['Date', 'Transaction Ref', 'Channel', 'Product', 'Amount', 'Fee Charged', 'Status', 'Settlement'],
                'rows' => $relatedRows,
            ],
            'ai_prompt' => "Investigate transaction {$txnId} and explain any fee variance, settlement delay, KYC breach, or fraud indicators.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectFinding(string $findingId): array
    {
        $row = $this->findRowById('audit_findings_register', 'finding_id', $findingId);
        if ($row === null) {
            return $this->emptyResponse('Audit Finding', $findingId);
        }

        $siblings = $this->bigQuery->isLiveBigQueryConfigured()
            ? $this->bigQuery->overlayRowOverrides(
                'audit_findings_register',
                $this->runSafeParameterized(
                    'SELECT finding_id, title, severity, owner, due_date, status, financial_impact_usd FROM '.$this->bigQuery->qualifiedTable('audit_findings_register').' WHERE domain = @dom AND finding_id != @fid ORDER BY financial_impact_usd DESC LIMIT 8',
                    ['dom' => (string) ($row['domain'] ?? ''), 'fid' => $findingId],
                ),
            )
            : [];

        $sev = (string) ($row['severity'] ?? 'Medium');

        return [
            'category' => 'Audit Finding Detail',
            'title' => $findingId,
            'subtitle' => (string) ($row['title'] ?? ''),
            'badge' => ['label' => $sev.' | '.((string) ($row['status'] ?? 'Open')), 'tone' => $sev === 'Critical' ? 'danger' : ($sev === 'High' ? 'warning' : 'info')],
            'kpis' => [
                ['label' => 'Financial Impact', 'value' => $this->currency->format((float) ($row['financial_impact_usd'] ?? 0))],
                ['label' => 'Severity', 'value' => $sev],
                ['label' => 'Due Date', 'value' => (string) ($row['due_date'] ?? 'Not Set')],
                ['label' => 'Status', 'value' => (string) ($row['status'] ?? 'Open')],
            ],
            'details' => [
                'Finding Reference' => $findingId,
                'Audit Area' => (string) ($row['domain'] ?? ''),
                'Market' => (string) ($row['country'] ?? ''),
                'Assigned Owner' => (string) ($row['owner'] ?? ''),
                'Date Identified' => (string) ($row['opened_date'] ?? ''),
                'Target Remediation Date' => (string) ($row['due_date'] ?? ''),
                'Past Due' => filter_var($row['is_overdue'] ?? false, FILTER_VALIDATE_BOOL) ? 'Yes' : 'No',
                'Date Closed' => (string) (($row['closed_date'] ?? '') ?: 'Open'),
                'Evidence Reference' => (string) (($row['evidence_ref'] ?? '') ?: 'Pending Upload'),
                'Independent Verifier' => (string) (($row['verified_by'] ?? '') ?: 'Pending Sign-Off'),
                'Remediation Notes' => (string) ($row['evidence_summary'] ?? 'No notes recorded'),
            ],
            'related' => [
                'title' => 'Related Findings in '.((string) ($row['domain'] ?? 'This Area')),
                'columns' => ['Finding Ref', 'Issue Summary', 'Severity', 'Owner', 'Due Date', 'Impact', 'Status'],
                'rows' => array_map(fn (array $s): array => [
                    'cells' => [
                        (string) ($s['finding_id'] ?? ''),
                        (string) ($s['title'] ?? ''),
                        (string) ($s['severity'] ?? ''),
                        (string) ($s['owner'] ?? ''),
                        (string) ($s['due_date'] ?? ''),
                        $this->currency->format((float) ($s['financial_impact_usd'] ?? 0)),
                        (string) ($s['status'] ?? ''),
                    ],
                    'inspect' => ['type' => 'finding', 'id' => (string) ($s['finding_id'] ?? '')],
                ], $siblings),
            ],
            'ai_prompt' => "Draft a remediation action plan and root-cause summary for audit finding {$findingId}: ".((string) ($row['title'] ?? '')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectControlScript(string $scriptId): array
    {
        $row = $this->findRowById('audit_control_scripts', 'script_id', $scriptId);
        if ($row === null) {
            return $this->emptyResponse('Automated Audit Control', $scriptId);
        }

        $status = (string) ($row['last_status'] ?? 'Fail');

        return [
            'category' => 'Automated Audit Control',
            'title' => (string) ($row['name'] ?? $scriptId),
            'subtitle' => $scriptId.' | '.((string) ($row['domain'] ?? '')),
            'badge' => ['label' => $status, 'tone' => $status === 'Pass' ? 'success' : ($status === 'Warning' ? 'warning' : 'danger')],
            'kpis' => [
                ['label' => 'Exceptions Flagged', 'value' => number_format((int) ($row['last_exception_count'] ?? 0))],
                ['label' => 'Test Frequency', 'value' => (string) ($row['schedule_cadence'] ?? 'Daily')],
                ['label' => 'Risk Rating', 'value' => (string) ($row['severity'] ?? 'High')],
                ['label' => 'Control Status', 'value' => $status],
            ],
            'details' => [
                'Control Reference' => $scriptId,
                'Audit Area' => (string) ($row['domain'] ?? ''),
                'Control Owner' => (string) ($row['owner'] ?? ''),
                'Testing Threshold' => (string) ($row['threshold_description'] ?? ''),
                'Last Executed' => (string) ($row['last_run_at'] ?? ''),
                'Active Monitoring' => filter_var($row['is_active'] ?? true, FILTER_VALIDATE_BOOL) ? 'Enabled' : 'Paused',
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Explain the audit exceptions detected by control {$scriptId} ({$row['name']}) and recommend corrective controls.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectOvercharge(string $overchargeId): array
    {
        $row = $this->findRowById('fee_overcharge_exceptions', 'overcharge_id', $overchargeId);
        if ($row === null) {
            return $this->emptyResponse('Overcharging Exception', $overchargeId);
        }

        $cid = (string) ($row['customer_id'] ?? '');
        $maskedCid = $this->pii->maskIdentifier($cid);

        return [
            'category' => 'Fee Overcharging Detail',
            'title' => $overchargeId,
            'subtitle' => sprintf('%s | %s / %s', (string) ($row['transaction_date'] ?? ''), (string) ($row['country'] ?? ''), (string) ($row['channel'] ?? '')),
            'badge' => ['label' => (string) ($row['refund_status'] ?? 'Pending Refund'), 'tone' => ($row['refund_status'] ?? '') === 'Refunded' ? 'success' : 'danger'],
            'pivot' => $cid !== '' ? ['label' => "Inspect Customer Profile ({$maskedCid})", 'type' => 'customer', 'id' => $cid] : null,
            'kpis' => [
                ['label' => 'Overcharged Amount', 'value' => $this->currency->format((float) ($row['overcharge_usd'] ?? 0))],
                ['label' => 'Contracted Fee', 'value' => $this->currency->format((float) ($row['expected_fee_usd'] ?? 0))],
                ['label' => 'Actual Charged', 'value' => $this->currency->format((float) ($row['actual_fee_usd'] ?? 0))],
                ['label' => 'Transaction Value', 'value' => $this->currency->format((float) ($row['amount_usd'] ?? 0))],
            ],
            'details' => [
                'Exception Reference' => $overchargeId,
                'Transaction Reference' => (string) ($row['transaction_id'] ?? ''),
                'Transaction Date' => (string) ($row['transaction_date'] ?? ''),
                'Customer Reference' => $maskedCid,
                'Customer Segment' => (string) ($row['customer_segment'] ?? ''),
                'Market & Channel' => ((string) ($row['country'] ?? '')).' / '.((string) ($row['channel'] ?? '')),
                'Billing Currency' => (string) ($row['currency'] ?? ''),
                'Root Cause' => (string) ($row['root_cause'] ?? ''),
                'Refund Status' => (string) ($row['refund_status'] ?? ''),
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Review fee overcharging exception {$overchargeId} caused by {$row['root_cause']} and check for similar billing errors.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectRecovery(string $recoveryId): array
    {
        $row = $this->findRowById('revenue_recoveries', 'recovery_id', $recoveryId);
        if ($row === null) {
            return $this->emptyResponse('Revenue Recovery Case', $recoveryId);
        }

        $cid = (string) ($row['customer_id'] ?? '');
        $maskedCid = $this->pii->maskIdentifier($cid);
        $shortfall = (float) ($row['shortfall_usd'] ?? 0);
        $recovered = (float) ($row['recovered_usd'] ?? 0);
        $outstanding = max(0.0, $shortfall - $recovered);

        return [
            'category' => 'Revenue Recovery Case',
            'title' => $recoveryId,
            'subtitle' => sprintf('%s | %s / %s', (string) ($row['identified_date'] ?? ''), (string) ($row['country'] ?? ''), (string) ($row['channel'] ?? '')),
            'badge' => ['label' => (string) ($row['recovery_status'] ?? 'Identified'), 'tone' => ($row['recovery_status'] ?? '') === 'Recovered' ? 'success' : 'warning'],
            'pivot' => $cid !== '' ? ['label' => "Inspect Customer Profile ({$maskedCid})", 'type' => 'customer', 'id' => $cid] : null,
            'kpis' => [
                ['label' => 'Identified Shortfall', 'value' => $this->currency->format($shortfall)],
                ['label' => 'Recovered to Date', 'value' => $this->currency->format($recovered)],
                ['label' => 'Outstanding Balance', 'value' => $this->currency->format($outstanding)],
                ['label' => 'Target Recovery Date', 'value' => (string) ($row['target_date'] ?? '')],
            ],
            'details' => [
                'Recovery Reference' => $recoveryId,
                'Original Transaction' => (string) ($row['transaction_id'] ?? ''),
                'Date Identified' => (string) ($row['identified_date'] ?? ''),
                'Customer Reference' => $maskedCid,
                'Market & Channel' => ((string) ($row['country'] ?? '')).' / '.((string) ($row['channel'] ?? '')),
                'Billing Currency' => (string) ($row['currency'] ?? ''),
                'Assigned Owner' => (string) ($row['owner'] ?? ''),
                'Current Stage' => (string) ($row['recovery_status'] ?? ''),
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Summarize recovery case {$recoveryId} owned by {$row['owner']} and suggest escalation steps.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectDifference(string $diffId): array
    {
        $row = $this->findRowById('partner_settlement_differences', 'diff_id', $diffId);
        if ($row === null) {
            return $this->emptyResponse('Settlement Difference', $diffId);
        }

        $partner = (string) ($row['settlement_partner'] ?? '');
        $relatedBreaks = $this->bigQuery->isLiveBigQueryConfigured() && $partner !== ''
            ? $this->runSafeParameterized(
                'SELECT transaction_id, transaction_date, country, channel, amount_usd, days_unreconciled FROM '.$this->bigQuery->qualifiedTable('reconciliation_aging').' WHERE settlement_partner = @p ORDER BY days_unreconciled DESC LIMIT 8',
                ['p' => $partner],
            )
            : [];

        $diff = (float) ($row['difference_usd'] ?? 0);

        return [
            'category' => 'Partner Settlement Difference',
            'title' => $diffId,
            'subtitle' => sprintf('Batch %s | %s', (string) ($row['batch_ref'] ?? ''), $partner),
            'badge' => ['label' => (string) ($row['status'] ?? 'Open'), 'tone' => ($row['status'] ?? '') === 'Resolved' ? 'success' : ($diff < 0 ? 'danger' : 'warning')],
            'kpis' => [
                ['label' => 'Internal Ledger', 'value' => $this->currency->format((float) ($row['ledger_amount_usd'] ?? 0))],
                ['label' => 'Partner Settled', 'value' => $this->currency->format((float) ($row['partner_settled_amount_usd'] ?? 0))],
                ['label' => 'Net Difference', 'value' => $this->currency->format($diff)],
                ['label' => 'Variance Type', 'value' => (string) ($row['variance_type'] ?? '')],
            ],
            'details' => [
                'Difference Reference' => $diffId,
                'Settlement Batch' => (string) ($row['batch_ref'] ?? ''),
                'Settlement Date' => (string) ($row['settlement_date'] ?? ''),
                'Clearing Partner' => $partner,
                'Market & Channel' => ((string) ($row['country'] ?? '')).' / '.((string) ($row['channel'] ?? '')),
                'Settlement Currency' => (string) ($row['currency'] ?? ''),
                'Dispute Status' => (string) ($row['status'] ?? ''),
            ],
            'related' => [
                'title' => "Aged Unmatched Items with {$partner}",
                'columns' => ['Date', 'Transaction Ref', 'Market', 'Channel', 'Amount', 'Days Unmatched'],
                'rows' => array_map(fn (array $b): array => [
                    'cells' => [
                        (string) ($b['transaction_date'] ?? ''),
                        (string) ($b['transaction_id'] ?? ''),
                        (string) ($b['country'] ?? ''),
                        (string) ($b['channel'] ?? ''),
                        $this->currency->format((float) ($b['amount_usd'] ?? 0)),
                        number_format((int) ($b['days_unreconciled'] ?? 0)).' days',
                    ],
                    'inspect' => ['type' => 'recon', 'id' => (string) ($b['transaction_id'] ?? '')],
                ], $relatedBreaks),
            ],
            'ai_prompt' => "Investigate settlement difference {$diffId} with {$partner} (batch {$row['batch_ref']}) and identify recurring variance drivers.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectCard(string $cardToken): array
    {
        $row = $this->findRowById('card_lifecycle_audit', 'card_token', $cardToken);
        if ($row === null) {
            return $this->emptyResponse('Card Lifecycle Record', $cardToken);
        }

        $cid = (string) ($row['customer_id'] ?? '');
        $maskedCid = $this->pii->maskIdentifier($cid);
        $exceptions = $this->bigQuery->isLiveBigQueryConfigured()
            ? $this->bigQuery->overlayRowOverrides(
                'card_usage_exceptions',
                $this->runSafeParameterized(
                    'SELECT exception_id, event_date, exception_type, amount_usd, attempt_count, severity, status FROM '.$this->bigQuery->qualifiedTable('card_usage_exceptions').' WHERE card_token = @ct ORDER BY event_date DESC LIMIT 10',
                    ['ct' => $cardToken],
                ),
            )
            : [];

        $after = (int) ($row['txns_after_expiry'] ?? 0);

        return [
            'category' => 'Card Lifecycle Audit',
            'title' => (string) ($row['masked_pan'] ?? $cardToken),
            'subtitle' => sprintf('%s | %s %s', $cardToken, (string) ($row['card_scheme'] ?? ''), (string) ($row['card_type'] ?? '')),
            'badge' => ['label' => (string) ($row['card_status'] ?? 'Active'), 'tone' => $after > 0 ? 'danger' : 'info'],
            'pivot' => $cid !== '' ? ['label' => "Inspect Cardholder Profile ({$maskedCid})", 'type' => 'customer', 'id' => $cid] : null,
            'kpis' => [
                ['label' => 'Expiry Date', 'value' => (string) ($row['expiry_date'] ?? '')],
                ['label' => 'Days to Expiry', 'value' => number_format((int) ($row['days_to_expiry'] ?? 0)).' days'],
                ['label' => 'Post-Expiry Activity', 'value' => number_format($after).' txns'],
                ['label' => 'Usage Exceptions', 'value' => number_format(count($exceptions))],
            ],
            'details' => [
                'Card Reference' => $cardToken,
                'Masked Card Number' => (string) ($row['masked_pan'] ?? ''),
                'Cardholder Reference' => $maskedCid,
                'Market' => (string) ($row['country'] ?? ''),
                'Card Scheme' => (string) ($row['card_scheme'] ?? ''),
                'Card Type' => (string) ($row['card_type'] ?? ''),
                'Issue Date' => (string) ($row['issue_date'] ?? ''),
                'Expiry Window' => (string) ($row['expiry_bucket'] ?? ''),
                'Lifecycle Status' => (string) ($row['card_status'] ?? ''),
            ],
            'related' => [
                'title' => 'Recorded Card Usage Exceptions',
                'columns' => ['Exception Ref', 'Date', 'Exception Type', 'Amount', 'Attempts', 'Severity', 'Status'],
                'rows' => array_map(fn (array $e): array => [
                    'cells' => [
                        (string) ($e['exception_id'] ?? ''),
                        (string) ($e['event_date'] ?? ''),
                        (string) ($e['exception_type'] ?? ''),
                        $this->currency->format((float) ($e['amount_usd'] ?? 0)),
                        number_format((int) ($e['attempt_count'] ?? 1)),
                        (string) ($e['severity'] ?? ''),
                        (string) ($e['status'] ?? ''),
                    ],
                    'inspect' => ['type' => 'card_exception', 'id' => (string) ($e['exception_id'] ?? '')],
                ], $exceptions),
            ],
            'ai_prompt' => "Audit card {$cardToken} for post-expiry authorizations and usage control breaches.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectCardException(string $exceptionId): array
    {
        $row = $this->findRowById('card_usage_exceptions', 'exception_id', $exceptionId);
        if ($row === null) {
            return $this->emptyResponse('Card Usage Exception', $exceptionId);
        }

        $cid = (string) ($row['customer_id'] ?? '');
        $maskedCid = $this->pii->maskIdentifier($cid);

        return [
            'category' => 'Card Usage Exception',
            'title' => $exceptionId,
            'subtitle' => sprintf('%s | %s', (string) ($row['exception_type'] ?? ''), (string) ($row['country'] ?? '')),
            'badge' => ['label' => ((string) ($row['severity'] ?? 'High')).' | '.((string) ($row['status'] ?? 'Open')), 'tone' => ($row['severity'] ?? '') === 'Critical' ? 'danger' : 'warning'],
            'pivot' => $cid !== '' ? ['label' => "Inspect Cardholder Profile ({$maskedCid})", 'type' => 'customer', 'id' => $cid] : null,
            'kpis' => [
                ['label' => 'Flagged Amount', 'value' => $this->currency->format((float) ($row['amount_usd'] ?? 0))],
                ['label' => 'Attempt Count', 'value' => number_format((int) ($row['attempt_count'] ?? 1))],
                ['label' => 'Severity', 'value' => (string) ($row['severity'] ?? '')],
                ['label' => 'Status', 'value' => (string) ($row['status'] ?? '')],
            ],
            'details' => [
                'Exception Reference' => $exceptionId,
                'Event Date' => (string) ($row['event_date'] ?? ''),
                'Card Reference' => (string) ($row['card_token'] ?? ''),
                'Masked Card Number' => (string) ($row['masked_pan'] ?? ''),
                'Cardholder Reference' => $maskedCid,
                'Card Scheme' => (string) ($row['card_scheme'] ?? ''),
                'Market & Currency' => ((string) ($row['country'] ?? '')).' / '.((string) ($row['currency'] ?? '')),
                'Control Exception Type' => (string) ($row['exception_type'] ?? ''),
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Assess card usage exception {$exceptionId} ({$row['exception_type']}) and recommend card blocking or customer outreach.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectGlDoa(string $exceptionId): array
    {
        $row = $this->findRowById('gl_doa_exceptions', 'exception_id', $exceptionId);
        if ($row === null) {
            return $this->emptyResponse('GL Policy Violation', $exceptionId);
        }

        $isSelf = filter_var($row['is_self_approved'] ?? false, FILTER_VALIDATE_BOOL);

        return [
            'category' => 'General Ledger & Approval Policy Violation',
            'title' => $exceptionId,
            'subtitle' => sprintf('Journal %s | %s', (string) ($row['journal_ref'] ?? ''), (string) ($row['gl_account'] ?? '')),
            'badge' => ['label' => $isSelf ? 'Self-Approved Breach' : (string) ($row['exception_type'] ?? 'Policy Breach'), 'tone' => $isSelf ? 'danger' : 'warning'],
            'kpis' => [
                ['label' => 'Journal Amount', 'value' => $this->currency->format((float) ($row['amount_usd'] ?? 0))],
                ['label' => 'Authorized Limit', 'value' => $this->currency->format((float) ($row['doa_limit_usd'] ?? 0))],
                ['label' => 'Excess Over Limit', 'value' => $this->currency->format((float) ($row['excess_amount_usd'] ?? 0))],
                ['label' => 'Severity', 'value' => (string) ($row['severity'] ?? 'High')],
            ],
            'details' => [
                'Exception Reference' => $exceptionId,
                'Posting Date' => (string) ($row['posting_date'] ?? ''),
                'Journal Reference' => (string) ($row['journal_ref'] ?? ''),
                'GL Account' => (string) ($row['gl_account'] ?? ''),
                'Market' => (string) ($row['country'] ?? ''),
                'Preparer' => $this->pii->maskName((string) ($row['preparer_name'] ?? '')),
                'Approver' => $this->pii->maskName((string) ($row['approver_name'] ?? '')),
                'Approval Authority Level' => (string) ($row['approver_level'] ?? ''),
                'Segregation of Duties Breach' => $isSelf ? 'Yes (Maker = Checker)' : 'No',
                'Violation Category' => (string) ($row['exception_type'] ?? ''),
                'Current Status' => (string) ($row['status'] ?? 'Open'),
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Review GL policy violation {$exceptionId} (Journal {$row['journal_ref']}) for maker-checker and Delegation of Authority compliance.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectUptime(string $incidentId): array
    {
        $row = $this->findRowById('channel_uptime_incidents', 'incident_id', $incidentId);
        if ($row === null) {
            return $this->emptyResponse('Channel Availability Incident', $incidentId);
        }

        $breached = filter_var($row['sla_breached'] ?? false, FILTER_VALIDATE_BOOL);

        return [
            'category' => 'Channel Availability Incident',
            'title' => $incidentId,
            'subtitle' => sprintf('%s | %s (%s)', (string) ($row['channel'] ?? ''), (string) ($row['country'] ?? ''), (string) ($row['incident_date'] ?? '')),
            'badge' => ['label' => $breached ? 'Service Target Breached' : 'Within Target', 'tone' => $breached ? 'danger' : 'success'],
            'kpis' => [
                ['label' => 'Availability', 'value' => number_format((float) ($row['uptime_pct'] ?? 0), 3).'%'],
                ['label' => 'Downtime Duration', 'value' => number_format((int) ($row['downtime_minutes'] ?? 0)).' mins'],
                ['label' => 'Resolution Time', 'value' => number_format((int) ($row['mttr_minutes'] ?? 0)).' mins'],
                ['label' => 'Revenue Impact', 'value' => $this->currency->format((float) ($row['revenue_impact_usd'] ?? 0))],
            ],
            'details' => [
                'Incident Reference' => $incidentId,
                'Incident Date' => (string) ($row['incident_date'] ?? ''),
                'Payment Channel' => (string) ($row['channel'] ?? ''),
                'Market' => (string) ($row['country'] ?? ''),
                'Target Availability' => number_format((float) ($row['sla_target_pct'] ?? 99.9), 2).'%',
                'Affected Transactions' => number_format((int) ($row['affected_transactions'] ?? 0)),
                'Severity' => (string) ($row['severity'] ?? ''),
                'Root Cause' => (string) ($row['root_cause'] ?? ''),
                'Current Status' => (string) ($row['status'] ?? ''),
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Assess operational risk and revenue impact for channel availability incident {$incidentId} on {$row['channel']}.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectDelay(string $delayId): array
    {
        $row = $this->findRowById('channel_processing_delays', 'delay_id', $delayId);
        if ($row === null) {
            return $this->emptyResponse('Processing Delay Event', $delayId);
        }

        $breached = filter_var($row['sla_breached'] ?? false, FILTER_VALIDATE_BOOL);
        $avgSec = round(((int) ($row['avg_latency_ms'] ?? 0)) / 1000, 2);
        $p95Sec = round(((int) ($row['p95_latency_ms'] ?? 0)) / 1000, 2);
        $targetSec = round(((int) ($row['sla_threshold_ms'] ?? 0)) / 1000, 2);

        return [
            'category' => 'Processing Delay Detail',
            'title' => $delayId,
            'subtitle' => sprintf('%s | %s (%s)', (string) ($row['channel'] ?? ''), (string) ($row['country'] ?? ''), (string) ($row['event_date'] ?? '')),
            'badge' => ['label' => $breached ? 'Target Exceeded' : 'Within Target', 'tone' => $breached ? 'danger' : 'success'],
            'kpis' => [
                ['label' => 'Average Response', 'value' => "{$avgSec}s"],
                ['label' => 'Peak Response (95th)', 'value' => "{$p95Sec}s"],
                ['label' => 'Service Target', 'value' => "{$targetSec}s"],
                ['label' => 'Delayed Transactions', 'value' => number_format((int) ($row['txn_count_delayed'] ?? 0))],
            ],
            'details' => [
                'Event Reference' => $delayId,
                'Event Date' => (string) ($row['event_date'] ?? ''),
                'Market' => (string) ($row['country'] ?? ''),
                'Payment Channel' => (string) ($row['channel'] ?? ''),
                'Clearing Partner' => (string) ($row['settlement_partner'] ?? ''),
                'Primary Bottleneck' => (string) ($row['delay_reason'] ?? ''),
                'Investigation Status' => (string) ($row['status'] ?? ''),
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Review processing delay {$delayId} on {$row['channel']} via {$row['settlement_partner']} caused by {$row['delay_reason']}.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectPayroll(string $reviewId): array
    {
        $row = $this->findRowById('hr_payroll_review', 'review_id', $reviewId);
        if ($row === null) {
            return $this->emptyResponse('Payroll & People Review', $reviewId);
        }

        return [
            'category' => 'People & Payroll Audit Detail',
            'title' => $reviewId,
            'subtitle' => sprintf('%s | %s (%s)', (string) ($row['department'] ?? ''), (string) ($row['country'] ?? ''), (string) ($row['review_month'] ?? '')),
            'badge' => ['label' => (string) ($row['exception_category'] ?? 'Reviewed'), 'tone' => ($row['severity'] ?? '') === 'Critical' ? 'danger' : 'warning'],
            'kpis' => [
                ['label' => 'Current Base Salary', 'value' => $this->currency->format((float) ($row['base_salary_usd'] ?? 0))],
                ['label' => 'Prior Base Salary', 'value' => $this->currency->format((float) ($row['prev_salary_usd'] ?? 0))],
                ['label' => 'Salary Variance', 'value' => number_format((float) ($row['salary_variance_pct'] ?? 0), 1).'%'],
                ['label' => 'Compliance Training', 'value' => number_format((float) ($row['training_completion_pct'] ?? 0), 0).'%'],
            ],
            'details' => [
                'Review Reference' => $reviewId,
                'Employee Reference' => $this->pii->maskIdentifier((string) ($row['employee_id'] ?? '')),
                'Employee Name' => $this->pii->maskName((string) ($row['employee_name'] ?? '')),
                'Work Email' => $this->pii->maskEmail((string) ($row['employee_email'] ?? '')),
                'Department & Grade' => ((string) ($row['department'] ?? '')).' / '.((string) ($row['job_grade'] ?? '')),
                'Market' => (string) ($row['country'] ?? ''),
                'Exception Category' => (string) ($row['exception_category'] ?? ''),
                'Ghost Worker Indicator' => filter_var($row['ghost_worker_flag'] ?? false, FILTER_VALIDATE_BOOL) ? 'Flagged' : 'Clear',
                'Unapproved Salary Spike' => filter_var($row['unauthorized_spike_flag'] ?? false, FILTER_VALIDATE_BOOL) ? 'Flagged' : 'Clear',
                'Training Overdue' => filter_var($row['training_overdue_flag'] ?? false, FILTER_VALIDATE_BOOL) ? ((int) ($row['days_overdue'] ?? 0)).' days overdue' : 'Current',
                'Case Status' => (string) ($row['status'] ?? ''),
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Review payroll audit record {$reviewId} flagged under {$row['exception_category']} and suggest forensic HR checks.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectAccessReview(string $reviewId): array
    {
        $row = $this->findRowById('access_reviews', 'review_id', $reviewId);
        if ($row === null) {
            return $this->emptyResponse('Access Review Record', $reviewId);
        }

        $priv = filter_var($row['privileged_access'] ?? false, FILTER_VALIDATE_BOOL);

        return [
            'category' => 'User Access Review Detail',
            'title' => $reviewId,
            'subtitle' => sprintf('%s | %s', (string) ($row['system_name'] ?? ''), (string) ($row['system_role'] ?? '')),
            'badge' => ['label' => (string) ($row['decision'] ?? 'Pending'), 'tone' => ($row['decision'] ?? '') === 'Certified' ? 'success' : (($row['decision'] ?? '') === 'Revoked' ? 'danger' : 'warning')],
            'kpis' => [
                ['label' => 'Access Level', 'value' => $priv ? 'Privileged' : 'Standard'],
                ['label' => 'Review Cycle', 'value' => (string) ($row['campaign_quarter'] ?? '')],
                ['label' => 'Due Date', 'value' => (string) ($row['due_date'] ?? '')],
                ['label' => 'Decision', 'value' => (string) ($row['decision'] ?? 'Pending')],
            ],
            'details' => [
                'Review Reference' => $reviewId,
                'User Name' => $this->pii->maskName((string) ($row['user_name'] ?? '')),
                'User Email' => $this->pii->maskEmail((string) ($row['user_email'] ?? '')),
                'Department' => (string) ($row['department'] ?? ''),
                'System / Application' => (string) ($row['system_name'] ?? ''),
                'Assigned Role' => (string) ($row['system_role'] ?? ''),
                'Certifying Reviewer' => (string) ($row['reviewer_name'] ?? ''),
                'Date Reviewed' => (string) (($row['reviewed_at'] ?? '') ?: 'Pending'),
                'Review Notes' => (string) ($row['notes'] ?? ''),
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Evaluate least-privilege compliance for access review {$reviewId} ({$row['system_name']} - {$row['system_role']}).",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectGovernance(string $assetId): array
    {
        $row = $this->findRowById('data_governance_catalog', 'asset_id', $assetId);
        if ($row === null) {
            return $this->emptyResponse('Data Governance Asset', $assetId);
        }

        $tableName = (string) ($row['table_name'] ?? '');
        $freshness = $tableName !== '' ? $this->findRowById('data_freshness_monitor', 'table_name', $tableName) : null;

        return [
            'category' => 'Data Governance Profile',
            'title' => $this->humanizeTableName($tableName),
            'subtitle' => sprintf('%s | %s', (string) ($row['domain'] ?? ''), (string) ($row['data_owner'] ?? '')),
            'badge' => ['label' => (string) ($row['compliance_status'] ?? 'Compliant'), 'tone' => ($row['compliance_status'] ?? '') === 'Compliant' ? 'success' : 'warning'],
            'kpis' => [
                ['label' => 'Retention Policy', 'value' => number_format((int) ($row['retention_days'] ?? 0)).' days'],
                ['label' => 'Privacy Protection', 'value' => filter_var($row['masking_enforced'] ?? false, FILTER_VALIDATE_BOOL) ? 'Masking Active' : 'Standard'],
                ['label' => 'Stored Records', 'value' => $freshness ? number_format((int) ($freshness['row_count'] ?? 0)) : 'Live View'],
                ['label' => 'Last Attested', 'value' => (string) ($row['last_attested_at'] ?? '')],
            ],
            'details' => [
                'Catalog Reference' => $assetId,
                'Audit Domain' => (string) ($row['domain'] ?? ''),
                'Accountable Data Owner' => (string) ($row['data_owner'] ?? ''),
                'Sensitivity Classification' => (string) ($row['pii_classification'] ?? ''),
                'Source Type' => (string) ($row['asset_type'] ?? ''),
                'Technical Identifier' => $tableName,
                'Compliance Status' => (string) ($row['compliance_status'] ?? ''),
                'Last Updated' => $freshness ? (string) ($freshness['last_modified_at'] ?? 'Live') : 'Live',
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Review data retention, privacy masking, and governance controls for {$tableName}.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectFreshness(string $tableName): array
    {
        $row = $this->findRowById('data_freshness_monitor', 'table_name', $tableName);
        if ($row === null) {
            return $this->emptyResponse('Data Source Freshness', $tableName);
        }

        $gov = $this->findRowById('data_governance_catalog', 'table_name', $tableName);

        return [
            'category' => 'Data Source Health',
            'title' => $this->humanizeTableName($tableName),
            'subtitle' => $gov ? ((string) ($gov['domain'] ?? '')).' | Owner: '.((string) ($gov['data_owner'] ?? '')) : 'Continuous Audit Warehouse',
            'badge' => ['label' => (string) ($row['freshness_status'] ?? 'Fresh'), 'tone' => ($row['freshness_status'] ?? '') === 'Fresh' ? 'success' : 'warning'],
            'kpis' => [
                ['label' => 'Record Count', 'value' => number_format((int) ($row['row_count'] ?? 0))],
                ['label' => 'Storage Footprint', 'value' => number_format((float) ($row['size_mb'] ?? 0), 2).' MB'],
                ['label' => 'Hours Since Update', 'value' => number_format((float) ($row['hours_since_update'] ?? 0), 1).' hrs'],
                ['label' => 'Freshness Status', 'value' => (string) ($row['freshness_status'] ?? 'Fresh')],
            ],
            'details' => [
                'Data Source' => $this->humanizeTableName($tableName),
                'Technical Identifier' => $tableName,
                'Asset Type' => (string) ($row['table_type'] ?? 'TABLE'),
                'Last Refresh Time' => (string) ($row['last_modified_at'] ?? ''),
                'Accountable Owner' => $gov ? (string) ($gov['data_owner'] ?? 'Data Governance') : 'Data Governance',
                'Sensitivity Classification' => $gov ? (string) ($gov['pii_classification'] ?? 'Internal Financial') : 'Internal Financial',
                'Retention Period' => $gov ? number_format((int) ($gov['retention_days'] ?? 1825)).' days' : 'Standard Policy',
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Check data completeness and recent row activity for {$tableName}.",
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function inspectRevenuePeriod(array $context): array
    {
        $period = (string) ($context['period_month'] ?? '');
        $country = (string) ($context['country'] ?? '');
        $channel = EcommerceChannelMapper::toDisplay((string) ($context['channel'] ?? ''));
        $rawChannels = EcommerceChannelMapper::toRawCandidates($channel);

        $txns = $this->bigQuery->isLiveBigQueryConfigured()
            ? $this->runSafeParameterized(
                "SELECT transaction_id, transaction_date, customer_id, product, amount_usd, expected_fee_usd, actual_fee_usd, has_valid_concession FROM ".$this->bigQuery->qualifiedTable('unified_transactions')." WHERE status = 'Success' AND SUBSTR(CAST(transaction_date AS STRING), 1, 7) = @pm AND country = @co AND channel IN UNNEST(@channels) ORDER BY (expected_fee_usd - actual_fee_usd) DESC, amount_usd DESC LIMIT 15",
                ['pm' => $period, 'co' => $country, 'channels' => $rawChannels],
            )
            : [];

        $exp = array_sum(array_map(fn (array $t): float => (float) ($t['expected_fee_usd'] ?? 0), $txns));
        $act = array_sum(array_map(fn (array $t): float => (float) ($t['actual_fee_usd'] ?? 0), $txns));

        return [
            'category' => 'Monthly Fee Revenue Sample',
            'title' => "{$country} / {$channel}",
            'subtitle' => "Accounting Period: {$period}",
            'badge' => ['label' => count($txns).' Supporting Transactions', 'tone' => 'info'],
            'kpis' => [
                ['label' => 'Period', 'value' => $period],
                ['label' => 'Sample Expected Fees', 'value' => $this->currency->format($exp)],
                ['label' => 'Sample Collected Fees', 'value' => $this->currency->format($act)],
                ['label' => 'Sample Shortfall', 'value' => $this->currency->format(max(0.0, $exp - $act))],
            ],
            'details' => [
                'Accounting Period' => $period,
                'Market' => $country,
                'Payment Channel' => $channel,
                'Audit Focus' => 'Highest fee variance and value transactions in this period',
            ],
            'related' => [
                'title' => 'Underlying Transactions (Click any row for full audit trail)',
                'columns' => ['Date', 'Transaction Ref', 'Customer', 'Product', 'Amount', 'Expected Fee', 'Actual Fee', 'Waiver'],
                'rows' => array_map(fn (array $t): array => [
                    'cells' => [
                        (string) ($t['transaction_date'] ?? ''),
                        (string) ($t['transaction_id'] ?? ''),
                        $this->pii->maskIdentifier((string) ($t['customer_id'] ?? '')),
                        (string) ($t['product'] ?? ''),
                        $this->currency->format((float) ($t['amount_usd'] ?? 0)),
                        $this->currency->format((float) ($t['expected_fee_usd'] ?? 0)),
                        $this->currency->format((float) ($t['actual_fee_usd'] ?? 0)),
                        filter_var($t['has_valid_concession'] ?? false, FILTER_VALIDATE_BOOL) ? 'Approved' : 'None',
                    ],
                    'inspect' => ['type' => 'transaction', 'id' => (string) ($t['transaction_id'] ?? '')],
                ], $txns),
            ],
            'ai_prompt' => "Analyze fee collection and undercharging for {$country} {$channel} during {$period}.",
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function inspectFailureCohort(array $context): array
    {
        $period = (string) ($context['period_month'] ?? '');
        $country = (string) ($context['country'] ?? '');
        $channel = EcommerceChannelMapper::toDisplay((string) ($context['channel'] ?? ''));
        $rawChannels = EcommerceChannelMapper::toRawCandidates($channel);
        $product = (string) ($context['product'] ?? '');

        $txns = $this->bigQuery->isLiveBigQueryConfigured()
            ? $this->runSafeParameterized(
                "SELECT transaction_id, transaction_date, customer_id, customer_segment, amount_usd, status, settlement_partner FROM ".$this->bigQuery->qualifiedTable('unified_transactions')." WHERE status IN ('Failed', 'Pending') AND SUBSTR(CAST(transaction_date AS STRING), 1, 7) = @pm AND country = @co AND channel IN UNNEST(@channels) ORDER BY amount_usd DESC LIMIT 15",
                ['pm' => $period, 'co' => $country, 'channels' => $rawChannels],
            )
            : [];

        $failedVol = array_sum(array_map(fn (array $t): float => (float) ($t['amount_usd'] ?? 0), $txns));

        return [
            'category' => 'Failed & Pending Transactions',
            'title' => "{$country} / {$channel}",
            'subtitle' => trim("Period {$period} | {$product}", ' |'),
            'badge' => ['label' => count($txns).' Exception Transactions', 'tone' => 'danger'],
            'kpis' => [
                ['label' => 'Period', 'value' => $period],
                ['label' => 'Failed / Pending Listed', 'value' => number_format(count($txns))],
                ['label' => 'Impacted Volume', 'value' => $this->currency->format($failedVol)],
                ['label' => 'Product', 'value' => $product ?: 'All Products'],
            ],
            'details' => [
                'Accounting Period' => $period,
                'Market' => $country,
                'Payment Channel' => $channel,
                'Product Line' => $product ?: 'All',
            ],
            'related' => [
                'title' => 'Affected Transactions (Click any row to inspect)',
                'columns' => ['Date', 'Transaction Ref', 'Customer', 'Segment', 'Amount', 'Status', 'Clearing Partner'],
                'rows' => array_map(fn (array $t): array => [
                    'cells' => [
                        (string) ($t['transaction_date'] ?? ''),
                        (string) ($t['transaction_id'] ?? ''),
                        $this->pii->maskIdentifier((string) ($t['customer_id'] ?? '')),
                        (string) ($t['customer_segment'] ?? ''),
                        $this->currency->format((float) ($t['amount_usd'] ?? 0)),
                        (string) ($t['status'] ?? ''),
                        (string) ($t['settlement_partner'] ?? ''),
                    ],
                    'inspect' => ['type' => 'transaction', 'id' => (string) ($t['transaction_id'] ?? '')],
                ], $txns),
            ],
            'ai_prompt' => "Investigate transaction failure drivers for {$country} {$channel} in {$period}.",
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function inspectFeeReconCorridor(array $context): array
    {
        $partner = (string) ($context['settlement_partner'] ?? '');
        $channel = EcommerceChannelMapper::toDisplay((string) ($context['channel'] ?? ''));
        $rawChannels = EcommerceChannelMapper::toRawCandidates($channel);
        $country = (string) ($context['country'] ?? '');

        $txns = $this->bigQuery->isLiveBigQueryConfigured()
            ? $this->runSafeParameterized(
                "SELECT transaction_id, transaction_date, customer_id, amount_usd, expected_fee_usd, actual_fee_usd, has_valid_concession FROM ".$this->bigQuery->qualifiedTable('unified_transactions')." WHERE status = 'Success' AND settlement_partner = @p AND channel IN UNNEST(@channels) AND country = @co AND ABS(expected_fee_usd - actual_fee_usd) > 0.01 ORDER BY ABS(expected_fee_usd - actual_fee_usd) DESC LIMIT 15",
                ['p' => $partner, 'channels' => $rawChannels, 'co' => $country],
            )
            : [];

        return [
            'category' => 'Partner Fee Variance Detail',
            'title' => "{$partner} / {$channel}",
            'subtitle' => "Market: {$country}",
            'badge' => ['label' => count($txns).' Fee Variance Transactions', 'tone' => 'warning'],
            'kpis' => [
                ['label' => 'Clearing Partner', 'value' => $partner],
                ['label' => 'Channel', 'value' => $channel],
                ['label' => 'Market', 'value' => $country],
                ['label' => 'Top Variance Items', 'value' => number_format(count($txns))],
            ],
            'details' => [
                'Clearing Partner' => $partner,
                'Payment Channel' => $channel,
                'Market' => $country,
                'Audit Scope' => 'Transactions where collected fee differs from contracted tariff',
            ],
            'related' => [
                'title' => 'Fee Variance Transactions (Click any row to inspect)',
                'columns' => ['Date', 'Transaction Ref', 'Customer', 'Amount', 'Expected Fee', 'Actual Fee', 'Approved Waiver'],
                'rows' => array_map(fn (array $t): array => [
                    'cells' => [
                        (string) ($t['transaction_date'] ?? ''),
                        (string) ($t['transaction_id'] ?? ''),
                        $this->pii->maskIdentifier((string) ($t['customer_id'] ?? '')),
                        $this->currency->format((float) ($t['amount_usd'] ?? 0)),
                        $this->currency->format((float) ($t['expected_fee_usd'] ?? 0)),
                        $this->currency->format((float) ($t['actual_fee_usd'] ?? 0)),
                        filter_var($t['has_valid_concession'] ?? false, FILTER_VALIDATE_BOOL) ? 'Yes' : 'No',
                    ],
                    'inspect' => ['type' => 'transaction', 'id' => (string) ($t['transaction_id'] ?? '')],
                ], $txns),
            ],
            'ai_prompt' => "Reconcile fee variances for {$partner} on {$channel} in {$country}.",
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function inspectCurrencyCorridor(array $context): array
    {
        $country = (string) ($context['country'] ?? '');
        $state = (string) ($context['state_region'] ?? '');
        $channel = EcommerceChannelMapper::toDisplay((string) ($context['channel'] ?? ''));
        $rawChannels = EcommerceChannelMapper::toRawCandidates($channel);
        $cur = (string) ($context['currency'] ?? '');

        $txns = $this->bigQuery->isLiveBigQueryConfigured()
            ? $this->runSafeParameterized(
                'SELECT transaction_id, transaction_date, customer_id, product, amount_original, currency, amount_usd, status FROM '.$this->bigQuery->qualifiedTable('unified_transactions').' WHERE country = @co AND channel IN UNNEST(@channels) ORDER BY amount_usd DESC LIMIT 15',
                ['co' => $country, 'channels' => $rawChannels],
            )
            : [];

        return [
            'category' => 'Market & Currency Corridor',
            'title' => trim("{$country} / {$state}", ' /'),
            'subtitle' => "{$channel} | Source Currency: {$cur}",
            'badge' => ['label' => $cur.' Corridor', 'tone' => 'info'],
            'kpis' => [
                ['label' => 'Market', 'value' => $country],
                ['label' => 'Region', 'value' => $state ?: 'National'],
                ['label' => 'Channel', 'value' => $channel],
                ['label' => 'Source Currency', 'value' => $cur],
            ],
            'details' => [
                'Market' => $country,
                'State / Region' => $state ?: 'National',
                'Payment Channel' => $channel,
                'Settlement Currency' => $cur,
            ],
            'related' => [
                'title' => 'Largest Transactions in This Corridor',
                'columns' => ['Date', 'Transaction Ref', 'Customer', 'Product', 'Original Amt', 'Converted Amt', 'Status'],
                'rows' => array_map(fn (array $t): array => [
                    'cells' => [
                        (string) ($t['transaction_date'] ?? ''),
                        (string) ($t['transaction_id'] ?? ''),
                        $this->pii->maskIdentifier((string) ($t['customer_id'] ?? '')),
                        (string) ($t['product'] ?? ''),
                        number_format((float) ($t['amount_original'] ?? 0), 2).' '.((string) ($t['currency'] ?? '')),
                        $this->currency->format((float) ($t['amount_usd'] ?? 0)),
                        (string) ($t['status'] ?? ''),
                    ],
                    'inspect' => ['type' => 'transaction', 'id' => (string) ($t['transaction_id'] ?? '')],
                ], $txns),
            ],
            'ai_prompt' => "Review payment volume and exception rates for {$country} ({$state}) on {$channel} in {$cur}.",
        ];
    }

    /**
     * Live paginated BigQuery transactions for a clicked State / Region on the Geo Map.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function inspectStateTransactions(array $context): array
    {
        $country = trim((string) ($context['country'] ?? ''));
        $state = trim((string) ($context['state_region'] ?? $context['state'] ?? ''));
        $page = max(1, (int) ($context['page'] ?? 1));
        $perPage = 20;
        $offset = ($page - 1) * $perPage;

        if (! $this->bigQuery->isLiveBigQueryConfigured()) {
            return $this->fallbackInspection('State / Region Transactions', trim("{$state}, {$country}", ', '), [
                'Market' => $country ?: 'Global',
                'State / Region' => $state ?: 'All Regions',
                'Page' => (string) $page,
            ]);
        }

        $summaryRows = $this->runSafeParameterized(
            "SELECT COUNT(*) AS total_txns, ROUND(SUM(amount_usd), 2) AS total_volume_usd, ROUND(AVG(amount_usd), 2) AS avg_ticket_usd, ROUND(SUM(expected_fee_usd), 2) AS expected_fees_usd, ROUND(SUM(actual_fee_usd), 2) AS actual_fees_usd, COUNTIF(status = 'Failed') AS failed_count, COUNTIF(settlement_status = 'Unreconciled') AS unreconciled_count, COUNTIF(is_fraud_flagged = TRUE) AS fraud_count, COUNT(DISTINCT customer_id) AS unique_customers, ANY_VALUE(currency) AS currency FROM ".$this->bigQuery->qualifiedTable('unified_transactions').' WHERE country = @co AND state = @st',
            ['co' => $country, 'st' => $state],
        );

        $summary = $summaryRows[0] ?? [];
        $totalTxns = (int) ($summary['total_txns'] ?? 0);
        $totalPages = max(1, (int) ceil($totalTxns / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
            $offset = ($page - 1) * $perPage;
        }

        $txns = $this->runSafeParameterized(
            'SELECT transaction_id, transaction_date, customer_id, customer_segment, channel, product, amount_usd, actual_fee_usd, status, settlement_status, is_fraud_flagged FROM '.$this->bigQuery->qualifiedTable('unified_transactions').' WHERE country = @co AND state = @st ORDER BY transaction_timestamp DESC LIMIT '.$perPage.' OFFSET '.$offset,
            ['co' => $country, 'st' => $state],
        );

        $failedCount = (int) ($summary['failed_count'] ?? 0);
        $failRate = $totalTxns > 0 ? round(($failedCount / $totalTxns) * 100, 2) : 0.0;
        $expFees = (float) ($summary['expected_fees_usd'] ?? 0);
        $actFees = (float) ($summary['actual_fees_usd'] ?? 0);
        $fraudCount = (int) ($summary['fraud_count'] ?? 0);
        $unreconCount = (int) ($summary['unreconciled_count'] ?? 0);

        return [
            'category' => 'State / Region Transaction Ledger',
            'title' => "{$state}, {$country}",
            'subtitle' => sprintf('%s active customers | Source Currency: %s', number_format((int) ($summary['unique_customers'] ?? 0)), (string) ($summary['currency'] ?? 'USD')),
            'badge' => $fraudCount > 0
                ? ['label' => "{$fraudCount} Fraud Flagged", 'tone' => 'danger']
                : ['label' => number_format($totalTxns).' Transactions', 'tone' => 'info'],
            'kpis' => [
                ['label' => 'Total Volume', 'value' => $this->currency->format((float) ($summary['total_volume_usd'] ?? 0), null, true)],
                ['label' => 'Transactions', 'value' => number_format($totalTxns)],
                ['label' => 'Average Value', 'value' => $this->currency->format((float) ($summary['avg_ticket_usd'] ?? 0))],
                ['label' => 'Failure Rate', 'value' => number_format($failRate, 2).'%'],
            ],
            'details' => [
                'Market' => $country,
                'State / Region' => $state,
                'Unique Customers' => number_format((int) ($summary['unique_customers'] ?? 0)),
                'Expected Fees (Total)' => $this->currency->format($expFees),
                'Actual Fees Collected' => $this->currency->format($actFees),
                'Fee Variance' => $this->currency->format($actFees - $expFees),
                'Failed Transactions' => number_format($failedCount),
                'Unmatched Settlements' => number_format($unreconCount),
                'Fraud-Flagged Transactions' => number_format($fraudCount),
            ],
            'related' => [
                'title' => "Transactions in {$state} (Page {$page} of {$totalPages} | Click any row for details)",
                'columns' => ['Date', 'Transaction Ref', 'Customer', 'Channel', 'Product', 'Amount', 'Fee Charged', 'Status'],
                'rows' => array_map(fn (array $t): array => [
                    'cells' => [
                        (string) ($t['transaction_date'] ?? ''),
                        (string) ($t['transaction_id'] ?? ''),
                        $this->pii->maskIdentifier((string) ($t['customer_id'] ?? '')),
                        (string) ($t['channel'] ?? ''),
                        (string) ($t['product'] ?? ''),
                        $this->currency->format((float) ($t['amount_usd'] ?? 0)),
                        $this->currency->format((float) ($t['actual_fee_usd'] ?? 0)),
                        (string) ($t['status'] ?? ''),
                    ],
                    'inspect' => ['type' => 'transaction', 'id' => (string) ($t['transaction_id'] ?? '')],
                ], $txns),
            ],
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $totalTxns,
                'total_pages' => $totalPages,
                'type' => 'state_transactions',
                'id' => $state,
                'context' => [
                    'country' => $country,
                    'state_region' => $state,
                ],
            ],
            'ai_prompt' => "Analyze transaction volume, failure rates, fee shortfalls, and fraud risk in {$state}, {$country}.",
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function inspectCostCorridor(array $context): array
    {
        $country = (string) ($context['country'] ?? '');
        $channel = EcommerceChannelMapper::toDisplay((string) ($context['channel'] ?? ''));
        $rawChannels = EcommerceChannelMapper::toRawCandidates($channel);

        $monthly = $this->bigQuery->isLiveBigQueryConfigured()
            ? $this->runSafeParameterized(
                'SELECT period_month, txn_count, gross_revenue_usd, processing_cost_usd, infra_cost_usd, total_cost_usd, net_margin_usd FROM '.$this->bigQuery->qualifiedTable('cost_to_serve_analysis').' WHERE country = @co AND channel IN UNNEST(@channels) ORDER BY period_month DESC LIMIT 12',
                ['co' => $country, 'channels' => $rawChannels],
            )
            : [];

        $rev = array_sum(array_map(fn (array $m): float => (float) ($m['gross_revenue_usd'] ?? 0), $monthly));
        $cost = array_sum(array_map(fn (array $m): float => (float) ($m['total_cost_usd'] ?? 0), $monthly));
        $margin = $rev - $cost;

        return [
            'category' => 'Corridor Unit Economics',
            'title' => "{$country} / {$channel}",
            'subtitle' => 'Monthly Cost-to-Serve Breakdown',
            'badge' => ['label' => $margin < 0 ? 'Loss-Making Corridor' : 'Profitable Corridor', 'tone' => $margin < 0 ? 'danger' : 'success'],
            'kpis' => [
                ['label' => 'Gross Revenue', 'value' => $this->currency->format($rev, null, true)],
                ['label' => 'Total Operating Cost', 'value' => $this->currency->format($cost, null, true)],
                ['label' => 'Net Margin', 'value' => $this->currency->format($margin, null, true)],
                ['label' => 'Margin %', 'value' => $rev > 0 ? number_format(($margin / $rev) * 100, 1).'%' : '0.0%'],
            ],
            'details' => [
                'Market' => $country,
                'Payment Channel' => $channel,
                'Periods Reviewed' => number_format(count($monthly)).' months',
                'Profitability Status' => $margin < 0 ? 'Negative Margin (Requires Tariff Review)' : 'Positive Margin',
            ],
            'related' => [
                'title' => 'Monthly Revenue vs. Cost Schedule',
                'columns' => ['Period', 'Transactions', 'Gross Revenue', 'Processing Cost', 'Platform Cost', 'Net Margin'],
                'rows' => array_map(fn (array $m): array => [
                    'cells' => [
                        (string) ($m['period_month'] ?? ''),
                        number_format((int) ($m['txn_count'] ?? 0)),
                        $this->currency->format((float) ($m['gross_revenue_usd'] ?? 0)),
                        $this->currency->format((float) ($m['processing_cost_usd'] ?? 0)),
                        $this->currency->format((float) ($m['infra_cost_usd'] ?? 0)),
                        $this->currency->format((float) ($m['net_margin_usd'] ?? 0)),
                    ],
                ], $monthly),
            ],
            'ai_prompt' => "Analyze cost-to-serve profitability drivers for {$country} {$channel}.",
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function inspectRatioPeriod(array $context): array
    {
        $period = (string) ($context['period_month'] ?? '');
        $entity = (string) ($context['entity_region'] ?? 'Global Consolidated');

        $rows = $this->bigQuery->isLiveBigQueryConfigured()
            ? $this->runSafeParameterized(
                'SELECT * FROM '.$this->bigQuery->qualifiedTable('financial_regulatory_ratios').' WHERE period_month = @pm ORDER BY entity_region ASC',
                ['pm' => $period],
            )
            : [];

        $current = collect($rows)->firstWhere('entity_region', $entity) ?? ($rows[0] ?? null);
        if (! is_array($current)) {
            return $this->emptyResponse('Prudential Ratio Period', $period);
        }

        $anyBreach = filter_var($current['any_breach'] ?? false, FILTER_VALIDATE_BOOL);

        return [
            'category' => 'Prudential Ratio Snapshot',
            'title' => "{$entity} ({$period})",
            'subtitle' => 'Regulatory Threshold Assessment',
            'badge' => ['label' => $anyBreach ? 'Threshold Breach' : 'Within Statutory Limits', 'tone' => $anyBreach ? 'danger' : 'success'],
            'kpis' => [
                ['label' => 'Capital Adequacy (CAR)', 'value' => number_format((float) ($current['car_pct'] ?? 0), 2).'%'],
                ['label' => 'Liquidity Ratio', 'value' => number_format((float) ($current['liquidity_ratio_pct'] ?? 0), 2).'%'],
                ['label' => 'Non-Performing Loans', 'value' => number_format((float) ($current['npl_ratio_pct'] ?? 0), 2).'%'],
                ['label' => 'Cost-to-Income', 'value' => number_format((float) ($current['cost_to_income_pct'] ?? 0), 2).'%'],
            ],
            'details' => [
                'Reporting Period' => $period,
                'Regulated Entity' => $entity,
                'Total Assets' => $this->currency->format((float) ($current['total_assets_usd'] ?? 0), null, true),
                'Regulatory Capital' => $this->currency->format((float) ($current['regulatory_capital_usd'] ?? 0), null, true),
                'CAR Floor' => number_format((float) ($current['car_threshold_pct'] ?? 15), 1).'%',
                'Liquidity Floor' => number_format((float) ($current['liquidity_threshold_pct'] ?? 30), 1).'%',
                'NPL Ceiling' => number_format((float) ($current['npl_threshold_pct'] ?? 5), 1).'%',
                'Cost-to-Income Ceiling' => number_format((float) ($current['cti_threshold_pct'] ?? 60), 1).'%',
            ],
            'related' => [
                'title' => "All Regulated Entities ({$period})",
                'columns' => ['Entity', 'CAR %', 'Liquidity %', 'NPL %', 'Cost-to-Income %', 'Compliance'],
                'rows' => array_map(fn (array $r): array => [
                    'cells' => [
                        (string) ($r['entity_region'] ?? ''),
                        number_format((float) ($r['car_pct'] ?? 0), 2).'%',
                        number_format((float) ($r['liquidity_ratio_pct'] ?? 0), 2).'%',
                        number_format((float) ($r['npl_ratio_pct'] ?? 0), 2).'%',
                        number_format((float) ($r['cost_to_income_pct'] ?? 0), 2).'%',
                        filter_var($r['any_breach'] ?? false, FILTER_VALIDATE_BOOL) ? 'Breach' : 'Compliant',
                    ],
                ], $rows),
            ],
            'ai_prompt' => "Explain prudential ratio movements for {$entity} in {$period} and highlight any statutory breaches.",
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function inspectTrendPeriod(array $context): array
    {
        $period = (string) ($context['period_month'] ?? '');
        $rows = $this->bigQuery->isLiveBigQueryConfigured()
            ? $this->runSafeParameterized(
                'SELECT country, channel, txn_count, gross_volume_usd, expected_revenue_usd, actual_revenue_usd, unauthorized_leakage_usd, capture_rate_pct FROM '.$this->bigQuery->qualifiedTable('revenue_summary_monthly').' WHERE period_month = @pm ORDER BY gross_volume_usd DESC LIMIT 15',
                ['pm' => $period],
            )
            : [];

        $vol = array_sum(array_map(fn (array $r): float => (float) ($r['gross_volume_usd'] ?? 0), $rows));
        $leak = array_sum(array_map(fn (array $r): float => (float) ($r['unauthorized_leakage_usd'] ?? 0), $rows));

        return [
            'category' => 'Monthly Performance Breakdown',
            'title' => "Period {$period}",
            'subtitle' => 'Market & Channel Contribution',
            'badge' => ['label' => count($rows).' Active Corridors', 'tone' => 'info'],
            'kpis' => [
                ['label' => 'Reporting Month', 'value' => $period],
                ['label' => 'Top Corridors Volume', 'value' => $this->currency->format($vol, null, true)],
                ['label' => 'Fee Leakage', 'value' => $this->currency->format($leak)],
                ['label' => 'Corridors Listed', 'value' => number_format(count($rows))],
            ],
            'details' => [
                'Reporting Month' => $period,
                'Audit Scope' => 'Top market and payment channel corridors by gross volume',
            ],
            'related' => [
                'title' => 'Market & Channel Breakdown (Click any row for underlying transactions)',
                'columns' => ['Market', 'Channel', 'Transactions', 'Gross Volume', 'Expected Fee', 'Actual Fee', 'Capture %'],
                'rows' => array_map(fn (array $r): array => [
                    'cells' => [
                        (string) ($r['country'] ?? ''),
                        (string) ($r['channel'] ?? ''),
                        number_format((int) ($r['txn_count'] ?? 0)),
                        $this->currency->format((float) ($r['gross_volume_usd'] ?? 0), null, true),
                        $this->currency->format((float) ($r['expected_revenue_usd'] ?? 0)),
                        $this->currency->format((float) ($r['actual_revenue_usd'] ?? 0)),
                        number_format((float) ($r['capture_rate_pct'] ?? 100), 1).'%',
                    ],
                    'inspect' => [
                        'type' => 'revenue_period',
                        'id' => $period,
                        'context' => [
                            'period_month' => $period,
                            'country' => (string) ($r['country'] ?? ''),
                            'channel' => (string) ($r['channel'] ?? ''),
                        ],
                    ],
                ], $rows),
            ],
            'ai_prompt' => "Summarize key financial, leakage, and failure rate shifts in {$period}.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectAuditPlan(string $planId): array
    {
        $plan = RiskAuditPlan::query()->find($planId);
        if (! $plan) {
            return $this->emptyResponse('Audit Plan Entry', $planId);
        }

        return [
            'category' => 'Risk-Based Audit Plan',
            'title' => (string) $plan->business_unit,
            'subtitle' => sprintf('%s | %s', (string) $plan->region, (string) $plan->audit_cycle),
            'badge' => ['label' => $plan->risk_rating.' Risk | '.$plan->cycle_status, 'tone' => $plan->risk_rating === 'High' ? 'danger' : 'info'],
            'kpis' => [
                ['label' => 'Inherent Risk Score', 'value' => number_format((int) $plan->inherent_risk_score).' / 100'],
                ['label' => 'Residual Risk Score', 'value' => number_format((int) $plan->residual_risk_score).' / 100'],
                ['label' => 'Open Findings', 'value' => number_format((int) $plan->open_findings)],
                ['label' => 'Target Deadline', 'value' => (string) ($plan->remediation_deadline ?: 'Not Set')],
            ],
            'details' => [
                'Plan Reference' => (string) $plan->plan_id,
                'Business Unit' => (string) $plan->business_unit,
                'Region' => (string) $plan->region,
                'Audit Cycle' => (string) $plan->audit_cycle,
                'Lead Auditor' => (string) $plan->assigned_auditor,
                'Cycle Status' => (string) $plan->cycle_status,
                'Scope Notes' => (string) ($plan->scope_notes ?: 'Standard continuous assurance scope'),
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Prepare an audit scoping checklist for {$plan->business_unit} ({$plan->audit_cycle}) in {$plan->region}.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectAuditTrail(string $eventId): array
    {
        $event = AuditTrailEvent::query()->find($eventId);
        if (! $event) {
            return $this->emptyResponse('Audit Trail Event', $eventId);
        }

        return [
            'category' => 'Audit Activity Log Record',
            'title' => (string) $event->action,
            'subtitle' => $event->occurred_at?->format('Y-m-d H:i:s').' UTC',
            'badge' => ['label' => (string) $event->category, 'tone' => 'info'],
            'kpis' => [
                ['label' => 'Actor', 'value' => (string) $event->user_name],
                ['label' => 'Role', 'value' => ucfirst((string) $event->user_role)],
                ['label' => 'Category', 'value' => (string) $event->category],
                ['label' => 'Target', 'value' => (string) ($event->target_resource ?: 'Platform')],
            ],
            'details' => [
                'Event Reference' => '#'.$event->id,
                'Timestamp (UTC)' => $event->occurred_at?->format('Y-m-d H:i:s') ?? '',
                'User Email' => $this->pii->maskEmail((string) $event->user_email),
                'IP Address' => (string) ($event->ip_address ?: 'Internal'),
                'Integrity Hash' => substr((string) $event->event_hash, 0, 24).'...',
                'Event Summary' => (string) ($event->metadata['summary'] ?? $event->action),
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Explain the compliance significance of audit trail event #{$event->id} ({$event->action}).",
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findRowById(string $table, string $idColumn, string $idValue): ?array
    {
        $result = $this->bigQuery->fetchTable($table, [$idColumn => $idValue], 1);

        return $result['rows'][0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<int, array<string, mixed>>
     */
    private function runParameterized(string $sql, array $params): array
    {
        $result = $this->bigQuery->query($sql, $params, 120);

        return $result['rows'];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<int, array<string, mixed>>
     */
    private function runSafeParameterized(string $sql, array $params): array
    {
        try {
            return $this->runParameterized($sql, $params);
        } catch (Throwable) {
            return [];
        }
    }

    private function humanizeKycStatus(string $status): string
    {
        return match ($status) {
            'Complete' => 'Verified',
            'Expired_Doc' => 'Expired Document',
            'Missing_ID' => 'Missing ID',
            'Sanctions_Review' => 'Sanctions Review',
            default => str_replace('_', ' ', $status),
        };
    }

    private function humanizeTableName(string $table): string
    {
        return ucwords(str_replace('_', ' ', $table));
    }

    /**
     * @param  array<string, string>  $details
     * @return array<string, mixed>
     */
    private function fallbackInspection(string $category, string $title, array $details): array
    {
        return [
            'category' => $category,
            'title' => $title,
            'subtitle' => 'Audit Record Summary',
            'badge' => ['label' => 'Audit Ledger', 'tone' => 'info'],
            'kpis' => [],
            'details' => $details,
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Provide audit details for {$title}.",
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyResponse(string $category, string $id): array
    {
        return [
            'category' => $category,
            'title' => $id ?: 'Record Details',
            'subtitle' => 'No matching live record found',
            'badge' => ['label' => 'Not Found', 'tone' => 'warning'],
            'kpis' => [],
            'details' => [
                'Reference' => $id ?: 'Unavailable',
                'Note' => 'This record could not be located in the current audit dataset.',
            ],
            'related' => ['title' => '', 'columns' => [], 'rows' => []],
            'ai_prompt' => "Search the audit warehouse for reference {$id}.",
        ];
    }
}
