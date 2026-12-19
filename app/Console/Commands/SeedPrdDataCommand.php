<?php

namespace App\Console\Commands;

use App\Services\BigQueryService;
use App\Services\PrdDataGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SeedPrdDataCommand extends Command
{
    protected $signature = 'audit:seed-prd-data
        {--only-prd5 : Generate and seed only the 5 remaining PRD datasets}
        {--push-bigquery : Upload the 5 remaining PRD CSVs into Google BigQuery (never overwrites core tables unless --include-core-bq is also passed)}
        {--include-core-bq : Also upload the 7 core datasets to BigQuery when --push-bigquery is set}
        {--skip-csv : Skip writing CSV files to storage/app/audit_data}';

    protected $description = 'Generate realistic 2-year global CSVs and seed all PRD audit datasets into the local DB (and upload the 5 PRD tables to BigQuery when requested).';

    public function handle(BigQueryService $bigQuery, PrdDataGenerator $generator): int
    {
        $catalog = $bigQuery->schemaCatalog();
        $onlyPrd5 = (bool) $this->option('only-prd5');
        $skipCsv = (bool) $this->option('skip-csv');
        $pushBigQuery = (bool) $this->option('push-bigquery');
        $includeCoreBq = (bool) $this->option('include-core-bq');

        $tables = collect($catalog)
            ->filter(fn (array $meta, string $name): bool => in_array($meta['group'], ['core', 'prd5'], true) && $name !== 'public_transactions')
            ->when($onlyPrd5, fn ($col) => $col->where('group', 'prd5'))
            ->all();

        $csvDir = storage_path('app/audit_data');
        if (! $skipCsv) {
            File::ensureDirectoryExists($csvDir);
        }

        $this->info('Seeding Moniepoint Continuous Audit datasets ('.count($tables).' tables)...');

        $summaryRows = [];

        foreach ($tables as $bqTable => $meta) {
            $localTable = $meta['local_table'];
            $columns = array_map(fn (array $c): string => $c['name'], $meta['columns']);
            $rows = $generator->generateTable($bqTable);
            $csvPath = $csvDir.DIRECTORY_SEPARATOR.$bqTable.'.csv';

            // 1. Export CSV for BigQuery ingestion / audit evidence
            $csvStatus = 'Skipped';
            if (! $skipCsv) {
                $this->writeCsv($csvPath, $columns, $rows);
                $csvStatus = 'storage/app/audit_data/'.$bqTable.'.csv';
            }

            // 2. Seed local database fallback mirror
            $localStatus = 'Table missing';
            if (Schema::hasTable($localTable)) {
                DB::table($localTable)->truncate();

                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table($localTable)->insert($chunk);
                }

                $localStatus = count($rows).' rows';
            }

            // 3. Optionally load into live Google BigQuery (5 PRD tables only unless --include-core-bq)
            $bqStatus = 'Local mirror seeded';
            $shouldPushTable = $pushBigQuery && ! $skipCsv && ($meta['group'] === 'prd5' || $includeCoreBq);

            if ($shouldPushTable) {
                if (! $bigQuery->isLiveBigQueryConfigured()) {
                    $bqStatus = 'Skipped (no GCP credentials)';
                } else {
                    try {
                        $result = $bigQuery->loadCsvToTable($bqTable, $csvPath, true);
                        $bqStatus = 'Loaded (Job '.$result['job_id'].')';
                    } catch (Throwable $e) {
                        $bqStatus = 'Failed: '.$e->getMessage();
                        $this->warn("BigQuery load failed for {$bqTable}: {$e->getMessage()}");
                    }
                }
            } elseif ($pushBigQuery && $meta['group'] === 'core') {
                $bqStatus = 'Preserved existing BQ table';
            }

            $summaryRows[] = [
                $bqTable,
                $meta['prd'],
                $localStatus,
                $csvStatus,
                $bqStatus,
            ];
        }

        Cache::flush();

        $this->newLine();
        $this->table(
            ['Dataset Table', 'PRD', 'Local DB', 'CSV Export', 'BigQuery Sync'],
            $summaryRows,
        );

        $this->info('Audit dataset foundation ready.');

        return self::SUCCESS;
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
