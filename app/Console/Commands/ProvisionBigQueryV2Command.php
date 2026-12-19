<?php

namespace App\Console\Commands;

use App\Services\BigQueryService;
use App\Services\ExtendedBigQueryDataGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Throwable;

class ProvisionBigQueryV2Command extends Command
{
    protected $signature = 'audit:provision-bigquery-v2
        {--views-only : Only create/replace the 6 derived BigQuery SQL views}
        {--tables-only : Only generate CSVs and load the 10 new BigQuery tables}';

    protected $description = 'Provision the 6 derived SQL views and 10 new domain tables in live Google BigQuery for the full 41-item Moniepoint Continuous Audit platform (never touches existing tables/views).';

    public function handle(BigQueryService $bigQuery, ExtendedBigQueryDataGenerator $generator): int
    {
        if (! $bigQuery->isLiveBigQueryConfigured()) {
            $this->error('Google BigQuery credentials are not configured in .env (GCP_PROJECT_ID, BQ_DATASET, GCP_KEY_FILE).');

            return self::FAILURE;
        }

        $project = $bigQuery->projectId();
        $dataset = $bigQuery->dataset();
        $viewsOnly = (bool) $this->option('views-only');
        $tablesOnly = (bool) $this->option('tables-only');

        $this->info("Target BigQuery dataset: `{$project}.{$dataset}`");
        $this->line('Existing `public_transactions` and existing views/tables will NOT be modified.');
        $this->newLine();

        $summaryRows = [];
        $hasFailure = false;

        // Step 1: Create or Replace 6 Derived BigQuery SQL Views
        if (! $tablesOnly) {
            $this->info('Step 1/2: Creating 6 derived BigQuery SQL views...');

            foreach ($this->viewDefinitions($project, $dataset) as $viewName => $selectSql) {
                try {
                    $bigQuery->createOrReplaceView($viewName, $selectSql);
                    $countResult = $bigQuery->query("SELECT COUNT(*) AS cnt FROM `{$project}.{$dataset}.{$viewName}`", [], 0, true);
                    $rowCount = (int) ($countResult['rows'][0]['cnt'] ?? 0);

                    $summaryRows[] = [$viewName, 'VIEW', $rowCount, 'Created & Verified'];
                } catch (Throwable $e) {
                    $hasFailure = true;
                    $summaryRows[] = [$viewName, 'VIEW', 0, 'FAILED: '.$e->getMessage()];
                    $this->error("View [{$viewName}] failed: {$e->getMessage()}");
                }
            }
        }

        // Step 2: Generate CSVs & Load 10 New BigQuery Domain Tables
        if (! $viewsOnly) {
            $this->info('Step 2/2: Generating CSVs and loading 10 new BigQuery tables...');
            $csvDir = storage_path('app/audit_data');
            File::ensureDirectoryExists($csvDir);

            $catalog = $bigQuery->schemaCatalog();
            $v2Tables = collect($catalog)
                ->filter(fn (array $meta): bool => $meta['group'] === 'v2_table')
                ->all();

            foreach ($v2Tables as $tableName => $meta) {
                $columns = array_map(fn (array $c): string => $c['name'], $meta['columns']);
                $rows = $generator->generateTable($tableName, $dataset);
                $csvPath = $csvDir.DIRECTORY_SEPARATOR.$tableName.'.csv';

                $this->writeCsv($csvPath, $columns, $rows);

                try {
                    $load = $bigQuery->loadCsvToTable($tableName, $csvPath, true);
                    $countResult = $bigQuery->query("SELECT COUNT(*) AS cnt FROM `{$project}.{$dataset}.{$tableName}`", [], 0, true);
                    $rowCount = (int) ($countResult['rows'][0]['cnt'] ?? 0);

                    $summaryRows[] = [$tableName, 'TABLE', $rowCount, 'Loaded (Job '.$load['job_id'].')'];
                } catch (Throwable $e) {
                    $hasFailure = true;
                    $summaryRows[] = [$tableName, 'TABLE', 0, 'FAILED: '.$e->getMessage()];
                    $this->error("Table [{$tableName}] failed: {$e->getMessage()}");
                }
            }
        }

        Cache::flush();

        $this->newLine();
        $this->table(['BigQuery Object', 'Type', 'Verified Live Rows', 'Status'], $summaryRows);

        if ($hasFailure) {
            $this->error('Provisioning completed with one or more errors.');

            return self::FAILURE;
        }

        $this->info('All BigQuery v2 views and tables provisioned and verified successfully.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function viewDefinitions(string $project, string $dataset): array
    {
        return [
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
                FROM `{$project}.{$dataset}.public_transactions`
                WHERE status = 'Success'
                GROUP BY 1, 2, 3, 4
                SQL,

            'fraud_risk_scores' => <<<SQL
                WITH scored AS (
                  SELECT
                    fa.transaction_id,
                    CAST(fa.transaction_date AS STRING) AS transaction_date,
                    fa.customer_id,
                    COALESCE(pt.customer_segment, 'Retail') AS customer_segment,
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
                  FROM `{$project}.{$dataset}.fraud_alerts` fa
                  LEFT JOIN `{$project}.{$dataset}.public_transactions` pt
                    ON fa.transaction_id = pt.transaction_id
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
                FROM `{$project}.{$dataset}.public_transactions`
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
                FROM `{$project}.{$dataset}.public_transactions`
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
                  FROM `{$project}.{$dataset}.public_transactions`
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

            'data_freshness_monitor' => <<<SQL
                SELECT
                  table_id AS table_name,
                  CASE type WHEN 1 THEN 'TABLE' WHEN 2 THEN 'VIEW' ELSE 'OTHER' END AS table_type,
                  CAST(row_count AS INT64) AS row_count,
                  ROUND(SAFE_DIVIDE(CAST(size_bytes AS FLOAT64), 1048576.0), 3) AS size_mb,
                  TIMESTAMP_MILLIS(last_modified_time) AS last_modified_at,
                  ROUND(SAFE_DIVIDE(TIMESTAMP_DIFF(CURRENT_TIMESTAMP(), TIMESTAMP_MILLIS(last_modified_time), MINUTE), 60.0), 1) AS hours_since_update,
                  CASE
                    WHEN TIMESTAMP_DIFF(CURRENT_TIMESTAMP(), TIMESTAMP_MILLIS(last_modified_time), HOUR) <= 24 THEN 'Fresh'
                    WHEN TIMESTAMP_DIFF(CURRENT_TIMESTAMP(), TIMESTAMP_MILLIS(last_modified_time), HOUR) <= 72 THEN 'Watch'
                    ELSE 'Stale'
                  END AS freshness_status
                FROM `{$project}.{$dataset}.__TABLES__`
                SQL,
        ];
    }

    /**
     * @param  array<int, string>  $columns
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function writeCsv(string $path, array $columns, array $rows): void
    {
        $handle = fopen($path, 'w');
        if ($handle === false) {
            return;
        }

        try {
            fputcsv($handle, $columns);

            foreach ($rows as $row) {
                $line = [];
                foreach ($columns as $col) {
                    $value = $row[$col] ?? '';
                    if (is_bool($value)) {
                        $line[] = $value ? 'true' : 'false';
                    } else {
                        $line[] = $value;
                    }
                }
                fputcsv($handle, $line);
            }
        } finally {
            fclose($handle);
        }
    }
}
