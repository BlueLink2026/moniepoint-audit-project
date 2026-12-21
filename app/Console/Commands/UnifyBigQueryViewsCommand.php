<?php

namespace App\Console\Commands;

use App\Services\BigQueryService;
use Illuminate\Console\Command;

class UnifyBigQueryViewsCommand extends Command
{
    protected $signature = 'audit:unify-bigquery-views
        {--sanitize : Also drop confirmed unused legacy tables (legacy `transactions` and empty `bluelink_audit_exceptions_v1`)}';

    protected $description = 'Create the unified_transactions BigQuery view combining continuous__audit_transactions and public_transactions, repoint all derived audit views, and optionally sanitize unused legacy tables.';

    public function handle(BigQueryService $bigQuery): int
    {
        if (! $bigQuery->isLiveBigQueryConfigured()) {
            $this->error('Google BigQuery is not configured in .env.');

            return self::FAILURE;
        }

        $project = $bigQuery->projectId();
        $dataset = $bigQuery->dataset();
        $fq = fn (string $name): string => "`{$project}.{$dataset}.{$name}`";

        $this->info("Unifying BigQuery views in {$project}.{$dataset}...");

        // 1. Create canonical unified_transactions view combining live RedHotDealz + historical test data
        $unifiedSql = <<<SQL
            SELECT
                CAST(transaction_id AS STRING) AS transaction_id,
                CAST(transaction_date AS STRING) AS transaction_date,
                CAST(transaction_timestamp AS TIMESTAMP) AS transaction_timestamp,
                CAST(customer_id AS STRING) AS customer_id,
                CAST(customer_segment AS STRING) AS customer_segment,
                CAST(kyc_tier AS STRING) AS kyc_tier,
                CAST(kyc_status AS STRING) AS kyc_status,
                CAST(country AS STRING) AS country,
                CAST(state AS STRING) AS state,
                CAST(channel AS STRING) AS channel,
                CAST(product AS STRING) AS product,
                UPPER(CAST(currency AS STRING)) AS currency,
                ROUND(CAST(amount_original AS FLOAT64), 2) AS amount_original,
                CAST(fx_rate_to_usd AS FLOAT64) AS fx_rate_to_usd,
                ROUND(CAST(amount_usd AS FLOAT64), 2) AS amount_usd,
                ROUND(CAST(expected_fee_usd AS FLOAT64), 2) AS expected_fee_usd,
                ROUND(CAST(actual_fee_usd AS FLOAT64), 2) AS actual_fee_usd,
                CAST(has_valid_concession AS BOOL) AS has_valid_concession,
                CAST(status AS STRING) AS status,
                CAST(settlement_status AS STRING) AS settlement_status,
                CAST(settlement_partner AS STRING) AS settlement_partner,
                CAST(days_unreconciled AS INT64) AS days_unreconciled,
                CAST(is_fraud_flagged AS BOOL) AS is_fraud_flagged,
                CAST(fraud_reason AS STRING) AS fraud_reason,
                'historical_seed' AS data_source
            FROM {$fq('public_transactions')}

            UNION ALL

            SELECT
                CAST(txn_id AS STRING) AS transaction_id,
                CAST(business_date AS STRING) AS transaction_date,
                CAST(txn_at AS TIMESTAMP) AS transaction_timestamp,
                CAST(customer_id AS STRING) AS customer_id,
                CASE LOWER(COALESCE(CAST(customer_type AS STRING), 'individual'))
                    WHEN 'corporate' THEN 'Corporate'
                    WHEN 'business' THEN 'SME'
                    WHEN 'sme' THEN 'SME'
                    WHEN 'hnwi' THEN 'HNWI'
                    ELSE 'Retail'
                END AS customer_segment,
                'Tier 2' AS kyc_tier,
                'Complete' AS kyc_status,
                'United States' AS country,
                'Online Storefront' AS state,
                CASE
                    WHEN LOWER(COALESCE(CAST(payment_method AS STRING), '')) = 'stripe' THEN 'Web Checkout'
                    WHEN LOWER(COALESCE(CAST(payment_method AS STRING), '')) = 'card' THEN 'Online Card'
                    WHEN LOWER(COALESCE(CAST(channel AS STRING), '')) = 'web_payment' THEN 'Web Checkout'
                    ELSE COALESCE(CAST(channel AS STRING), 'Web Checkout')
                END AS channel,
                INITCAP(COALESCE(CAST(product_category AS STRING), CAST(product_code AS STRING), 'E-Commerce Order')) AS product,
                UPPER(COALESCE(CAST(currency AS STRING), 'USD')) AS currency,
                ROUND(CAST(COALESCE(amount_minor, 0) AS FLOAT64) / 100.0, 2) AS amount_original,
                1.0 AS fx_rate_to_usd,
                ROUND(CAST(COALESCE(amount_minor, 0) AS FLOAT64) / 100.0, 2) AS amount_usd,
                ROUND(
                    GREATEST(
                        CAST(COALESCE(fee_minor, 0) AS FLOAT64) / 100.0,
                        ROUND((CAST(COALESCE(amount_minor, 0) AS FLOAT64) / 100.0) * 0.029 + 0.30, 2)
                    ),
                    2
                ) AS expected_fee_usd,
                ROUND(CAST(COALESCE(fee_minor, 0) AS FLOAT64) / 100.0, 2) AS actual_fee_usd,
                CASE
                    WHEN promo_code IS NOT NULL OR gift_card_used = TRUE OR fee_exempt_reason IS NOT NULL THEN TRUE
                    ELSE FALSE
                END AS has_valid_concession,
                CASE LOWER(COALESCE(CAST(status AS STRING), ''))
                    WHEN 'succeeded' THEN 'Success'
                    WHEN 'success' THEN 'Success'
                    WHEN 'failed' THEN 'Failed'
                    WHEN 'pending' THEN 'Pending'
                    ELSE INITCAP(COALESCE(CAST(status AS STRING), 'Pending'))
                END AS status,
                CASE LOWER(COALESCE(CAST(status AS STRING), ''))
                    WHEN 'pending' THEN 'Unreconciled'
                    WHEN 'succeeded' THEN 'Reconciled'
                    WHEN 'success' THEN 'Reconciled'
                    ELSE 'Not Applicable'
                END AS settlement_status,
                CASE
                    WHEN LOWER(COALESCE(CAST(partner_id AS STRING), '')) = 'stripe' THEN 'Stripe'
                    ELSE COALESCE(CAST(partner_id AS STRING), 'Stripe')
                END AS settlement_partner,
                CASE
                    WHEN LOWER(COALESCE(CAST(status AS STRING), '')) = 'pending'
                        THEN GREATEST(0, DATE_DIFF(CURRENT_DATE(), business_date, DAY))
                    ELSE 0
                END AS days_unreconciled,
                CASE
                    WHEN (CAST(COALESCE(amount_minor, 0) AS FLOAT64) / 100.0) BETWEEN 9500 AND 9999 THEN TRUE
                    ELSE FALSE
                END AS is_fraud_flagged,
                CASE
                    WHEN (CAST(COALESCE(amount_minor, 0) AS FLOAT64) / 100.0) BETWEEN 9500 AND 9999
                        THEN 'Structuring Pattern (Sub-\$10k)'
                    ELSE 'None'
                END AS fraud_reason,
                COALESCE(CAST(source AS STRING), 'redhotdealz_live') AS data_source
            FROM {$fq('continuous__audit_transactions')}
            SQL;

        $bigQuery->createOrReplaceView('unified_transactions', $unifiedSql);
        $this->line('  [OK] unified_transactions');

        // 2. Repoint all 10 derived BigQuery SQL views to unified_transactions
        $derivedViews = [
            'fee_leakage_exceptions' => <<<SQL
                SELECT
                    transaction_id,
                    transaction_date,
                    customer_id,
                    customer_segment,
                    country,
                    state,
                    channel,
                    currency,
                    amount_original,
                    amount_usd,
                    expected_fee_usd,
                    actual_fee_usd,
                    ROUND(expected_fee_usd - actual_fee_usd, 2) AS fee_shortfall_usd
                FROM {$fq('unified_transactions')}
                WHERE status = 'Success'
                  AND actual_fee_usd < expected_fee_usd
                  AND has_valid_concession = FALSE
                SQL,

            'fraud_alerts' => <<<SQL
                WITH daily_velocity AS (
                    SELECT
                        customer_id,
                        transaction_date,
                        COUNT(*) AS daily_txn_count,
                        ROUND(SUM(amount_usd), 2) AS daily_total_usd
                    FROM {$fq('unified_transactions')}
                    GROUP BY customer_id, transaction_date
                )
                SELECT
                    t.transaction_id,
                    t.transaction_date,
                    t.transaction_timestamp,
                    t.customer_id,
                    t.customer_segment,
                    t.country,
                    t.state,
                    t.channel,
                    t.currency,
                    t.amount_original,
                    t.amount_usd,
                    v.daily_txn_count,
                    v.daily_total_usd,
                    CASE
                        WHEN t.fraud_reason != 'None' THEN t.fraud_reason
                        WHEN t.customer_segment = 'Retail' AND EXTRACT(HOUR FROM t.transaction_timestamp) BETWEEN 0 AND 3 AND t.amount_usd >= 4000 THEN 'Late-Night High-Value Retail'
                        WHEN t.amount_usd BETWEEN 9500 AND 9999 THEN 'Structuring Pattern (Sub-\$10k)'
                        WHEN v.daily_txn_count >= 4 AND v.daily_total_usd >= 3000 THEN 'Rapid Velocity Spike'
                        ELSE 'Anomaly Detected'
                    END AS detected_fraud_type
                FROM {$fq('unified_transactions')} t
                JOIN daily_velocity v
                  ON t.customer_id = v.customer_id
                 AND t.transaction_date = v.transaction_date
                WHERE t.is_fraud_flagged = TRUE
                   OR (t.customer_segment = 'Retail' AND EXTRACT(HOUR FROM t.transaction_timestamp) BETWEEN 0 AND 3 AND t.amount_usd >= 4000)
                   OR (t.amount_usd BETWEEN 9500 AND 9999)
                   OR (v.daily_txn_count >= 4 AND v.daily_total_usd >= 3000)
                SQL,

            'fraud_risk_scores' => <<<SQL
                WITH scored AS (
                    SELECT
                        fa.transaction_id,
                        CAST(fa.transaction_date AS STRING) AS transaction_date,
                        fa.customer_id,
                        COALESCE(ut.customer_segment, 'Retail') AS customer_segment,
                        fa.country,
                        fa.channel,
                        fa.currency,
                        ROUND(CAST(fa.amount_usd AS FLOAT64), 2) AS amount_usd,
                        COALESCE(CAST(fa.daily_txn_count AS INT64), 1) AS daily_txn_count,
                        CAST(fa.detected_fraud_type AS STRING) AS detected_fraud_type,
                        LEAST(
                            99,
                            GREATEST(
                                55,
                                62
                                + CASE
                                    WHEN LOWER(CAST(fa.detected_fraud_type AS STRING)) LIKE '%structur%' THEN 18
                                    WHEN LOWER(CAST(fa.detected_fraud_type AS STRING)) LIKE '%late%' THEN 14
                                    WHEN LOWER(CAST(fa.detected_fraud_type AS STRING)) LIKE '%veloc%' THEN 12
                                    ELSE 10
                                  END
                                + LEAST(14, CAST(FLOOR(COALESCE(fa.amount_usd, 0) / 5000) AS INT64))
                                + LEAST(8, COALESCE(CAST(fa.daily_txn_count AS INT64), 1))
                            )
                        ) AS risk_score
                    FROM {$fq('fraud_alerts')} fa
                    LEFT JOIN {$fq('unified_transactions')} ut
                      ON fa.transaction_id = ut.transaction_id
                )
                SELECT
                    transaction_id,
                    transaction_date,
                    customer_id,
                    customer_segment,
                    country,
                    channel,
                    currency,
                    amount_usd,
                    daily_txn_count,
                    detected_fraud_type,
                    risk_score,
                    CASE
                        WHEN risk_score >= 88 THEN 'Critical'
                        WHEN risk_score >= 78 THEN 'High'
                        WHEN risk_score >= 68 THEN 'Elevated'
                        ELSE 'Medium'
                    END AS risk_band
                FROM scored
                SQL,

            'geography_currency_summary' => <<<SQL
                SELECT
                    country,
                    state,
                    currency,
                    channel,
                    COUNT(*) AS txn_count,
                    ROUND(SUM(amount_original), 2) AS total_amount_original,
                    ROUND(SUM(amount_usd), 2) AS total_amount_usd
                FROM {$fq('unified_transactions')}
                WHERE status = 'Success'
                GROUP BY country, state, currency, channel
                SQL,

            'kyc_limit_breaches' => <<<SQL
                SELECT
                    transaction_id,
                    transaction_date,
                    customer_id,
                    country,
                    state,
                    kyc_tier,
                    kyc_status,
                    channel,
                    currency,
                    amount_usd,
                    CASE
                        WHEN kyc_tier = 'Tier 1' AND amount_usd > 1000 THEN 'Tier 1 Limit Breach (> \$1,000)'
                        ELSE CONCAT('KYC Doc Issue: ', kyc_status)
                    END AS compliance_flag
                FROM {$fq('unified_transactions')}
                WHERE (kyc_tier = 'Tier 1' AND amount_usd > 1000)
                   OR kyc_status != 'Complete'
                SQL,

            'reconciliation_aging' => <<<SQL
                SELECT
                    transaction_id,
                    transaction_date,
                    country,
                    state,
                    channel,
                    currency,
                    amount_original,
                    settlement_partner,
                    amount_usd,
                    days_unreconciled,
                    CASE
                        WHEN days_unreconciled >= 14 THEN '14+ Days (Critical Escalation)'
                        WHEN days_unreconciled >= 7 THEN '7-13 Days (High Risk)'
                        WHEN days_unreconciled >= 3 THEN '3-6 Days (Review Required)'
                        ELSE '0-2 Days (Normal)'
                    END AS aging_bucket
                FROM {$fq('unified_transactions')}
                WHERE settlement_status = 'Unreconciled'
                SQL,

            'revenue_summary_monthly' => <<<SQL
                SELECT
                    SUBSTR(CAST(transaction_date AS STRING), 1, 7) AS period_month,
                    country,
                    channel,
                    currency,
                    COUNT(*) AS txn_count,
                    ROUND(SUM(amount_usd), 2) AS gross_volume_usd,
                    ROUND(SUM(expected_fee_usd), 2) AS expected_revenue_usd,
                    ROUND(SUM(actual_fee_usd), 2) AS actual_revenue_usd,
                    ROUND(SUM(CASE WHEN has_valid_concession = TRUE AND expected_fee_usd > actual_fee_usd THEN expected_fee_usd - actual_fee_usd ELSE 0 END), 2) AS concession_waived_usd,
                    ROUND(SUM(CASE WHEN (has_valid_concession IS NULL OR has_valid_concession = FALSE) AND expected_fee_usd > actual_fee_usd THEN expected_fee_usd - actual_fee_usd ELSE 0 END), 2) AS unauthorized_leakage_usd,
                    ROUND(SAFE_DIVIDE(SUM(actual_fee_usd), NULLIF(SUM(expected_fee_usd), 0)) * 100, 2) AS capture_rate_pct
                FROM {$fq('unified_transactions')}
                WHERE status = 'Success'
                GROUP BY 1, 2, 3, 4
                SQL,

            'fee_reconciliation_summary' => <<<SQL
                SELECT
                    settlement_partner,
                    channel,
                    country,
                    currency,
                    COUNT(*) AS txn_count,
                    ROUND(SUM(expected_fee_usd), 2) AS expected_fee_usd,
                    ROUND(SUM(actual_fee_usd), 2) AS actual_fee_usd,
                    ROUND(SUM(actual_fee_usd - expected_fee_usd), 2) AS variance_usd,
                    COUNTIF(has_valid_concession = TRUE) AS concession_count,
                    COUNTIF((has_valid_concession IS NULL OR has_valid_concession = FALSE) AND ABS(expected_fee_usd - actual_fee_usd) > 0.01) AS unapproved_variance_count
                FROM {$fq('unified_transactions')}
                WHERE status = 'Success'
                GROUP BY 1, 2, 3, 4
                SQL,

            'channel_failure_rates' => <<<SQL
                SELECT
                    SUBSTR(CAST(transaction_date AS STRING), 1, 7) AS period_month,
                    country,
                    channel,
                    customer_segment,
                    product,
                    COUNT(*) AS total_txns,
                    COUNTIF(status = 'Success') AS success_count,
                    COUNTIF(status = 'Failed') AS failed_count,
                    COUNTIF(status = 'Pending') AS pending_count,
                    ROUND(SAFE_DIVIDE(COUNTIF(status = 'Failed'), COUNT(*)) * 100, 2) AS failure_rate_pct,
                    ROUND(SAFE_DIVIDE(COUNTIF(status = 'Pending'), COUNT(*)) * 100, 2) AS pending_rate_pct,
                    ROUND(SUM(CASE WHEN status = 'Failed' THEN amount_usd ELSE 0 END), 2) AS failed_volume_usd
                FROM {$fq('unified_transactions')}
                GROUP BY 1, 2, 3, 4, 5
                SQL,

            'customer_behaviour_concentration' => <<<SQL
                WITH customer_agg AS (
                    SELECT
                        customer_id,
                        ANY_VALUE(customer_segment) AS customer_segment,
                        ANY_VALUE(country) AS country,
                        ANY_VALUE(state) AS state,
                        APPROX_TOP_COUNT(channel, 1)[OFFSET(0)].value AS primary_channel,
                        APPROX_TOP_COUNT(product, 1)[OFFSET(0)].value AS primary_product,
                        COUNT(*) AS txn_count,
                        ROUND(SUM(amount_usd), 2) AS total_volume_usd,
                        ROUND(AVG(amount_usd), 2) AS avg_ticket_usd,
                        COUNTIF(status = 'Failed') AS failed_txns,
                        ROUND(SAFE_DIVIDE(COUNTIF(status = 'Failed'), COUNT(*)) * 100, 2) AS failure_rate_pct,
                        COUNTIF(is_fraud_flagged = TRUE) AS fraud_flags
                    FROM {$fq('unified_transactions')}
                    GROUP BY customer_id
                ),
                grand_total AS (
                    SELECT SUM(total_volume_usd) AS global_volume_usd FROM customer_agg
                )
                SELECT
                    c.customer_id,
                    c.customer_segment,
                    c.country,
                    c.state,
                    c.primary_channel,
                    c.primary_product,
                    c.txn_count,
                    c.total_volume_usd,
                    c.avg_ticket_usd,
                    c.failed_txns,
                    c.failure_rate_pct,
                    c.fraud_flags,
                    ROUND(SAFE_DIVIDE(c.total_volume_usd, NULLIF(g.global_volume_usd, 0)) * 100, 4) AS volume_share_pct
                FROM customer_agg c
                CROSS JOIN grand_total g
                SQL,
        ];

        foreach ($derivedViews as $viewName => $sql) {
            $bigQuery->createOrReplaceView($viewName, $sql);
            $this->line("  [OK] {$viewName}");
        }

        // 3. Optional safe sanitization of confirmed unused legacy tables
        if ($this->option('sanitize')) {
            $this->info('Sanitizing confirmed unused legacy tables...');
            foreach (['transactions', 'bluelink_audit_exceptions_v1'] as $legacyTable) {
                $bigQuery->dropLegacyTableIfExists($legacyTable);
                $this->line("  [DROPPED] {$legacyTable}");
            }
        }

        // 4. Verify unified row counts by data_source
        $summary = $bigQuery->query(
            "SELECT data_source, COUNT(*) AS cnt, ROUND(SUM(amount_usd), 2) AS vol_usd FROM {$fq('unified_transactions')} GROUP BY data_source ORDER BY cnt DESC",
            [],
            0,
            true
        )['rows'];

        $this->newLine();
        $this->info('Unified Transactions Summary:');
        foreach ($summary as $row) {
            $this->line(sprintf('  - %s: %s rows ($%s USD)', $row['data_source'], number_format((int) $row['cnt']), number_format((float) $row['vol_usd'], 2)));
        }

        return self::SUCCESS;
    }
}
