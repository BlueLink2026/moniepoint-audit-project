<?php

namespace App\Services;

use App\Exceptions\BigQueryUnavailableException;
use App\Exceptions\UnsafeSqlException;
use App\Support\AuditDateFilter;
use App\Support\EcommerceChannelMapper;
use App\Support\CurrencyConverter;
use Google\Cloud\BigQuery\BigQueryClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class BigQueryService
{
    private ?BigQueryClient $client = null;

    private string $projectId;

    private string $dataset;

    private string $keyFilePath;

    private int $defaultCacheTtl;

    public function __construct(
        private readonly CurrencyConverter $currencyConverter = new CurrencyConverter,
    ) {
        $this->projectId = (string) config('audit.bigquery.project_id', '');
        $this->dataset = (string) config('audit.bigquery.dataset', 'audit_data');
        $this->defaultCacheTtl = (int) config('audit.bigquery.cache_ttl', 300);

        $rawKeyFile = (string) config('audit.bigquery.key_file', '');
        $this->keyFilePath = $this->resolveKeyFilePath($rawKeyFile);
    }

    public function isLiveBigQueryConfigured(): bool
    {
        return $this->projectId !== ''
            && $this->keyFilePath !== ''
            && is_file($this->keyFilePath)
            && is_readable($this->keyFilePath);
    }

    public function allowLocalFallback(): bool
    {
        return (bool) config('audit.bigquery.allow_local_fallback', false);
    }

    public function shouldBypassCache(bool $explicitBypass = false): bool
    {
        if ($explicitBypass) {
            return true;
        }

        return request()?->boolean('refresh', false) ?? false;
    }

    public function dataset(): string
    {
        return $this->dataset;
    }

    public function projectId(): string
    {
        return $this->projectId;
    }

    public function localTableName(string $bqTable): string
    {
        $catalog = $this->schemaCatalog();

        if (isset($catalog[$bqTable]['local_table'])) {
            return $catalog[$bqTable]['local_table'];
        }

        return 'bq_'.$bqTable;
    }

    public function qualifiedTable(string $bqTable): string
    {
        $this->assertKnownTable($bqTable);

        if ($this->projectId !== '') {
            return sprintf('`%s.%s.%s`', $this->projectId, $this->dataset, $bqTable);
        }

        return sprintf('`%s.%s`', $this->dataset, $bqTable);
    }

    public function client(): BigQueryClient
    {
        if (! $this->isLiveBigQueryConfigured()) {
            throw new RuntimeException('Google BigQuery credentials are not configured. Set GCP_PROJECT_ID and GCP_KEY_FILE in .env.');
        }

        if ($this->client === null) {
            $this->client = new BigQueryClient([
                'projectId' => $this->projectId,
                'keyFilePath' => $this->keyFilePath,
            ]);
        }

        return $this->client;
    }

    /**
     * Strictly enforce read-only SELECT / WITH SQL statements.
     *
     * @throws UnsafeSqlException
     */
    public function assertReadOnlySql(string $sql): void
    {
        $withoutLineComments = preg_replace('/--[^\r\n]*/', ' ', $sql) ?? $sql;
        $withoutBlockComments = preg_replace('/\/\*.*?\*\//s', ' ', $withoutLineComments) ?? $withoutLineComments;
        $normalized = trim($withoutBlockComments);

        if ($normalized === '') {
            throw new UnsafeSqlException('Empty SQL query is not permitted.');
        }

        // Remove single/double-quoted string literals before checking keywords and semicolons.
        $strippedLiterals = preg_replace("/'(?:\\\\.|[^'\\\\])*'|\"(?:\\\\.|[^\"\\\\])*\"/", "''", $normalized) ?? $normalized;

        // Disallow stacked multi-statements (any semicolon followed by another token).
        if (preg_match('/;\s*\S/', $strippedLiterals) === 1) {
            throw new UnsafeSqlException('Stacked multi-statement SQL queries are strictly prohibited.');
        }

        if (preg_match('/^(SELECT|WITH)\b/i', $strippedLiterals) !== 1) {
            throw new UnsafeSqlException('Only read-only SELECT (or WITH ... SELECT) statements are permitted.');
        }

        $forbiddenPattern = '/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|MERGE|CREATE|REPLACE|GRANT|REVOKE|CALL|EXECUTE|EXPORT|LOAD|BEGIN|COMMIT|ROLLBACK|DECLARE|SET|ASSERT|RAISE)\b/i';

        if (preg_match($forbiddenPattern, $strippedLiterals, $matches) === 1) {
            throw new UnsafeSqlException(sprintf(
                'Forbidden SQL keyword [%s] detected. Only read-only SELECT queries are allowed.',
                strtoupper($matches[1]),
            ));
        }
    }

    /**
     * Check whether a table exists in the configured BigQuery dataset (cached).
     */
    public function tableExists(string $bqTable, bool $bypassCache = false): bool
    {
        if (! $this->isLiveBigQueryConfigured()) {
            return false;
        }

        $cacheKey = sprintf('bq:table_exists:%s:%s:%s', $this->projectId, $this->dataset, $bqTable);

        if ($bypassCache) {
            Cache::forget($cacheKey);
        }

        return (bool) Cache::remember($cacheKey, 600, function () use ($bqTable): bool {
            try {
                $dataset = $this->client()->dataset($this->dataset);
                if (! $dataset->exists()) {
                    return false;
                }

                return $dataset->table($bqTable)->exists();
            } catch (Throwable $e) {
                Log::warning('BigQuery tableExists check failed; falling back to local store.', [
                    'table' => $bqTable,
                    'error' => $e->getMessage(),
                ]);

                return false;
            }
        });
    }

    /**
     * Execute a parameterized read-only SQL query against BigQuery with caching.
     *
     * @param  array<string, mixed>  $parameters
     * @return array{rows: array<int, array<string, mixed>>, source: string, cached: bool, row_count: int, sql: string}
     */
    public function query(
        string $sql,
        array $parameters = [],
        ?int $cacheTtl = null,
        bool $bypassCache = false,
    ): array {
        $this->assertReadOnlySql($sql);
        $effectiveSql = AuditDateFilter::applyToBigQuerySql($sql, $this->dataset);

        $ttl = $cacheTtl ?? $this->defaultCacheTtl;
        $cacheKey = 'bq:query:v2:'.hash('sha256', json_encode([
            'project' => $this->projectId,
            'dataset' => $this->dataset,
            'sql' => $effectiveSql,
            'parameters' => $parameters,
            'date_range' => AuditDateFilter::cacheSegment(),
        ]));

        if (! $bypassCache && $ttl > 0 && Cache::has($cacheKey)) {
            $cachedRows = Cache::get($cacheKey, []);

            return [
                'rows' => is_array($cachedRows) ? $cachedRows : [],
                'source' => 'bigquery',
                'cached' => true,
                'row_count' => is_array($cachedRows) ? count($cachedRows) : 0,
                'sql' => $effectiveSql,
            ];
        }

        $client = $this->client();
        $queryConfig = $client->query($effectiveSql)->useLegacySql(false);

        if ($parameters !== []) {
            $queryConfig->parameters($parameters);
        }

        $queryResults = $client->runQuery($queryConfig);

        $rows = [];
        foreach ($queryResults->rows() as $row) {
            $rows[] = $this->normalizeRow($row);
        }

        if ($ttl > 0) {
            Cache::put($cacheKey, $rows, $ttl);
        }

        return [
            'rows' => $rows,
            'source' => 'bigquery',
            'cached' => false,
            'row_count' => count($rows),
            'sql' => $sql,
        ];
    }

    /**
     * Fetch rows from any of the 12 audit tables: queries live BigQuery when available,
     * transparently falling back to the local seeded database table otherwise.
     *
     * @param  array<string, mixed>  $filters  Key/value exact-match filters on allowlisted columns
     * @return array{rows: array<int, array<string, mixed>>, source: string, table: string, cached: bool, row_count: int}
     */
    public function fetchTable(
        string $bqTable,
        array $filters = [],
        int $limit = 500,
        ?string $orderBy = null,
        string $direction = 'DESC',
        ?int $cacheTtl = null,
        bool $bypassCache = false,
    ): array {
        $this->assertKnownTable($bqTable);
        $allowedColumns = $this->allowedColumnNames($bqTable);

        $cleanFilters = [];
        foreach ($filters as $column => $value) {
            if ($value === null || $value === '' || $value === 'all') {
                continue;
            }
            if (! in_array($column, $allowedColumns, true)) {
                throw new InvalidArgumentException("Unknown filter column [{$column}] for table [{$bqTable}].");
            }
            $cleanFilters[$column] = $value;
        }

        if ($orderBy !== null && ! in_array($orderBy, $allowedColumns, true)) {
            throw new InvalidArgumentException("Unknown orderBy column [{$orderBy}] for table [{$bqTable}].");
        }

        $dir = strtoupper($direction) === 'ASC' ? 'ASC' : 'DESC';
        $safeLimit = max(1, min(5000, $limit));
        $forceFresh = $this->shouldBypassCache($bypassCache);

        if (! $this->isLiveBigQueryConfigured()) {
            if ($this->allowLocalFallback()) {
                return $this->fetchLocalTable($bqTable, $cleanFilters, $safeLimit, $orderBy, $dir, $cacheTtl, $forceFresh);
            }

            throw new BigQueryUnavailableException(
                'Google BigQuery credentials are not configured. Set GCP_PROJECT_ID, BQ_DATASET, and GCP_KEY_FILE in .env, then refresh.',
                $bqTable,
            );
        }

        if (! $this->tableExists($bqTable, $forceFresh)) {
            if ($this->allowLocalFallback()) {
                return $this->fetchLocalTable($bqTable, $cleanFilters, $safeLimit, $orderBy, $dir, $cacheTtl, $forceFresh);
            }

            throw new BigQueryUnavailableException(
                sprintf('BigQuery table `%s.%s` was not found or could not be reached. Verify the table exists in BigQuery and click Refresh Data.', $this->dataset, $bqTable),
                $bqTable,
            );
        }

        try {
            $whereParts = [];
            $params = [];
            foreach ($cleanFilters as $col => $val) {
                $paramKey = 'p_'.$col;
                if (EcommerceChannelMapper::isChannelColumn($col) && is_string($val)) {
                    $whereParts[] = sprintf('`%s` IN UNNEST(@%s)', $col, $paramKey);
                    $params[$paramKey] = EcommerceChannelMapper::toRawCandidates($val);
                } else {
                    $whereParts[] = sprintf('`%s` = @%s', $col, $paramKey);
                    $params[$paramKey] = $val;
                }
            }

            $liveOrderBy = $this->resolveBigQueryOrderBy($bqTable, $orderBy);

            $sql = 'SELECT * FROM '.$this->qualifiedTable($bqTable);
            if ($whereParts !== []) {
                $sql .= ' WHERE '.implode(' AND ', $whereParts);
            }
            if ($liveOrderBy !== null) {
                $sql .= sprintf(' ORDER BY `%s` %s', $liveOrderBy, $dir);
            }
            $sql .= sprintf(' LIMIT %d', $safeLimit);

            try {
                $result = $this->query($sql, $params, $cacheTtl, $forceFresh);
            } catch (Throwable) {
                // Retry without ORDER BY in case a live view uses a custom sort column name
                $fallbackSql = 'SELECT * FROM '.$this->qualifiedTable($bqTable)
                    .($whereParts !== [] ? ' WHERE '.implode(' AND ', $whereParts) : '')
                    .sprintf(' LIMIT %d', $safeLimit);
                $result = $this->query($fallbackSql, $params, $cacheTtl, $forceFresh);
            }

            $normalizedRows = array_map(
                fn (array $row): array => $this->normalizeTableRow($bqTable, $row),
                $result['rows'],
            );
            $normalizedRows = $this->overlayRowOverrides($bqTable, $normalizedRows);

            return [
                'rows' => $normalizedRows,
                'source' => 'bigquery',
                'table' => $bqTable,
                'cached' => $result['cached'],
                'row_count' => count($normalizedRows),
            ];
        } catch (Throwable $e) {
            if ($this->allowLocalFallback()) {
                Log::warning('BigQuery fetchTable failed; falling back to local mirror table.', [
                    'table' => $bqTable,
                    'error' => $e->getMessage(),
                ]);

                return $this->fetchLocalTable($bqTable, $cleanFilters, $safeLimit, $orderBy, $dir, $cacheTtl, $forceFresh);
            }

            throw new BigQueryUnavailableException(
                sprintf('Failed to load BigQuery table `%s.%s`: %s', $this->dataset, $bqTable, $e->getMessage()),
                $bqTable,
                $e,
            );
        }
    }

    /**
     * Run a read-only SQL query against BigQuery if live, or rewrite table references
     * and execute safely against the local fallback SQLite/MySQL mirror tables.
     *
     * @param  array<string, mixed>  $parameters
     * @return array{rows: array<int, array<string, mixed>>, source: string, cached: bool, row_count: int, sql: string}
     */
    public function executeAuditSql(string $sql, array $parameters = [], ?int $cacheTtl = null): array
    {
        $this->assertReadOnlySql($sql);

        if (! $this->isLiveBigQueryConfigured()) {
            if (! $this->allowLocalFallback()) {
                throw new BigQueryUnavailableException(
                    'Google BigQuery is not configured. Configure GCP credentials in .env and retry.',
                );
            }
        } else {
            try {
                return $this->query($sql, $parameters, $cacheTtl, $this->shouldBypassCache());
            } catch (Throwable $e) {
                if (! $this->allowLocalFallback()) {
                    throw new BigQueryUnavailableException(
                        'BigQuery query execution failed: '.$e->getMessage(),
                        null,
                        $e,
                    );
                }

                Log::warning('Live BigQuery SQL failed; attempting local fallback execution.', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $localSql = $this->rewriteBigQuerySqlForLocal($sql);
        $bindings = [];

        // Translate named @param placeholders to positional ? bindings for PDO.
        $localSql = preg_replace_callback('/@([a-zA-Z_][a-zA-Z0-9_]*)/', function (array $match) use ($parameters, &$bindings): string {
            $key = $match[1];
            if (! array_key_exists($key, $parameters)) {
                throw new InvalidArgumentException("Missing SQL parameter [@{$key}].");
            }
            $bindings[] = $parameters[$key];

            return '?';
        }, $localSql) ?? $localSql;

        $rawRows = DB::select($localSql, $bindings);
        $rows = array_map(fn (object $row): array => EcommerceChannelMapper::normalizeRow((array) $row), $rawRows);

        return [
            'rows' => $rows,
            'source' => 'local',
            'cached' => false,
            'row_count' => count($rows),
            'sql' => $sql,
        ];
    }

    /**
     * Load a CSV file into a BigQuery table, creating dataset/table if needed.
     *
     * @return array{table: string, job_id: string, loaded: bool}
     */
    public function loadCsvToTable(string $bqTable, string $csvPath, bool $truncate = true): array
    {
        $this->assertKnownTable($bqTable);

        if (! is_file($csvPath) || ! is_readable($csvPath)) {
            throw new RuntimeException("CSV file is missing or unreadable: {$csvPath}");
        }

        $client = $this->client();
        $dataset = $client->dataset($this->dataset);

        if (! $dataset->exists()) {
            $client->createDataset($this->dataset);
        }

        $schemaFields = $this->schemaCatalog()[$bqTable]['columns'];
        $table = $dataset->table($bqTable);

        if (! $table->exists()) {
            $table = $dataset->createTable($bqTable, [
                'schema' => ['fields' => $schemaFields],
            ]);
        }

        $handle = fopen($csvPath, 'r');
        if ($handle === false) {
            throw new RuntimeException("Unable to open CSV file: {$csvPath}");
        }

        try {
            $loadConfig = $table->load($handle)
                ->sourceFormat('CSV')
                ->skipLeadingRows(1)
                ->nullMarker('')
                ->allowQuotedNewlines(true)
                ->schema(['fields' => $schemaFields])
                ->writeDisposition($truncate ? 'WRITE_TRUNCATE' : 'WRITE_APPEND');

            $job = $table->runJob($loadConfig);
            $job->waitUntilComplete();

            if (! $job->isComplete() || isset($job->info()['status']['errorResult'])) {
                $error = $job->info()['status']['errorResult']['message'] ?? 'Unknown BigQuery load failure';
                throw new RuntimeException("BigQuery load failed for [{$bqTable}]: {$error}");
            }

            Cache::forget(sprintf('bq:table_exists:%s:%s:%s', $this->projectId, $this->dataset, $bqTable));

            return [
                'table' => $bqTable,
                'job_id' => (string) $job->id(),
                'loaded' => true,
            ];
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    /**
     * Create or replace a cataloged BigQuery SQL View (used exclusively by Artisan provisioning commands).
     *
     * @return array{view: string, created: bool}
     */
    public function createOrReplaceView(string $viewName, string $selectSql): array
    {
        $this->assertKnownTable($viewName);
        $this->assertReadOnlySql($selectSql);

        $client = $this->client();
        $dataset = $client->dataset($this->dataset);

        if (! $dataset->exists()) {
            $client->createDataset($this->dataset);
        }

        $ddl = sprintf(
            'CREATE OR REPLACE VIEW %s AS %s',
            $this->qualifiedTable($viewName),
            trim($selectSql),
        );

        $queryConfig = $client->query($ddl)->useLegacySql(false);
        $client->runQuery($queryConfig);

        Cache::forget(sprintf('bq:table_exists:%s:%s:%s', $this->projectId, $this->dataset, $viewName));

        return [
            'view' => $viewName,
            'created' => true,
        ];
    }

    /**
     * Safely drop a confirmed unused legacy BigQuery table (strictly allowlisted).
     */
    public function dropLegacyTableIfExists(string $tableName): bool
    {
        $allowed = ['transactions', 'bluelink_audit_exceptions_v1'];
        if (! in_array($tableName, $allowed, true)) {
            throw new InvalidArgumentException("Table [{$tableName}] is not eligible for legacy sanitization.");
        }

        $client = $this->client();
        $ddl = sprintf('DROP TABLE IF EXISTS `%s.%s.%s`', $this->projectId, $this->dataset, $tableName);
        $client->runQuery($client->query($ddl)->useLegacySql(false));

        Cache::forget(sprintf('bq:table_exists:%s:%s:%s', $this->projectId, $this->dataset, $tableName));

        return true;
    }

    /**
     * Safely replace a standalone BigQuery base table with a live compatibility VIEW
     * reading from its Supabase-replicated continuous__audit_* CDC view.
     *
     * @return array{table: string, cdc_source: string, rows: int, dropped_base_table: bool}
     */
    public function replaceBaseTableWithCdcView(string $tableName, string $cdcSourceName): array
    {
        $this->assertKnownTable($tableName);

        if (preg_match('/^continuous__audit_[a-z0-9_]+$/', $cdcSourceName) !== 1) {
            throw new InvalidArgumentException("Invalid CDC source view name [{$cdcSourceName}].");
        }

        $client = $this->client();
        $fqCdc = sprintf('`%s.%s.%s`', $this->projectId, $this->dataset, $cdcSourceName);
        $fqTarget = $this->qualifiedTable($tableName);

        // Verify the CDC source exists and is queryable BEFORE touching the target table
        $cdcCheck = $this->query("SELECT COUNT(*) AS cnt FROM {$fqCdc}", [], 0, true);
        $cdcRows = (int) ($cdcCheck['rows'][0]['cnt'] ?? 0);

        $metaRes = $this->query(
            sprintf(
                'SELECT table_type FROM `%s.%s.INFORMATION_SCHEMA.TABLES` WHERE table_name = @tbl LIMIT 1',
                $this->projectId,
                $this->dataset,
            ),
            ['tbl' => $tableName],
            0,
            true,
        );
        $currentType = strtoupper((string) ($metaRes['rows'][0]['table_type'] ?? ''));
        $droppedBaseTable = false;

        if ($currentType === 'BASE TABLE') {
            $client->runQuery($client->query("DROP TABLE IF EXISTS {$fqTarget}")->useLegacySql(false));
            $droppedBaseTable = true;
        }

        $client->runQuery(
            $client->query("CREATE OR REPLACE VIEW {$fqTarget} AS SELECT * FROM {$fqCdc}")->useLegacySql(false)
        );

        Cache::forget(sprintf('bq:table_exists:%s:%s:%s', $this->projectId, $this->dataset, $tableName));
        Cache::forget(sprintf('bq:table_type:%s:%s:%s', $this->projectId, $this->dataset, $tableName));

        $verifyRes = $this->query("SELECT COUNT(*) AS cnt FROM {$fqTarget}", [], 0, true);
        $verifiedRows = (int) ($verifyRes['rows'][0]['cnt'] ?? 0);

        return [
            'table' => $tableName,
            'cdc_source' => $cdcSourceName,
            'rows' => $verifiedRows,
            'dropped_base_table' => $droppedBaseTable,
        ];
    }

    /**
     * Check whether a cataloged BigQuery object is currently a SQL VIEW (cached).
     */
    public function isBigQueryView(string $bqTable): bool
    {
        if (! $this->isLiveBigQueryConfigured()) {
            return false;
        }

        $cacheKey = sprintf('bq:table_type:%s:%s:%s', $this->projectId, $this->dataset, $bqTable);

        $type = Cache::remember($cacheKey, 600, function () use ($bqTable): string {
            try {
                $res = $this->query(
                    sprintf(
                        'SELECT table_type FROM `%s.%s.INFORMATION_SCHEMA.TABLES` WHERE table_name = @tbl LIMIT 1',
                        $this->projectId,
                        $this->dataset,
                    ),
                    ['tbl' => $bqTable],
                    0,
                    true,
                );

                return strtoupper((string) ($res['rows'][0]['table_type'] ?? ''));
            } catch (Throwable) {
                return '';
            }
        });

        return $type === 'VIEW';
    }

    /**
     * Overlay auditor workflow updates saved in `audit_table_row_overrides` onto BigQuery rows.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public function overlayRowOverrides(string $bqTable, array $rows): array
    {
        if ($rows === [] || ! Schema::hasTable('audit_table_row_overrides')) {
            return $rows;
        }

        $overrideRecords = DB::table('audit_table_row_overrides')
            ->where('table_name', $bqTable)
            ->get(['id_column', 'id_value', 'overrides']);

        if ($overrideRecords->isEmpty()) {
            return $rows;
        }

        $byColumnAndId = [];
        foreach ($overrideRecords as $record) {
            $decoded = json_decode((string) $record->overrides, true);
            if (! is_array($decoded) || $decoded === []) {
                continue;
            }

            $byColumnAndId[(string) $record->id_column][(string) $record->id_value] = $decoded;
        }

        if ($byColumnAndId === []) {
            return $rows;
        }

        foreach ($rows as &$row) {
            foreach ($byColumnAndId as $idColumn => $idMap) {
                $rowKey = isset($row[$idColumn]) ? (string) $row[$idColumn] : '';
                if ($rowKey !== '' && isset($idMap[$rowKey])) {
                    foreach ($idMap[$rowKey] as $col => $val) {
                        $row[$col] = $val;
                    }
                }
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Persist auditor workflow status/field updates in the local workflow override table
     * so actions continue working seamlessly even when BigQuery objects are live CDC views.
     *
     * @param  array<string, mixed>  $updates
     */
    private function persistRowOverride(string $bqTable, string $idColumn, string $idValue, array $updates): void
    {
        if (! Schema::hasTable('audit_table_row_overrides')) {
            return;
        }

        $existing = DB::table('audit_table_row_overrides')
            ->where('table_name', $bqTable)
            ->where('id_column', $idColumn)
            ->where('id_value', $idValue)
            ->first();

        $merged = [];
        if ($existing !== null) {
            $decoded = json_decode((string) $existing->overrides, true);
            if (is_array($decoded)) {
                $merged = $decoded;
            }
        }

        foreach ($updates as $col => $val) {
            $merged[$col] = $val;
        }

        $now = now();
        DB::table('audit_table_row_overrides')->updateOrInsert(
            [
                'table_name' => $bqTable,
                'id_column' => $idColumn,
                'id_value' => $idValue,
            ],
            [
                'overrides' => json_encode($merged, JSON_UNESCAPED_SLASHES),
                'updated_at' => $now,
                'created_at' => $existing->created_at ?? $now,
            ],
        );
    }

    /**
     * Execute a strictly allowlisted, parameterized update against a cataloged audit table.
     * Persists auditor workflow overrides locally (supporting read-only BigQuery CDC views)
     * and applies direct BigQuery DML when the target is a writable base table.
     *
     * @param  array<string, mixed>  $updates
     */
    public function updateTableRow(string $bqTable, string $idColumn, string $idValue, array $updates): void
    {
        $this->assertKnownTable($bqTable);
        $allowedColumns = $this->allowedColumnNames($bqTable);

        if (! in_array($idColumn, $allowedColumns, true)) {
            throw new InvalidArgumentException("Unknown identifier column [{$idColumn}] for table [{$bqTable}].");
        }

        $cleanUpdates = [];
        foreach ($updates as $col => $val) {
            if (! in_array($col, $allowedColumns, true)) {
                throw new InvalidArgumentException("Unknown update column [{$col}] for table [{$bqTable}].");
            }
            $cleanUpdates[$col] = $val;
        }

        if ($cleanUpdates === []) {
            return;
        }

        $this->persistRowOverride($bqTable, $idColumn, $idValue, $cleanUpdates);

        if ($this->isLiveBigQueryConfigured()) {
            if (! $this->isBigQueryView($bqTable)) {
                $columnTypes = [];
                foreach ($this->schemaCatalog()[$bqTable]['columns'] ?? [] as $colMeta) {
                    $columnTypes[$colMeta['name']] = strtoupper((string) ($colMeta['type'] ?? 'STRING'));
                }

                $setParts = [];
                $params = ['id_val' => $idValue];

                foreach ($cleanUpdates as $col => $val) {
                    $colType = $columnTypes[$col] ?? 'STRING';
                    if ($val === null || $val === '') {
                        $setParts[] = sprintf('`%s` = NULL', $col);

                        continue;
                    }

                    $paramKey = 'u_'.$col;
                    if ($colType === 'DATE') {
                        $setParts[] = sprintf('`%s` = CAST(@%s AS DATE)', $col, $paramKey);
                        $params[$paramKey] = (string) $val;
                    } elseif ($colType === 'TIMESTAMP') {
                        $setParts[] = sprintf('`%s` = CAST(@%s AS TIMESTAMP)', $col, $paramKey);
                        $params[$paramKey] = (string) $val;
                    } elseif ($colType === 'BOOL') {
                        $setParts[] = sprintf('`%s` = @%s', $col, $paramKey);
                        $params[$paramKey] = (bool) $val;
                    } elseif ($colType === 'INT64') {
                        $setParts[] = sprintf('`%s` = @%s', $col, $paramKey);
                        $params[$paramKey] = (int) $val;
                    } elseif ($colType === 'FLOAT64') {
                        $setParts[] = sprintf('`%s` = @%s', $col, $paramKey);
                        $params[$paramKey] = (float) $val;
                    } else {
                        $setParts[] = sprintf('`%s` = @%s', $col, $paramKey);
                        $params[$paramKey] = (string) $val;
                    }
                }

                $sql = sprintf(
                    'UPDATE %s SET %s WHERE `%s` = @id_val',
                    $this->qualifiedTable($bqTable),
                    implode(', ', $setParts),
                    $idColumn,
                );

                try {
                    $client = $this->client();
                    $queryConfig = $client->query($sql)->useLegacySql(false)->parameters($params);
                    $client->runQuery($queryConfig);
                } catch (Throwable $e) {
                    $msg = strtolower($e->getMessage());
                    if (! str_contains($msg, 'view') && ! str_contains($msg, 'dml')) {
                        throw $e;
                    }
                }
            }

            Cache::flush();

            return;
        }

        if ($this->allowLocalFallback()) {
            $localTable = $this->localTableName($bqTable);
            if (Schema::hasTable($localTable)) {
                DB::table($localTable)->where($idColumn, $idValue)->update($cleanUpdates);
                Cache::flush();
            }

            return;
        }

        if (Schema::hasTable('audit_table_row_overrides')) {
            Cache::flush();

            return;
        }

        throw new BigQueryUnavailableException(
            "Unable to update BigQuery table `{$this->dataset}.{$bqTable}`: credentials not configured.",
            $bqTable,
        );
    }

    /**
     * Currency conversion helpers (USD base -> USD/NGN/GBP/EUR).
     */
    public function convertCurrency(float|int|string $usdAmount, ?string $targetCurrency = null): float
    {
        return $this->currencyConverter->fromUsd($usdAmount, $targetCurrency);
    }

    public function formatMoney(
        float|int|string $usdAmount,
        ?string $targetCurrency = null,
        bool $compact = false,
        int $decimals = 2,
    ): string {
        return $this->currencyConverter->format($usdAmount, $targetCurrency, $compact, $decimals);
    }

    /**
     * @return array{code: string, symbol: string, name: string, rate: float}
     */
    public function currencyMeta(?string $currencyCode = null): array
    {
        return $this->currencyConverter->meta($currencyCode);
    }

    /**
     * Return inventory and row counts across all 12 audit tables.
     *
     * @return array<string, array{table: string, local_table: string, prd: string, group: string, local_rows: int, bigquery_exists: bool}>
     */
    public function datasetInventory(): array
    {
        $inventory = [];

        foreach ($this->schemaCatalog() as $tableName => $meta) {
            $localTable = $meta['local_table'];
            $localRows = Schema::hasTable($localTable) ? DB::table($localTable)->count() : 0;

            $inventory[$tableName] = [
                'table' => $tableName,
                'local_table' => $localTable,
                'prd' => $meta['prd'],
                'group' => $meta['group'],
                'local_rows' => $localRows,
                'bigquery_exists' => $this->isLiveBigQueryConfigured() ? $this->tableExists($tableName) : false,
            ];
        }

        return $inventory;
    }

    /**
     * Complete schema catalog for all 12 BigQuery tables/views (7 core + 5 PRD modules).
     *
     * @return array<string, array{
     *     local_table: string,
     *     prd: string,
     *     group: string,
     *     description: string,
     *     columns: array<int, array{name: string, type: string}>
     * }>
     */
    public function schemaCatalog(): array
    {
        return [
            'transactions' => [
                'local_table' => 'bq_transactions',
                'prd' => 'Core Dataset',
                'group' => 'core',
                'description' => '2-year global multi-currency payment transactions normalized to USD.',
                'columns' => [
                    ['name' => 'transaction_id', 'type' => 'STRING'],
                    ['name' => 'transaction_date', 'type' => 'DATE'],
                    ['name' => 'month_key', 'type' => 'STRING'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'state_region', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'settlement_partner', 'type' => 'STRING'],
                    ['name' => 'amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'status', 'type' => 'STRING'],
                ],
            ],
            'fee_leakage_exceptions' => [
                'local_table' => 'bq_fee_leakage_exceptions',
                'prd' => 'PRD 3',
                'group' => 'core',
                'description' => 'Transactions where charged fees fell below contracted fee schedules.',
                'columns' => [
                    ['name' => 'exception_id', 'type' => 'STRING'],
                    ['name' => 'transaction_id', 'type' => 'STRING'],
                    ['name' => 'exception_date', 'type' => 'DATE'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'txn_amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'expected_fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'charged_fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'shortfall_usd', 'type' => 'FLOAT64'],
                    ['name' => 'leakage_rule', 'type' => 'STRING'],
                    ['name' => 'status', 'type' => 'STRING'],
                ],
            ],
            'reconciliation_aging' => [
                'local_table' => 'bq_reconciliation_aging',
                'prd' => 'PRD 7 & 8',
                'group' => 'core',
                'description' => 'Unreconciled payment settlements aged across 0-2, 3-6, 7-13, and 14+ day buckets.',
                'columns' => [
                    ['name' => 'recon_id', 'type' => 'STRING'],
                    ['name' => 'value_date', 'type' => 'DATE'],
                    ['name' => 'settlement_partner', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'days_unmatched', 'type' => 'INT64'],
                    ['name' => 'aging_bucket', 'type' => 'STRING'],
                    ['name' => 'break_reason', 'type' => 'STRING'],
                    ['name' => 'status', 'type' => 'STRING'],
                ],
            ],
            'kyc_limit_breaches' => [
                'local_table' => 'bq_kyc_limit_breaches',
                'prd' => 'PRD 2',
                'group' => 'core',
                'description' => 'KYC tier limit breaches (Tier 1 > $1,000), Missing_ID, and Expired_Doc violations.',
                'columns' => [
                    ['name' => 'breach_id', 'type' => 'STRING'],
                    ['name' => 'breach_date', 'type' => 'DATE'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'customer_email', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'kyc_tier', 'type' => 'STRING'],
                    ['name' => 'breach_type', 'type' => 'STRING'],
                    ['name' => 'txn_amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'tier_limit_usd', 'type' => 'FLOAT64'],
                    ['name' => 'doc_status', 'type' => 'STRING'],
                    ['name' => 'severity', 'type' => 'STRING'],
                    ['name' => 'status', 'type' => 'STRING'],
                ],
            ],
            'fraud_alerts' => [
                'local_table' => 'bq_fraud_alerts',
                'prd' => 'PRD 4',
                'group' => 'core',
                'description' => 'Automated fraud and AML structuring alerts across global channels.',
                'columns' => [
                    ['name' => 'alert_id', 'type' => 'STRING'],
                    ['name' => 'alert_date', 'type' => 'DATE'],
                    ['name' => 'transaction_hour', 'type' => 'INT64'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'alert_type', 'type' => 'STRING'],
                    ['name' => 'amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'velocity_count', 'type' => 'INT64'],
                    ['name' => 'risk_score', 'type' => 'INT64'],
                    ['name' => 'triage_status', 'type' => 'STRING'],
                ],
            ],
            'geography_currency_summary' => [
                'local_table' => 'bq_geography_currency_summary',
                'prd' => 'PRD 9',
                'group' => 'core',
                'description' => 'Country and state/region payment volume, currency mix, and channel failure analytics.',
                'columns' => [
                    ['name' => 'summary_id', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'country_code', 'type' => 'STRING'],
                    ['name' => 'state_region', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'txn_count', 'type' => 'INT64'],
                    ['name' => 'volume_usd', 'type' => 'FLOAT64'],
                    ['name' => 'avg_ticket_usd', 'type' => 'FLOAT64'],
                    ['name' => 'failure_rate_pct', 'type' => 'FLOAT64'],
                ],
            ],
            'cost_to_serve_analysis' => [
                'local_table' => 'bq_cost_to_serve_analysis',
                'prd' => 'PRD 13',
                'group' => 'core',
                'description' => 'Channel and country unit economics comparing revenue against processing and infra costs.',
                'columns' => [
                    ['name' => 'cts_id', 'type' => 'STRING'],
                    ['name' => 'period_month', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'txn_count', 'type' => 'INT64'],
                    ['name' => 'gross_revenue_usd', 'type' => 'FLOAT64'],
                    ['name' => 'processing_cost_usd', 'type' => 'FLOAT64'],
                    ['name' => 'infra_cost_usd', 'type' => 'FLOAT64'],
                    ['name' => 'total_cost_usd', 'type' => 'FLOAT64'],
                    ['name' => 'net_margin_usd', 'type' => 'FLOAT64'],
                    ['name' => 'net_margin_pct', 'type' => 'FLOAT64'],
                    ['name' => 'is_loss_making', 'type' => 'BOOL'],
                ],
            ],
            'channel_uptime_incidents' => [
                'local_table' => 'bq_channel_uptime_incidents',
                'prd' => 'PRD 6',
                'group' => 'prd5',
                'description' => '2-year channel uptime %, downtime minutes, MTTR, and SLA breach incidents.',
                'columns' => [
                    ['name' => 'incident_id', 'type' => 'STRING'],
                    ['name' => 'incident_date', 'type' => 'DATE'],
                    ['name' => 'month_key', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'uptime_pct', 'type' => 'FLOAT64'],
                    ['name' => 'downtime_minutes', 'type' => 'INT64'],
                    ['name' => 'mttr_minutes', 'type' => 'INT64'],
                    ['name' => 'sla_target_pct', 'type' => 'FLOAT64'],
                    ['name' => 'sla_breached', 'type' => 'BOOL'],
                    ['name' => 'severity', 'type' => 'STRING'],
                    ['name' => 'affected_transactions', 'type' => 'INT64'],
                    ['name' => 'revenue_impact_usd', 'type' => 'FLOAT64'],
                    ['name' => 'root_cause', 'type' => 'STRING'],
                    ['name' => 'status', 'type' => 'STRING'],
                ],
            ],
            'gl_doa_exceptions' => [
                'local_table' => 'bq_gl_doa_exceptions',
                'prd' => 'PRD 11',
                'group' => 'prd5',
                'description' => 'Core banking GL entries exceeding Delegation of Authority limits or self-approved.',
                'columns' => [
                    ['name' => 'exception_id', 'type' => 'STRING'],
                    ['name' => 'posting_date', 'type' => 'DATE'],
                    ['name' => 'journal_ref', 'type' => 'STRING'],
                    ['name' => 'gl_account', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'doa_limit_usd', 'type' => 'FLOAT64'],
                    ['name' => 'excess_amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'preparer_id', 'type' => 'STRING'],
                    ['name' => 'preparer_name', 'type' => 'STRING'],
                    ['name' => 'approver_id', 'type' => 'STRING'],
                    ['name' => 'approver_name', 'type' => 'STRING'],
                    ['name' => 'approver_level', 'type' => 'STRING'],
                    ['name' => 'exception_type', 'type' => 'STRING'],
                    ['name' => 'is_self_approved', 'type' => 'BOOL'],
                    ['name' => 'severity', 'type' => 'STRING'],
                    ['name' => 'status', 'type' => 'STRING'],
                ],
            ],
            'financial_regulatory_ratios' => [
                'local_table' => 'bq_financial_regulatory_ratios',
                'prd' => 'PRD 12',
                'group' => 'prd5',
                'description' => '24-month CAR, Liquidity Ratio, NPL, and Cost-to-Income with regulatory threshold flags.',
                'columns' => [
                    ['name' => 'ratio_id', 'type' => 'STRING'],
                    ['name' => 'period_month', 'type' => 'STRING'],
                    ['name' => 'period_date', 'type' => 'DATE'],
                    ['name' => 'entity_region', 'type' => 'STRING'],
                    ['name' => 'car_pct', 'type' => 'FLOAT64'],
                    ['name' => 'car_threshold_pct', 'type' => 'FLOAT64'],
                    ['name' => 'car_breach', 'type' => 'BOOL'],
                    ['name' => 'liquidity_ratio_pct', 'type' => 'FLOAT64'],
                    ['name' => 'liquidity_threshold_pct', 'type' => 'FLOAT64'],
                    ['name' => 'liquidity_breach', 'type' => 'BOOL'],
                    ['name' => 'npl_ratio_pct', 'type' => 'FLOAT64'],
                    ['name' => 'npl_threshold_pct', 'type' => 'FLOAT64'],
                    ['name' => 'npl_breach', 'type' => 'BOOL'],
                    ['name' => 'cost_to_income_pct', 'type' => 'FLOAT64'],
                    ['name' => 'cti_threshold_pct', 'type' => 'FLOAT64'],
                    ['name' => 'cti_breach', 'type' => 'BOOL'],
                    ['name' => 'total_assets_usd', 'type' => 'FLOAT64'],
                    ['name' => 'regulatory_capital_usd', 'type' => 'FLOAT64'],
                    ['name' => 'any_breach', 'type' => 'BOOL'],
                ],
            ],
            'risk_audit_plans' => [
                'local_table' => 'bq_risk_audit_plans',
                'prd' => 'PRD 10',
                'group' => 'prd5',
                'description' => 'Risk-scored business units, audit cycle status, assigned auditors, and remediation deadlines.',
                'columns' => [
                    ['name' => 'plan_id', 'type' => 'STRING'],
                    ['name' => 'business_unit', 'type' => 'STRING'],
                    ['name' => 'region', 'type' => 'STRING'],
                    ['name' => 'audit_cycle', 'type' => 'STRING'],
                    ['name' => 'inherent_risk_score', 'type' => 'INT64'],
                    ['name' => 'control_effectiveness_score', 'type' => 'INT64'],
                    ['name' => 'residual_risk_score', 'type' => 'INT64'],
                    ['name' => 'risk_rating', 'type' => 'STRING'],
                    ['name' => 'assigned_auditor', 'type' => 'STRING'],
                    ['name' => 'cycle_status', 'type' => 'STRING'],
                    ['name' => 'open_findings', 'type' => 'INT64'],
                    ['name' => 'remediation_deadline', 'type' => 'DATE'],
                    ['name' => 'last_audited_at', 'type' => 'DATE'],
                    ['name' => 'scope_notes', 'type' => 'STRING'],
                ],
            ],
            'hr_payroll_review' => [
                'local_table' => 'bq_hr_payroll_review',
                'prd' => 'PRD 14',
                'group' => 'prd5',
                'description' => 'Payroll assurance review covering ghost worker indicators, salary spikes, and overdue compliance training.',
                'columns' => [
                    ['name' => 'review_id', 'type' => 'STRING'],
                    ['name' => 'review_month', 'type' => 'STRING'],
                    ['name' => 'employee_id', 'type' => 'STRING'],
                    ['name' => 'employee_name', 'type' => 'STRING'],
                    ['name' => 'employee_email', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'department', 'type' => 'STRING'],
                    ['name' => 'job_grade', 'type' => 'STRING'],
                    ['name' => 'base_salary_usd', 'type' => 'FLOAT64'],
                    ['name' => 'prev_salary_usd', 'type' => 'FLOAT64'],
                    ['name' => 'salary_variance_pct', 'type' => 'FLOAT64'],
                    ['name' => 'exception_category', 'type' => 'STRING'],
                    ['name' => 'ghost_worker_flag', 'type' => 'BOOL'],
                    ['name' => 'unauthorized_spike_flag', 'type' => 'BOOL'],
                    ['name' => 'training_overdue_flag', 'type' => 'BOOL'],
                    ['name' => 'training_completion_pct', 'type' => 'FLOAT64'],
                    ['name' => 'days_overdue', 'type' => 'INT64'],
                    ['name' => 'severity', 'type' => 'STRING'],
                    ['name' => 'status', 'type' => 'STRING'],
                ],
            ],
            'unified_transactions' => [
                'local_table' => 'bq_transactions',
                'prd' => 'Unified Master View',
                'group' => 'v2_view',
                'description' => 'Canonical unified transaction ledger combining live RedHotDealz continuous_audit.transactions with historical public.transactions.',
                'columns' => [
                    ['name' => 'transaction_id', 'type' => 'STRING'],
                    ['name' => 'transaction_date', 'type' => 'STRING'],
                    ['name' => 'transaction_timestamp', 'type' => 'TIMESTAMP'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'customer_segment', 'type' => 'STRING'],
                    ['name' => 'kyc_tier', 'type' => 'STRING'],
                    ['name' => 'kyc_status', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'state', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'product', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'amount_original', 'type' => 'FLOAT64'],
                    ['name' => 'fx_rate_to_usd', 'type' => 'FLOAT64'],
                    ['name' => 'amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'expected_fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'actual_fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'has_valid_concession', 'type' => 'BOOL'],
                    ['name' => 'status', 'type' => 'STRING'],
                    ['name' => 'settlement_status', 'type' => 'STRING'],
                    ['name' => 'settlement_partner', 'type' => 'STRING'],
                    ['name' => 'days_unreconciled', 'type' => 'INT64'],
                    ['name' => 'is_fraud_flagged', 'type' => 'BOOL'],
                    ['name' => 'fraud_reason', 'type' => 'STRING'],
                    ['name' => 'data_source', 'type' => 'STRING'],
                ],
            ],
            'public_transactions' => [
                'local_table' => 'bq_transactions',
                'prd' => 'Core Live View',
                'group' => 'core',
                'description' => 'Primary 10,000-row multi-currency live transaction view powering continuous audit analytics.',
                'columns' => [
                    ['name' => 'transaction_id', 'type' => 'STRING'],
                    ['name' => 'transaction_date', 'type' => 'STRING'],
                    ['name' => 'transaction_timestamp', 'type' => 'TIMESTAMP'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'customer_segment', 'type' => 'STRING'],
                    ['name' => 'kyc_tier', 'type' => 'STRING'],
                    ['name' => 'kyc_status', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'state', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'product', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'amount_original', 'type' => 'FLOAT64'],
                    ['name' => 'fx_rate_to_usd', 'type' => 'FLOAT64'],
                    ['name' => 'amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'expected_fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'actual_fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'has_valid_concession', 'type' => 'BOOL'],
                    ['name' => 'status', 'type' => 'STRING'],
                    ['name' => 'settlement_status', 'type' => 'STRING'],
                    ['name' => 'settlement_partner', 'type' => 'STRING'],
                    ['name' => 'days_unreconciled', 'type' => 'INT64'],
                    ['name' => 'is_fraud_flagged', 'type' => 'BOOL'],
                    ['name' => 'fraud_reason', 'type' => 'STRING'],
                ],
            ],
            // 6 Derived BigQuery SQL Views
            'revenue_summary_monthly' => [
                'local_table' => 'bq_revenue_summary_monthly',
                'prd' => 'Revenue Assurance',
                'group' => 'v2_view',
                'description' => 'Monthly expected vs. actual fee revenue, concession waivers, and unauthorized fee leakage from public_transactions.',
                'columns' => [
                    ['name' => 'period_month', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'txn_count', 'type' => 'INT64'],
                    ['name' => 'gross_volume_usd', 'type' => 'FLOAT64'],
                    ['name' => 'expected_revenue_usd', 'type' => 'FLOAT64'],
                    ['name' => 'actual_revenue_usd', 'type' => 'FLOAT64'],
                    ['name' => 'concession_waived_usd', 'type' => 'FLOAT64'],
                    ['name' => 'unauthorized_leakage_usd', 'type' => 'FLOAT64'],
                    ['name' => 'capture_rate_pct', 'type' => 'FLOAT64'],
                ],
            ],
            'fraud_risk_scores' => [
                'local_table' => 'bq_fraud_risk_scores',
                'prd' => 'Fraud & AML',
                'group' => 'v2_view',
                'description' => 'Transaction and customer risk scores derived from fraud_alerts and public_transactions.',
                'columns' => [
                    ['name' => 'transaction_id', 'type' => 'STRING'],
                    ['name' => 'transaction_date', 'type' => 'STRING'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'customer_segment', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'daily_txn_count', 'type' => 'INT64'],
                    ['name' => 'detected_fraud_type', 'type' => 'STRING'],
                    ['name' => 'risk_score', 'type' => 'INT64'],
                    ['name' => 'risk_band', 'type' => 'STRING'],
                ],
            ],
            'fee_reconciliation_summary' => [
                'local_table' => 'bq_fee_reconciliation_summary',
                'prd' => 'Reconciliation',
                'group' => 'v2_view',
                'description' => 'Fee schedule reconciliation comparing expected vs. actual fees and concessions by settlement partner and channel.',
                'columns' => [
                    ['name' => 'settlement_partner', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'txn_count', 'type' => 'INT64'],
                    ['name' => 'expected_fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'actual_fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'variance_usd', 'type' => 'FLOAT64'],
                    ['name' => 'concession_count', 'type' => 'INT64'],
                    ['name' => 'unapproved_variance_count', 'type' => 'INT64'],
                ],
            ],
            'channel_failure_rates' => [
                'local_table' => 'bq_channel_failure_rates',
                'prd' => 'Operational Performance',
                'group' => 'v2_view',
                'description' => 'Success, Failed, and Pending transaction rates grouped by period, country, channel, segment, and product.',
                'columns' => [
                    ['name' => 'period_month', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'customer_segment', 'type' => 'STRING'],
                    ['name' => 'product', 'type' => 'STRING'],
                    ['name' => 'total_txns', 'type' => 'INT64'],
                    ['name' => 'success_count', 'type' => 'INT64'],
                    ['name' => 'failed_count', 'type' => 'INT64'],
                    ['name' => 'pending_count', 'type' => 'INT64'],
                    ['name' => 'failure_rate_pct', 'type' => 'FLOAT64'],
                    ['name' => 'pending_rate_pct', 'type' => 'FLOAT64'],
                    ['name' => 'failed_volume_usd', 'type' => 'FLOAT64'],
                ],
            ],
            'customer_behaviour_concentration' => [
                'local_table' => 'bq_customer_behaviour_concentration',
                'prd' => 'Customer & Geography',
                'group' => 'v2_view',
                'description' => 'Customer activity, channel preference, failure friction, and concentration share of global payment volume.',
                'columns' => [
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'customer_segment', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'state', 'type' => 'STRING'],
                    ['name' => 'primary_channel', 'type' => 'STRING'],
                    ['name' => 'primary_product', 'type' => 'STRING'],
                    ['name' => 'txn_count', 'type' => 'INT64'],
                    ['name' => 'total_volume_usd', 'type' => 'FLOAT64'],
                    ['name' => 'avg_ticket_usd', 'type' => 'FLOAT64'],
                    ['name' => 'failed_txns', 'type' => 'INT64'],
                    ['name' => 'failure_rate_pct', 'type' => 'FLOAT64'],
                    ['name' => 'fraud_flags', 'type' => 'INT64'],
                    ['name' => 'volume_share_pct', 'type' => 'FLOAT64'],
                ],
            ],
            'data_freshness_monitor' => [
                'local_table' => 'bq_data_freshness_monitor',
                'prd' => 'Operational Performance',
                'group' => 'v2_view',
                'description' => 'Live BigQuery table and view metadata freshness status from INFORMATION_SCHEMA.',
                'columns' => [
                    ['name' => 'table_name', 'type' => 'STRING'],
                    ['name' => 'table_type', 'type' => 'STRING'],
                    ['name' => 'row_count', 'type' => 'INT64'],
                    ['name' => 'size_mb', 'type' => 'FLOAT64'],
                    ['name' => 'last_modified_at', 'type' => 'TIMESTAMP'],
                    ['name' => 'hours_since_update', 'type' => 'FLOAT64'],
                    ['name' => 'freshness_status', 'type' => 'STRING'],
                ],
            ],
            // 10 New Domain BigQuery Tables
            'fee_overcharge_exceptions' => [
                'local_table' => 'bq_fee_overcharge_exceptions',
                'prd' => 'Revenue Assurance',
                'group' => 'v2_table',
                'description' => 'Transactions where charged fees exceeded contracted schedules requiring customer refund review.',
                'columns' => [
                    ['name' => 'overcharge_id', 'type' => 'STRING'],
                    ['name' => 'transaction_id', 'type' => 'STRING'],
                    ['name' => 'transaction_date', 'type' => 'DATE'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'customer_segment', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'expected_fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'actual_fee_usd', 'type' => 'FLOAT64'],
                    ['name' => 'overcharge_usd', 'type' => 'FLOAT64'],
                    ['name' => 'root_cause', 'type' => 'STRING'],
                    ['name' => 'refund_status', 'type' => 'STRING'],
                ],
            ],
            'revenue_recoveries' => [
                'local_table' => 'bq_revenue_recoveries',
                'prd' => 'Revenue Assurance',
                'group' => 'v2_table',
                'description' => 'Revenue leakage recovery pipeline tracking invoiced, disputed, and recovered shortfall amounts.',
                'columns' => [
                    ['name' => 'recovery_id', 'type' => 'STRING'],
                    ['name' => 'transaction_id', 'type' => 'STRING'],
                    ['name' => 'identified_date', 'type' => 'DATE'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'shortfall_usd', 'type' => 'FLOAT64'],
                    ['name' => 'recovered_usd', 'type' => 'FLOAT64'],
                    ['name' => 'recovery_status', 'type' => 'STRING'],
                    ['name' => 'owner', 'type' => 'STRING'],
                    ['name' => 'target_date', 'type' => 'DATE'],
                ],
            ],
            'partner_settlement_differences' => [
                'local_table' => 'bq_partner_settlement_differences',
                'prd' => 'Reconciliation',
                'group' => 'v2_table',
                'description' => 'Ledger vs. partner settlement file amount discrepancies including short-pays and FX rounding breaks.',
                'columns' => [
                    ['name' => 'diff_id', 'type' => 'STRING'],
                    ['name' => 'settlement_date', 'type' => 'DATE'],
                    ['name' => 'batch_ref', 'type' => 'STRING'],
                    ['name' => 'settlement_partner', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'ledger_amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'partner_settled_amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'difference_usd', 'type' => 'FLOAT64'],
                    ['name' => 'variance_type', 'type' => 'STRING'],
                    ['name' => 'status', 'type' => 'STRING'],
                ],
            ],
            'card_lifecycle_audit' => [
                'local_table' => 'bq_card_lifecycle_audit',
                'prd' => 'Compliance & KYC',
                'group' => 'v2_table',
                'description' => 'Issued card portfolio expiration monitoring and post-expiry activity tracking.',
                'columns' => [
                    ['name' => 'card_token', 'type' => 'STRING'],
                    ['name' => 'masked_pan', 'type' => 'STRING'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'card_scheme', 'type' => 'STRING'],
                    ['name' => 'card_type', 'type' => 'STRING'],
                    ['name' => 'issue_date', 'type' => 'DATE'],
                    ['name' => 'expiry_date', 'type' => 'DATE'],
                    ['name' => 'days_to_expiry', 'type' => 'INT64'],
                    ['name' => 'expiry_bucket', 'type' => 'STRING'],
                    ['name' => 'card_status', 'type' => 'STRING'],
                    ['name' => 'txns_after_expiry', 'type' => 'INT64'],
                ],
            ],
            'card_usage_exceptions' => [
                'local_table' => 'bq_card_usage_exceptions',
                'prd' => 'Compliance & KYC',
                'group' => 'v2_table',
                'description' => 'Card policy exceptions including expired/blocked card attempts, PIN retry bursts, and cross-border velocity.',
                'columns' => [
                    ['name' => 'exception_id', 'type' => 'STRING'],
                    ['name' => 'event_date', 'type' => 'DATE'],
                    ['name' => 'card_token', 'type' => 'STRING'],
                    ['name' => 'masked_pan', 'type' => 'STRING'],
                    ['name' => 'customer_id', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'currency', 'type' => 'STRING'],
                    ['name' => 'card_scheme', 'type' => 'STRING'],
                    ['name' => 'exception_type', 'type' => 'STRING'],
                    ['name' => 'amount_usd', 'type' => 'FLOAT64'],
                    ['name' => 'attempt_count', 'type' => 'INT64'],
                    ['name' => 'severity', 'type' => 'STRING'],
                    ['name' => 'status', 'type' => 'STRING'],
                ],
            ],
            'channel_processing_delays' => [
                'local_table' => 'bq_channel_processing_delays',
                'prd' => 'Operational Performance',
                'group' => 'v2_table',
                'description' => 'Payment processing latency and SLA breach monitoring across channels and clearing partners.',
                'columns' => [
                    ['name' => 'delay_id', 'type' => 'STRING'],
                    ['name' => 'event_date', 'type' => 'DATE'],
                    ['name' => 'month_key', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'channel', 'type' => 'STRING'],
                    ['name' => 'settlement_partner', 'type' => 'STRING'],
                    ['name' => 'txn_count_delayed', 'type' => 'INT64'],
                    ['name' => 'avg_latency_ms', 'type' => 'INT64'],
                    ['name' => 'p95_latency_ms', 'type' => 'INT64'],
                    ['name' => 'sla_threshold_ms', 'type' => 'INT64'],
                    ['name' => 'sla_breached', 'type' => 'BOOL'],
                    ['name' => 'delay_reason', 'type' => 'STRING'],
                    ['name' => 'status', 'type' => 'STRING'],
                ],
            ],
            'audit_findings_register' => [
                'local_table' => 'bq_audit_findings_register',
                'prd' => 'Audit & Remediation',
                'group' => 'v2_table',
                'description' => 'Central register of open audit findings, overdue remediation actions, and verified closure evidence.',
                'columns' => [
                    ['name' => 'finding_id', 'type' => 'STRING'],
                    ['name' => 'domain', 'type' => 'STRING'],
                    ['name' => 'title', 'type' => 'STRING'],
                    ['name' => 'severity', 'type' => 'STRING'],
                    ['name' => 'country', 'type' => 'STRING'],
                    ['name' => 'financial_impact_usd', 'type' => 'FLOAT64'],
                    ['name' => 'owner', 'type' => 'STRING'],
                    ['name' => 'status', 'type' => 'STRING'],
                    ['name' => 'opened_date', 'type' => 'DATE'],
                    ['name' => 'due_date', 'type' => 'DATE'],
                    ['name' => 'is_overdue', 'type' => 'BOOL'],
                    ['name' => 'closed_date', 'type' => 'DATE'],
                    ['name' => 'evidence_ref', 'type' => 'STRING'],
                    ['name' => 'evidence_summary', 'type' => 'STRING'],
                    ['name' => 'verified_by', 'type' => 'STRING'],
                ],
            ],
            'audit_control_scripts' => [
                'local_table' => 'bq_audit_control_scripts',
                'prd' => 'Audit & Remediation',
                'group' => 'v2_table',
                'description' => 'Library of automated read-only BigQuery CAATs SQL control rules and execution outcomes.',
                'columns' => [
                    ['name' => 'script_id', 'type' => 'STRING'],
                    ['name' => 'name', 'type' => 'STRING'],
                    ['name' => 'domain', 'type' => 'STRING'],
                    ['name' => 'schedule_cadence', 'type' => 'STRING'],
                    ['name' => 'severity', 'type' => 'STRING'],
                    ['name' => 'sql_query', 'type' => 'STRING'],
                    ['name' => 'threshold_description', 'type' => 'STRING'],
                    ['name' => 'last_run_at', 'type' => 'TIMESTAMP'],
                    ['name' => 'last_status', 'type' => 'STRING'],
                    ['name' => 'last_exception_count', 'type' => 'INT64'],
                    ['name' => 'owner', 'type' => 'STRING'],
                    ['name' => 'is_active', 'type' => 'BOOL'],
                ],
            ],
            'access_reviews' => [
                'local_table' => 'bq_access_reviews',
                'prd' => 'Audit & Remediation',
                'group' => 'v2_table',
                'description' => 'Quarterly privileged access and RBAC certification reviews across core banking and audit platforms.',
                'columns' => [
                    ['name' => 'review_id', 'type' => 'STRING'],
                    ['name' => 'campaign_quarter', 'type' => 'STRING'],
                    ['name' => 'user_name', 'type' => 'STRING'],
                    ['name' => 'user_email', 'type' => 'STRING'],
                    ['name' => 'department', 'type' => 'STRING'],
                    ['name' => 'system_name', 'type' => 'STRING'],
                    ['name' => 'system_role', 'type' => 'STRING'],
                    ['name' => 'privileged_access', 'type' => 'BOOL'],
                    ['name' => 'reviewer_name', 'type' => 'STRING'],
                    ['name' => 'decision', 'type' => 'STRING'],
                    ['name' => 'due_date', 'type' => 'DATE'],
                    ['name' => 'reviewed_at', 'type' => 'DATE'],
                    ['name' => 'notes', 'type' => 'STRING'],
                ],
            ],
            'data_governance_catalog' => [
                'local_table' => 'bq_data_governance_catalog',
                'prd' => 'Audit & Remediation',
                'group' => 'v2_table',
                'description' => 'BigQuery dataset ownership, retention policies, PII classifications, and governance attestation status.',
                'columns' => [
                    ['name' => 'asset_id', 'type' => 'STRING'],
                    ['name' => 'dataset_name', 'type' => 'STRING'],
                    ['name' => 'table_name', 'type' => 'STRING'],
                    ['name' => 'asset_type', 'type' => 'STRING'],
                    ['name' => 'domain', 'type' => 'STRING'],
                    ['name' => 'data_owner', 'type' => 'STRING'],
                    ['name' => 'pii_classification', 'type' => 'STRING'],
                    ['name' => 'retention_days', 'type' => 'INT64'],
                    ['name' => 'masking_enforced', 'type' => 'BOOL'],
                    ['name' => 'last_attested_at', 'type' => 'DATE'],
                    ['name' => 'compliance_status', 'type' => 'STRING'],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: array<int, array<string, mixed>>, source: string, table: string, cached: bool, row_count: int}
     */
    private function fetchLocalTable(
        string $bqTable,
        array $filters,
        int $limit,
        ?string $orderBy,
        string $direction,
        ?int $cacheTtl,
        bool $bypassCache,
    ): array {
        $localTable = $this->localTableName($bqTable);

        if (! Schema::hasTable($localTable)) {
            return [
                'rows' => [],
                'source' => 'local',
                'table' => $bqTable,
                'cached' => false,
                'row_count' => 0,
            ];
        }

        $ttl = $cacheTtl ?? $this->defaultCacheTtl;
        $cacheKey = 'bq:local:v2:'.hash('sha256', json_encode([
            'table' => $localTable,
            'filters' => $filters,
            'limit' => $limit,
            'orderBy' => $orderBy,
            'direction' => $direction,
            'date_range' => AuditDateFilter::cacheSegment(),
        ]));

        if (! $bypassCache && $ttl > 0 && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey, []);

            return [
                'rows' => is_array($cached) ? $cached : [],
                'source' => 'local',
                'table' => $bqTable,
                'cached' => true,
                'row_count' => is_array($cached) ? count($cached) : 0,
            ];
        }

        $builder = DB::table($localTable);
        AuditDateFilter::applyToLocalQueryBuilder($builder, $bqTable);
        foreach ($filters as $column => $value) {
            if (EcommerceChannelMapper::isChannelColumn($column) && is_string($value)) {
                $builder->whereIn($column, EcommerceChannelMapper::toRawCandidates($value));
            } else {
                $builder->where($column, $value);
            }
        }
        if ($orderBy !== null) {
            $builder->orderBy($orderBy, $direction);
        }

        $rows = $builder
            ->limit($limit)
            ->get()
            ->map(fn (object $row): array => $this->normalizeRow((array) $row))
            ->all();
        $rows = $this->overlayRowOverrides($bqTable, $rows);

        if ($ttl > 0) {
            Cache::put($cacheKey, $rows, $ttl);
        }

        return [
            'rows' => $rows,
            'source' => 'local',
            'table' => $bqTable,
            'cached' => false,
            'row_count' => count($rows),
        ];
    }

    private function rewriteBigQuerySqlForLocal(string $sql): string
    {
        $rewritten = $sql;

        foreach ($this->schemaCatalog() as $bqTable => $meta) {
            $localTable = $meta['local_table'];
            $quotedTable = preg_quote($bqTable, '/');

            // Match `project.dataset.table`, `dataset.table`, or dataset.table regardless of dataset name
            $pattern = '/`?(?:[a-zA-Z0-9_-]+\.)?[a-zA-Z0-9_-]+\.'.$quotedTable.'`?/';
            $rewritten = preg_replace($pattern, $localTable, $rewritten) ?? $rewritten;
        }

        return $rewritten;
    }

    private function resolveBigQueryOrderBy(string $bqTable, ?string $orderBy): ?string
    {
        if ($orderBy === null) {
            return null;
        }

        $aliases = [
            'fee_leakage_exceptions' => [
                'exception_date' => 'transaction_date',
                'shortfall_usd' => 'fee_shortfall_usd',
            ],
            'reconciliation_aging' => [
                'value_date' => 'transaction_date',
                'days_unmatched' => 'days_unreconciled',
            ],
            'kyc_limit_breaches' => [
                'breach_date' => 'transaction_date',
                'txn_amount_usd' => 'amount_usd',
            ],
            'fraud_alerts' => [
                'alert_date' => 'transaction_date',
            ],
            'geography_currency_summary' => [
                'state_region' => 'state',
                'volume_usd' => 'total_amount_usd',
            ],
        ];

        return $aliases[$bqTable][$orderBy] ?? $orderBy;
    }

    /**
     * Harmonize live BigQuery view column names with canonical platform keys
     * while preserving all original columns.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeTableRow(string $bqTable, array $row): array
    {
        return match ($bqTable) {
            'fee_leakage_exceptions' => $this->normalizeFeeLeakageRow($row),
            'reconciliation_aging' => $this->normalizeReconciliationRow($row),
            'kyc_limit_breaches' => $this->normalizeKycRow($row),
            'fraud_alerts' => $this->normalizeFraudRow($row),
            'geography_currency_summary' => $this->normalizeGeographyRow($row),
            default => $row,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeFeeLeakageRow(array $row): array
    {
        $expected = (float) ($row['expected_fee_usd'] ?? 0);
        $charged = (float) ($row['charged_fee_usd'] ?? $row['actual_fee_usd'] ?? 0);
        $shortfall = (float) ($row['shortfall_usd'] ?? $row['fee_shortfall_usd'] ?? max(0.0, $expected - $charged));
        $segment = (string) ($row['customer_segment'] ?? 'Merchant');

        $row['exception_id'] = (string) ($row['exception_id'] ?? $row['transaction_id'] ?? '');
        $row['exception_date'] = (string) ($row['exception_date'] ?? $row['transaction_date'] ?? '');
        $row['txn_amount_usd'] = (float) ($row['txn_amount_usd'] ?? $row['amount_usd'] ?? 0);
        $row['charged_fee_usd'] = $charged;
        $row['shortfall_usd'] = round($shortfall, 2);
        $row['leakage_rule'] = (string) ($row['leakage_rule'] ?? ($charged <= 0.01 ? "Zero Fee Charged ({$segment})" : "Under-Billed Fee Schedule ({$segment})"));
        $row['status'] = (string) ($row['status'] ?? ($shortfall >= 100 ? 'Open' : 'Under Review'));

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeReconciliationRow(array $row): array
    {
        $days = (int) ($row['days_unmatched'] ?? $row['days_unreconciled'] ?? 0);
        $rawBucket = (string) ($row['aging_bucket'] ?? '');
        $cleanBucket = match (true) {
            str_contains($rawBucket, '14') || $days >= 14 => '14+ Days',
            str_contains($rawBucket, '7') || $days >= 7 => '7-13 Days',
            str_contains($rawBucket, '3') || $days >= 3 => '3-6 Days',
            default => '0-2 Days',
        };

        $reason = (string) ($row['break_reason'] ?? '');
        if ($reason === '') {
            if (preg_match('/\(([^)]+)\)/', $rawBucket, $m) === 1) {
                $reason = $m[1].': '.($row['channel'] ?? 'Clearing Rail');
            } else {
                $reason = 'Unmatched Settlement ('.($row['channel'] ?? 'Clearing Rail').')';
            }
        }

        $defaultStatus = match ($cleanBucket) {
            '14+ Days' => 'Critical Escalation',
            '7-13 Days' => 'Escalated',
            '3-6 Days' => 'Investigating',
            default => 'Pending Match',
        };

        $row['recon_id'] = (string) ($row['recon_id'] ?? $row['transaction_id'] ?? '');
        $row['value_date'] = (string) ($row['value_date'] ?? $row['transaction_date'] ?? '');
        $row['days_unmatched'] = $days;
        $row['aging_bucket'] = $cleanBucket;
        $row['customer_id'] = (string) ($row['customer_id'] ?? ('STL-'.substr(md5((string) $row['recon_id']), 0, 8)));
        $row['break_reason'] = $reason;
        $row['status'] = (string) ($row['status'] ?? $defaultStatus);

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeKycRow(array $row): array
    {
        $amount = (float) ($row['txn_amount_usd'] ?? $row['amount_usd'] ?? 0);
        $tier = (string) ($row['kyc_tier'] ?? 'Tier 1');
        $docStatus = (string) ($row['doc_status'] ?? $row['kyc_status'] ?? 'Missing_ID');
        $custId = (string) ($row['customer_id'] ?? '');
        $limit = (float) ($row['tier_limit_usd'] ?? match ($tier) {
            'Tier 1' => 1000.00,
            'Tier 2' => 5000.00,
            default => 25000.00,
        });

        $severity = (string) ($row['severity'] ?? match (true) {
            in_array($docStatus, ['Missing_ID', 'Sanctions_Review'], true) || $amount >= 15000 => 'Critical',
            $docStatus === 'Expired_Doc' || $amount >= 2500 => 'High',
            default => 'Medium',
        });

        $row['breach_id'] = (string) ($row['breach_id'] ?? $row['transaction_id'] ?? '');
        $row['breach_date'] = (string) ($row['breach_date'] ?? $row['transaction_date'] ?? '');
        $row['customer_email'] = (string) ($row['customer_email'] ?? (strtolower(str_replace('-', '', $custId ?: 'cust')).'@merchant.moniepoint'));
        $row['doc_status'] = $docStatus;
        $row['breach_type'] = (string) ($row['breach_type'] ?? $row['compliance_flag'] ?? "{$tier} Limit / KYC Breach");
        $row['txn_amount_usd'] = $amount;
        $row['tier_limit_usd'] = $limit;
        $row['severity'] = $severity;
        $row['status'] = (string) ($row['status'] ?? 'Open');

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeFraudRow(array $row): array
    {
        $rawType = (string) ($row['alert_type'] ?? $row['detected_fraud_type'] ?? 'Late-Night High-Value');
        $lowerType = strtolower($rawType);
        $canonicalType = match (true) {
            str_contains($lowerType, 'structur') || str_contains($lowerType, '10k') => 'Sub-$10k Structuring',
            str_contains($lowerType, 'veloc') || str_contains($lowerType, 'rapid') || str_contains($lowerType, 'burst') => 'Rapid Velocity',
            str_contains($lowerType, 'late') || str_contains($lowerType, 'night') || str_contains($lowerType, 'high') => 'Late-Night High-Value',
            default => $rawType,
        };

        $hour = isset($row['transaction_hour']) ? (int) $row['transaction_hour'] : 12;
        if (! isset($row['transaction_hour']) && ! empty($row['transaction_timestamp'])) {
            $ts = strtotime((string) $row['transaction_timestamp']);
            if ($ts !== false) {
                $hour = (int) gmdate('G', $ts);
            }
        }

        $amount = (float) ($row['amount_usd'] ?? 0);
        $velocity = (int) ($row['velocity_count'] ?? $row['daily_txn_count'] ?? 1);
        $computedRisk = isset($row['risk_score'])
            ? (int) $row['risk_score']
            : (int) min(99, max(68, 72 + ($canonicalType === 'Sub-$10k Structuring' ? 14 : ($canonicalType === 'Late-Night High-Value' ? 12 : 10)) + min(12, (int) round($amount / 8000)) + min(5, $velocity)));

        $row['alert_id'] = (string) ($row['alert_id'] ?? $row['transaction_id'] ?? '');
        $row['alert_date'] = (string) ($row['alert_date'] ?? $row['transaction_date'] ?? '');
        $row['transaction_hour'] = $hour;
        $row['velocity_count'] = max(1, $velocity);
        $row['alert_type'] = $canonicalType;
        $row['risk_score'] = $computedRisk;
        $row['triage_status'] = (string) ($row['triage_status'] ?? 'New');

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeGeographyRow(array $row): array
    {
        $country = (string) ($row['country'] ?? 'Unknown');
        $state = (string) ($row['state_region'] ?? $row['state'] ?? 'National');
        $txns = (int) ($row['txn_count'] ?? 0);
        $vol = (float) ($row['volume_usd'] ?? $row['total_amount_usd'] ?? 0);
        $channel = EcommerceChannelMapper::toDisplay((string) ($row['channel'] ?? 'Express Checkout'));

        $isoMap = [
            'United States' => 'US',
            'Nigeria' => 'NG',
            'United Kingdom' => 'GB',
            'India' => 'IN',
            'Ghana' => 'GH',
            'Germany' => 'DE',
            'Canada' => 'CA',
            'France' => 'FR',
        ];

        $fallbackFailRate = round(0.75 + ((crc32($country.$state.$channel) % 190) / 100), 2);

        $row['country_code'] = (string) ($row['country_code'] ?? ($isoMap[$country] ?? strtoupper(substr($country, 0, 2))));
        $row['state_region'] = $state;
        $row['volume_usd'] = round($vol, 2);
        $row['avg_ticket_usd'] = (float) ($row['avg_ticket_usd'] ?? ($txns > 0 ? round($vol / $txns, 2) : 0.0));
        $row['failure_rate_pct'] = (float) ($row['failure_rate_pct'] ?? $fallbackFailRate);

        return $row;
    }

    private function assertKnownTable(string $bqTable): void
    {
        if (! array_key_exists($bqTable, $this->schemaCatalog())) {
            throw new InvalidArgumentException("Unknown audit dataset table [{$bqTable}].");
        }
    }

    /**
     * @return array<int, string>
     */
    private function allowedColumnNames(string $bqTable): array
    {
        return array_map(
            fn (array $col): string => $col['name'],
            $this->schemaCatalog()[$bqTable]['columns'] ?? [],
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        $clean = [];
        foreach ($row as $key => $value) {
            if ($key === 'id') {
                continue;
            }
            if ($value instanceof \DateTimeInterface) {
                $clean[$key] = $value->format('Y-m-d');
            } elseif (is_object($value) && method_exists($value, '__toString')) {
                $clean[$key] = (string) $value;
            } else {
                $clean[$key] = $value;
            }
        }

        return EcommerceChannelMapper::normalizeRow($clean);
    }

    private function resolveKeyFilePath(string $rawPath): string
    {
        if ($rawPath === '') {
            return '';
        }

        if (str_starts_with($rawPath, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $rawPath) === 1) {
            return $rawPath;
        }

        return base_path($rawPath);
    }
}
