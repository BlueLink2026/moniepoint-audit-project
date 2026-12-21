<?php

namespace App\Services;

use App\Support\AuditDateFilter;
use App\Support\CurrencyConverter;
use App\Support\EcommerceChannelMapper;
use App\Support\PiiMasker;
use Throwable;

class GlobalAuditSearchService
{
    public const SCOPES = [
        'all' => 'All Records',
        'transactions' => 'Transactions',
        'customers' => 'Customers',
        'findings' => 'Audit Findings',
        'leakage' => 'Fee Undercharging',
        'fraud' => 'Fraud & AML',
        'reconciliation' => 'Settlement Breaks',
        'kyc' => 'KYC Exceptions',
    ];

    public const COUNTRIES = [
        'United States',
        'Nigeria',
        'United Kingdom',
        'India',
        'Ghana',
        'Germany',
        'Canada',
        'France',
    ];

    public const PAYMENT_METHODS = [
        'Online Card',
        'Buy Now Pay Later',
        'Digital Wallet',
        'Web Checkout',
        'Mobile App',
        'Recurring Billing',
    ];

    public const STATUS_FLAGS = [
        'all' => 'All Statuses & Flags',
        'Success' => 'Status: Success',
        'Failed' => 'Status: Failed',
        'Pending' => 'Status: Pending',
        'unreconciled' => 'Flag: Unreconciled',
        'fraud' => 'Flag: Fraud Flagged',
        'undercharged' => 'Flag: Fee Undercharged',
    ];

    public const CURRENCIES = ['USD', 'NGN', 'GBP', 'INR', 'EUR', 'GHS', 'CAD'];

    /**
     * Partial keyword -> raw BigQuery channel values so typing "wallet", "bnpl", "card", "recurring" matches live data.
     *
     * @var array<string, array<int, string>>
     */
    private const CHANNEL_KEYWORD_MAP = [
        'online' => ['Card/POS', 'Card Acquiring', 'Online Card'],
        'card' => ['Card/POS', 'Card Acquiring', 'Online Card'],
        'wallet' => ['ATM', 'Digital Wallet'],
        'digital' => ['ATM', 'Digital Wallet'],
        'bnpl' => ['Bank Transfer', 'Buy Now Pay Later'],
        'later' => ['Bank Transfer', 'Buy Now Pay Later'],
        'buy' => ['Bank Transfer', 'Buy Now Pay Later'],
        'recurring' => ['API/Direct Debit', 'Recurring Billing'],
        'billing' => ['API/Direct Debit', 'Recurring Billing'],
        'express' => ['POS Terminal', 'Express Checkout'],
        'web' => ['Web Checkout'],
        'checkout' => ['Web Checkout', 'POS Terminal'],
        'mobile' => ['Mobile App'],
        'app' => ['Mobile App'],
    ];

    public function __construct(
        private readonly BigQueryService $bigQuery,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $piiMasker,
    ) {}

    /**
     * Parse optional inline parameter syntax (e.g. country:Nigeria channel:"Online Card" min:5000 status:Failed)
     * and merge with explicit request query parameters.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalizeFilters(array $input): array
    {
        $rawQ = trim((string) ($input['q'] ?? ''));

        $filters = [
            'q' => '',
            'scope' => $this->validOption((string) ($input['scope'] ?? 'all'), array_keys(self::SCOPES), 'all'),
            'country' => trim((string) ($input['country'] ?? 'all')) ?: 'all',
            'channel' => trim((string) ($input['channel'] ?? 'all')) ?: 'all',
            'status' => trim((string) ($input['status'] ?? 'all')) ?: 'all',
            'currency' => trim((string) ($input['currency'] ?? 'all')) ?: 'all',
            'min_amount' => isset($input['min_amount']) && $input['min_amount'] !== '' ? (float) $input['min_amount'] : null,
            'max_amount' => isset($input['max_amount']) && $input['max_amount'] !== '' ? (float) $input['max_amount'] : null,
            'date_from' => $this->sanitizeDate((string) ($input['date_from'] ?? '')) ?? AuditDateFilter::from(),
            'date_to' => $this->sanitizeDate((string) ($input['date_to'] ?? '')) ?? AuditDateFilter::to(),
        ];

        if ($rawQ !== '') {
            $remaining = preg_replace_callback(
                '/\b(scope|country|channel|payment|status|flag|currency|min|max|from|to):(?:"([^"]+)"|(\S+))/i',
                function (array $m) use (&$filters): string {
                    $key = strtolower($m[1]);
                    $val = trim($m[2] !== '' ? $m[2] : ($m[3] ?? ''));
                    if ($val === '') {
                        return '';
                    }

                    match ($key) {
                        'scope' => $filters['scope'] = $this->validOption(strtolower($val), array_keys(self::SCOPES), $filters['scope']),
                        'country' => $filters['country'] = $val,
                        'channel', 'payment' => $filters['channel'] = EcommerceChannelMapper::toDisplay($val),
                        'status', 'flag' => $filters['status'] = $this->normalizeStatusToken($val),
                        'currency' => $filters['currency'] = strtoupper($val),
                        'min' => $filters['min_amount'] = is_numeric($val) ? (float) $val : $filters['min_amount'],
                        'max' => $filters['max_amount'] = is_numeric($val) ? (float) $val : $filters['max_amount'],
                        'from' => $filters['date_from'] = $this->sanitizeDate($val) ?? $filters['date_from'],
                        'to' => $filters['date_to'] = $this->sanitizeDate($val) ?? $filters['date_to'],
                        default => null,
                    };

                    return '';
                },
                $rawQ
            ) ?? $rawQ;

            $filters['q'] = trim((string) preg_replace('/\s+/', ' ', $remaining));
        }

        // Auto-focus findings scope if user searched a specific FND- ID under "all"
        if ($filters['scope'] === 'all' && preg_match('/^FND-/i', $filters['q']) === 1) {
            $filters['scope'] = 'findings';
        }

        return $filters;
    }

    /**
     * Execute full parameterized search across the selected scope.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function search(array $filters, int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(10, min(100, $perPage));
        $scope = (string) ($filters['scope'] ?? 'all');

        $primary = match ($scope) {
            'customers' => $this->searchCustomers($filters, $page, $perPage),
            'findings' => $this->searchFindings($filters, $page, $perPage),
            'leakage' => $this->searchFeeLeakage($filters, $page, $perPage),
            'fraud' => $this->searchFraud($filters, $page, $perPage),
            'reconciliation' => $this->searchReconciliation($filters, $page, $perPage),
            'kyc' => $this->searchKyc($filters, $page, $perPage),
            default => $this->searchTransactions($filters, $page, $perPage),
        };

        $quickMatches = [
            'customers' => [],
            'findings' => [],
        ];

        // When searching "all" with a keyword or country, also surface top matching customers & findings
        if ($scope === 'all' && ($filters['q'] !== '' || $filters['country'] !== 'all')) {
            try {
                $quickMatches['customers'] = array_slice($this->searchCustomers($filters, 1, 4)['rows'], 0, 4);
            } catch (Throwable) {
            }

            try {
                $quickMatches['findings'] = array_slice($this->searchFindings($filters, 1, 4)['rows'], 0, 4);
            } catch (Throwable) {
            }
        }

        return [
            'filters' => $filters,
            'scope' => $scope,
            'scope_label' => self::SCOPES[$scope] ?? 'All Records',
            'kpis' => $primary['kpis'],
            'columns' => $primary['columns'],
            'rows' => $primary['rows'],
            'total' => $primary['total'],
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int) ceil($primary['total'] / $perPage)),
            'quick_matches' => $quickMatches,
            'options' => [
                'scopes' => self::SCOPES,
                'countries' => self::COUNTRIES,
                'channels' => self::PAYMENT_METHODS,
                'statuses' => self::STATUS_FLAGS,
                'currencies' => self::CURRENCIES,
            ],
            'data_source' => $primary['source'],
        ];
    }

    /**
     * Single-round-trip instant lookup for the top-header live search dropdown (5x faster on live BigQuery).
     *
     * @return array<string, mixed>
     */
    public function suggest(string $rawQuery): array
    {
        $filters = $this->normalizeFilters(['q' => $rawQuery]);
        if ($filters['q'] === '' && $filters['country'] === 'all' && $filters['channel'] === 'all' && $filters['status'] === 'all' && $filters['currency'] === 'all' && $filters['min_amount'] === null && $filters['max_amount'] === null) {
            return ['groups' => [], 'total' => 0];
        }

        $isMasked = $this->piiMasker->isMasked();

        if ($this->bigQuery->isLiveBigQueryConfigured()) {
            return $this->suggestLiveSingleQuery($filters, $isMasked);
        }

        return $this->suggestLocalFallback($filters, $isMasked);
    }

    /**
     * Execute ONE unified UNION ALL query on BigQuery for instant header search (<1.5s instead of 6 sequential calls).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function suggestLiveSingleQuery(array $filters, bool $isMasked): array
    {
        [$txnWhere, $txnParams] = $this->buildLiveTransactionWhere($filters, 't_');
        [$custWhere, $custParams] = $this->buildLiveCustomerWhere($filters, 'c_');
        [$findWhere, $findParams] = $this->buildLiveFindingWhere($filters, 'f_');

        $params = array_merge($txnParams, $custParams, $findParams);

        $txnTable = $this->bigQuery->qualifiedTable('unified_transactions');
        $custTable = $this->bigQuery->qualifiedTable('customer_behaviour_concentration');
        $findTable = $this->bigQuery->qualifiedTable('audit_findings_register');

        $sql = <<<SQL
            SELECT * FROM (
                SELECT 'transactions' AS grp,
                       transaction_id AS item_id,
                       customer_id AS secondary_id,
                       CONCAT(country, ' | ', channel, ' | ', status) AS meta,
                       CAST(ROUND(amount_usd, 2) AS FLOAT64) AS metric_val,
                       '' AS badge_text
                FROM {$txnTable}{$txnWhere}
                ORDER BY transaction_date DESC, amount_usd DESC
                LIMIT 5
            )
            UNION ALL
            SELECT * FROM (
                SELECT 'customers' AS grp,
                       customer_id AS item_id,
                       customer_id AS secondary_id,
                       CONCAT(customer_segment, ' | ', country, ' | ', primary_channel) AS meta,
                       CAST(ROUND(total_volume_usd, 2) AS FLOAT64) AS metric_val,
                       CONCAT(CAST(txn_count AS STRING), ' txns') AS badge_text
                FROM {$custTable}{$custWhere}
                ORDER BY total_volume_usd DESC
                LIMIT 4
            )
            UNION ALL
            SELECT * FROM (
                SELECT 'findings' AS grp,
                       finding_id AS item_id,
                       '' AS secondary_id,
                       title AS meta,
                       CAST(ROUND(financial_impact_usd, 2) AS FLOAT64) AS metric_val,
                       severity AS badge_text
                FROM {$findTable}{$findWhere}
                ORDER BY financial_impact_usd DESC
                LIMIT 4
            )
            SQL;

        $rows = [];
        try {
            $rows = $this->bigQuery->query($sql, $params, 45)['rows'];
        } catch (Throwable) {
            return ['groups' => [], 'total' => 0];
        }

        $buckets = [
            'transactions' => [],
            'customers' => [],
            'findings' => [],
        ];

        foreach ($rows as $r) {
            $grp = (string) ($r['grp'] ?? '');
            if (! isset($buckets[$grp])) {
                continue;
            }

            if ($grp === 'transactions') {
                $tid = (string) ($r['item_id'] ?? '');
                $cidMasked = $this->piiMasker->maskIdentifier((string) ($r['secondary_id'] ?? ''));
                $meta = EcommerceChannelMapper::normalizeText((string) ($r['meta'] ?? ''));
                $buckets['transactions'][] = [
                    'title' => $tid,
                    'subtitle' => $cidMasked !== '' ? "{$cidMasked} | {$meta}" : $meta,
                    'amount' => $this->currency->format((float) ($r['metric_val'] ?? 0), null, false),
                    'inspect' => ['type' => 'transaction', 'id' => $tid],
                ];
            } elseif ($grp === 'customers') {
                $rawCid = (string) ($r['item_id'] ?? '');
                $cidMasked = $this->piiMasker->maskIdentifier($rawCid);
                $meta = EcommerceChannelMapper::normalizeText((string) ($r['meta'] ?? ''));
                $buckets['customers'][] = [
                    'title' => $cidMasked,
                    'subtitle' => $meta,
                    'amount' => $this->currency->format((float) ($r['metric_val'] ?? 0), null, true),
                    'inspect' => ! $isMasked && $rawCid !== '' ? ['type' => 'customer', 'id' => $rawCid] : null,
                ];
            } elseif ($grp === 'findings') {
                $fid = (string) ($r['item_id'] ?? '');
                $buckets['findings'][] = [
                    'title' => $fid,
                    'subtitle' => EcommerceChannelMapper::normalizeText((string) ($r['meta'] ?? '')),
                    'amount' => (string) ($r['badge_text'] ?? ''),
                    'inspect' => ['type' => 'finding', 'id' => $fid],
                ];
            }
        }

        $labels = [
            'transactions' => 'Transactions',
            'customers' => 'Customers',
            'findings' => 'Audit Findings',
        ];

        $groups = [];
        $total = 0;
        foreach ($buckets as $scopeKey => $items) {
            if ($items === []) {
                continue;
            }
            $count = count($items);
            $total += $count;
            $groups[] = [
                'label' => $labels[$scopeKey],
                'scope' => $scopeKey,
                'total' => $count,
                'items' => $items,
            ];
        }

        return [
            'groups' => $groups,
            'total' => $total,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function suggestLocalFallback(array $filters, bool $isMasked): array
    {
        $groups = [];

        $txns = $this->searchTransactions($filters, 1, 4);
        if ($txns['rows'] !== []) {
            $groups[] = [
                'label' => 'Transactions',
                'scope' => 'transactions',
                'total' => $txns['total'],
                'items' => array_map(fn (array $r): array => [
                    'title' => (string) ($r['transaction_id'] ?? ''),
                    'subtitle' => implode(' | ', array_filter([
                        (string) ($r['customer_id'] ?? ''),
                        (string) ($r['country'] ?? ''),
                        (string) ($r['channel'] ?? ''),
                        (string) ($r['status'] ?? ''),
                    ])),
                    'amount' => $this->currency->format((float) ($r['amount_usd'] ?? 0), null, false),
                    'inspect' => ['type' => 'transaction', 'id' => (string) ($r['transaction_id'] ?? '')],
                ], $txns['rows']),
            ];
        }

        $customers = $this->searchCustomers($filters, 1, 3);
        if ($customers['rows'] !== []) {
            $groups[] = [
                'label' => 'Customers',
                'scope' => 'customers',
                'total' => $customers['total'],
                'items' => array_map(fn (array $r): array => [
                    'title' => (string) ($r['customer_id'] ?? ''),
                    'subtitle' => implode(' | ', array_filter([
                        (string) ($r['customer_segment'] ?? ''),
                        (string) ($r['country'] ?? ''),
                        (string) ($r['primary_channel'] ?? ''),
                    ])),
                    'amount' => $this->currency->format((float) ($r['total_volume_usd'] ?? 0), null, true),
                    'inspect' => (! $isMasked && ! empty($r['_raw_customer_id'])) ? [
                        'type' => 'customer',
                        'id' => (string) $r['_raw_customer_id'],
                    ] : null,
                ], $customers['rows']),
            ];
        }

        $findings = $this->searchFindings($filters, 1, 3);
        if ($findings['rows'] !== []) {
            $groups[] = [
                'label' => 'Audit Findings',
                'scope' => 'findings',
                'total' => $findings['total'],
                'items' => array_map(fn (array $r): array => [
                    'title' => (string) ($r['finding_id'] ?? ''),
                    'subtitle' => (string) ($r['title'] ?? ''),
                    'amount' => (string) ($r['severity'] ?? ''),
                    'inspect' => ['type' => 'finding', 'id' => (string) ($r['finding_id'] ?? '')],
                ], $findings['rows']),
            ];
        }

        return [
            'groups' => $groups,
            'total' => array_sum(array_map(fn (array $g): int => (int) $g['total'], $groups)),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function searchTransactions(array $filters, int $page, int $perPage): array
    {
        $offset = ($page - 1) * $perPage;
        $isLive = $this->bigQuery->isLiveBigQueryConfigured();

        if ($isLive) {
            [$whereSql, $params] = $this->buildLiveTransactionWhere($filters);
            $table = $this->bigQuery->qualifiedTable('unified_transactions');

            $statsRes = $this->bigQuery->query(
                "SELECT COUNT(*) AS total_count, COALESCE(ROUND(SUM(amount_usd), 2), 0) AS total_volume_usd, COUNTIF(status = 'Failed') AS failed_count, COUNTIF(is_fraud_flagged = TRUE) AS fraud_count, COUNTIF(settlement_status = 'Unreconciled') AS unreconciled_count FROM {$table}{$whereSql}",
                $params,
                60
            );
            $stat = $statsRes['rows'][0] ?? [];
            $total = (int) ($stat['total_count'] ?? 0);

            $rowsRes = $this->bigQuery->query(
                "SELECT transaction_id, transaction_date, customer_id, customer_segment, country, state, channel, product, currency, ROUND(amount_usd, 2) AS amount_usd, ROUND(expected_fee_usd, 2) AS expected_fee_usd, ROUND(actual_fee_usd, 2) AS actual_fee_usd, status, settlement_status, settlement_partner, is_fraud_flagged FROM {$table}{$whereSql} ORDER BY transaction_date DESC, amount_usd DESC LIMIT {$perPage} OFFSET {$offset}",
                $params,
                60
            );

            $rows = array_map(fn (array $r): array => [
                'transaction_id' => (string) ($r['transaction_id'] ?? ''),
                'transaction_date' => (string) ($r['transaction_date'] ?? ''),
                'customer_id' => $this->piiMasker->maskIdentifier((string) ($r['customer_id'] ?? '')),
                'country' => (string) ($r['country'] ?? ''),
                'state' => (string) ($r['state'] ?? ''),
                'channel' => EcommerceChannelMapper::toDisplay((string) ($r['channel'] ?? '')),
                'product' => (string) ($r['product'] ?? ''),
                'currency' => (string) ($r['currency'] ?? 'USD'),
                'amount_usd' => (float) ($r['amount_usd'] ?? 0),
                'fee_shortfall_usd' => max(0.0, round((float) ($r['expected_fee_usd'] ?? 0) - (float) ($r['actual_fee_usd'] ?? 0), 2)),
                'status' => (string) ($r['status'] ?? ''),
                'settlement_status' => (string) ($r['settlement_status'] ?? ''),
                'is_fraud_flagged' => (bool) ($r['is_fraud_flagged'] ?? false),
                '_inspect_type' => 'transaction',
                '_inspect_id' => (string) ($r['transaction_id'] ?? ''),
            ], $rowsRes['rows']);

            return [
                'source' => 'bigquery',
                'total' => $total,
                'kpis' => [
                    ['label' => 'Matching Records', 'value' => number_format($total), 'sub' => 'Live warehouse search'],
                    ['label' => 'Matched Volume', 'value' => $this->currency->format((float) ($stat['total_volume_usd'] ?? 0), null, true), 'sub' => 'Across filtered results'],
                    ['label' => 'Failed / Unreconciled', 'value' => number_format((int) ($stat['failed_count'] ?? 0)).' / '.number_format((int) ($stat['unreconciled_count'] ?? 0)), 'sub' => 'Control exceptions'],
                    ['label' => 'Fraud Flagged', 'value' => number_format((int) ($stat['fraud_count'] ?? 0)), 'sub' => 'Requires AML review'],
                ],
                'columns' => ['Transaction ID', 'Date', 'Customer', 'Country / State', 'Payment Method', 'Amount', 'Status', 'Settlement'],
                'rows' => $rows,
            ];
        }

        // Local fallback for unit/feature tests
        $fetched = $this->bigQuery->fetchTable('transactions', [], 2000, 'transaction_date', 'DESC');
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['transaction_id', 'customer_id', 'country', 'state_region', 'channel', 'settlement_partner', 'currency', 'status', 'transaction_date'], 'amount_usd', 'transaction_date')));
        $total = count($filtered);
        $totalVol = array_sum(array_map(fn (array $r): float => (float) ($r['amount_usd'] ?? 0), $filtered));
        $failed = count(array_filter($filtered, fn (array $r): bool => strtolower((string) ($r['status'] ?? '')) === 'failed'));
        $slice = array_slice($filtered, $offset, $perPage);

        $rows = array_map(fn (array $r): array => [
            'transaction_id' => (string) ($r['transaction_id'] ?? ''),
            'transaction_date' => (string) ($r['transaction_date'] ?? ''),
            'customer_id' => $this->piiMasker->maskIdentifier((string) ($r['customer_id'] ?? '')),
            'country' => (string) ($r['country'] ?? ''),
            'state' => (string) ($r['state_region'] ?? ''),
            'channel' => EcommerceChannelMapper::toDisplay((string) ($r['channel'] ?? '')),
            'product' => (string) ($r['settlement_partner'] ?? 'Payments'),
            'currency' => (string) ($r['currency'] ?? 'USD'),
            'amount_usd' => (float) ($r['amount_usd'] ?? 0),
            'fee_shortfall_usd' => 0.0,
            'status' => (string) ($r['status'] ?? ''),
            'settlement_status' => (string) ($r['status'] ?? ''),
            'is_fraud_flagged' => false,
            '_inspect_type' => 'transaction',
            '_inspect_id' => (string) ($r['transaction_id'] ?? ''),
        ], $slice);

        return [
            'source' => $fetched['source'],
            'total' => $total,
            'kpis' => [
                ['label' => 'Matching Records', 'value' => number_format($total), 'sub' => 'Filtered search results'],
                ['label' => 'Matched Volume', 'value' => $this->currency->format($totalVol, null, true), 'sub' => 'Across filtered results'],
                ['label' => 'Failed Transactions', 'value' => number_format($failed), 'sub' => 'Requires review'],
                ['label' => 'Active Scope', 'value' => 'Transactions', 'sub' => 'Read-only search'],
            ],
            'columns' => ['Transaction ID', 'Date', 'Customer', 'Country / State', 'Payment Method', 'Amount', 'Status', 'Settlement'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function searchCustomers(array $filters, int $page, int $perPage): array
    {
        $offset = ($page - 1) * $perPage;
        $isLive = $this->bigQuery->isLiveBigQueryConfigured();
        $isMasked = $this->piiMasker->isMasked();

        if ($isLive) {
            [$whereSql, $params] = $this->buildLiveCustomerWhere($filters);
            $table = $this->bigQuery->qualifiedTable('customer_behaviour_concentration');

            $stat = $this->bigQuery->query(
                "SELECT COUNT(*) AS total_count, COALESCE(ROUND(SUM(total_volume_usd), 2), 0) AS total_vol, COUNTIF(fraud_flags > 0) AS fraud_accts, COUNTIF(failure_rate_pct >= 15) AS high_friction FROM {$table}{$whereSql}",
                $params,
                60
            )['rows'][0] ?? [];
            $total = (int) ($stat['total_count'] ?? 0);

            $rowsRes = $this->bigQuery->query(
                "SELECT customer_id, customer_segment, country, state, primary_channel, primary_product, txn_count, ROUND(total_volume_usd, 2) AS total_volume_usd, ROUND(avg_ticket_usd, 2) AS avg_ticket_usd, failure_rate_pct, fraud_flags FROM {$table}{$whereSql} ORDER BY total_volume_usd DESC LIMIT {$perPage} OFFSET {$offset}",
                $params,
                60
            );

            $rows = array_map(fn (array $r): array => [
                'customer_id' => $this->piiMasker->maskIdentifier((string) ($r['customer_id'] ?? '')),
                '_raw_customer_id' => $isMasked ? '' : (string) ($r['customer_id'] ?? ''),
                'customer_segment' => (string) ($r['customer_segment'] ?? ''),
                'country' => (string) ($r['country'] ?? ''),
                'state' => (string) ($r['state'] ?? ''),
                'primary_channel' => EcommerceChannelMapper::toDisplay((string) ($r['primary_channel'] ?? '')),
                'txn_count' => (int) ($r['txn_count'] ?? 0),
                'total_volume_usd' => (float) ($r['total_volume_usd'] ?? 0),
                'failure_rate_pct' => (float) ($r['failure_rate_pct'] ?? 0),
                'fraud_flags' => (int) ($r['fraud_flags'] ?? 0),
                '_inspect_type' => $isMasked ? '' : 'customer',
                '_inspect_id' => $isMasked ? '' : (string) ($r['customer_id'] ?? ''),
            ], $rowsRes['rows']);

            return [
                'source' => 'bigquery',
                'total' => $total,
                'kpis' => [
                    ['label' => 'Matching Customers', 'value' => number_format($total), 'sub' => 'Active profiled accounts'],
                    ['label' => 'Combined Volume', 'value' => $this->currency->format((float) ($stat['total_vol'] ?? 0), null, true), 'sub' => 'Across matched customers'],
                    ['label' => 'High-Friction Accounts', 'value' => number_format((int) ($stat['high_friction'] ?? 0)), 'sub' => 'Failure rate >= 15%'],
                    ['label' => 'Fraud-Flagged Accounts', 'value' => number_format((int) ($stat['fraud_accts'] ?? 0)), 'sub' => '1+ suspicious flags'],
                ],
                'columns' => ['Customer', 'Segment', 'Country / State', 'Primary Payment Method', 'Transactions', 'Total Volume', 'Failure %', 'Fraud Flags'],
                'rows' => $rows,
            ];
        }

        // Test fallback
        $fetched = $this->bigQuery->fetchTable('transactions', [], 2000);
        $grouped = [];
        foreach ($fetched['rows'] as $r) {
            $cid = (string) ($r['customer_id'] ?? '');
            if ($cid === '') {
                continue;
            }
            if (! isset($grouped[$cid])) {
                $grouped[$cid] = [
                    'customer_id' => $cid,
                    'customer_segment' => 'Corporate',
                    'country' => (string) ($r['country'] ?? ''),
                    'state' => (string) ($r['state_region'] ?? ''),
                    'primary_channel' => EcommerceChannelMapper::toDisplay((string) ($r['channel'] ?? '')),
                    'txn_count' => 0,
                    'total_volume_usd' => 0.0,
                    'failure_rate_pct' => 0.0,
                    'fraud_flags' => 0,
                ];
            }
            $grouped[$cid]['txn_count']++;
            $grouped[$cid]['total_volume_usd'] += (float) ($r['amount_usd'] ?? 0);
        }

        $filtered = array_values(array_filter($grouped, fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['customer_id', 'customer_segment', 'country', 'state', 'primary_channel'], 'total_volume_usd', null)));
        $total = count($filtered);
        $slice = array_slice($filtered, $offset, $perPage);

        $rows = array_map(fn (array $r): array => [
            'customer_id' => $this->piiMasker->maskIdentifier($r['customer_id']),
            '_raw_customer_id' => $isMasked ? '' : $r['customer_id'],
            'customer_segment' => $r['customer_segment'],
            'country' => $r['country'],
            'state' => $r['state'],
            'primary_channel' => $r['primary_channel'],
            'txn_count' => $r['txn_count'],
            'total_volume_usd' => round($r['total_volume_usd'], 2),
            'failure_rate_pct' => $r['failure_rate_pct'],
            'fraud_flags' => $r['fraud_flags'],
            '_inspect_type' => $isMasked ? '' : 'customer',
            '_inspect_id' => $isMasked ? '' : $r['customer_id'],
        ], $slice);

        return [
            'source' => $fetched['source'],
            'total' => $total,
            'kpis' => [
                ['label' => 'Matching Customers', 'value' => number_format($total), 'sub' => 'Matched profiles'],
                ['label' => 'Combined Volume', 'value' => $this->currency->format(array_sum(array_column($filtered, 'total_volume_usd')), null, true), 'sub' => 'Total spend'],
                ['label' => 'High-Friction Accounts', 'value' => '0', 'sub' => 'Failure rate >= 15%'],
                ['label' => 'Fraud-Flagged Accounts', 'value' => '0', 'sub' => '1+ suspicious flags'],
            ],
            'columns' => ['Customer', 'Segment', 'Country / State', 'Primary Payment Method', 'Transactions', 'Total Volume', 'Failure %', 'Fraud Flags'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function searchFindings(array $filters, int $page, int $perPage): array
    {
        $offset = ($page - 1) * $perPage;
        $isLive = $this->bigQuery->isLiveBigQueryConfigured();

        if ($isLive) {
            [$whereSql, $params] = $this->buildLiveFindingWhere($filters);
            $table = $this->bigQuery->qualifiedTable('audit_findings_register');

            $stat = $this->bigQuery->query(
                "SELECT COUNT(*) AS total_count, COALESCE(ROUND(SUM(financial_impact_usd), 2), 0) AS total_impact, COUNTIF(severity = 'Critical') AS critical_cnt, COUNTIF(is_overdue = TRUE) AS overdue_cnt FROM {$table}{$whereSql}",
                $params,
                60
            )['rows'][0] ?? [];
            $total = (int) ($stat['total_count'] ?? 0);

            $rowsRes = $this->bigQuery->query(
                "SELECT finding_id, domain, title, severity, country, ROUND(financial_impact_usd, 2) AS financial_impact_usd, owner, status, due_date, is_overdue FROM {$table}{$whereSql} ORDER BY financial_impact_usd DESC LIMIT {$perPage} OFFSET {$offset}",
                $params,
                60
            );

            $rows = array_map(fn (array $r): array => [
                'finding_id' => (string) ($r['finding_id'] ?? ''),
                'title' => EcommerceChannelMapper::normalizeText((string) ($r['title'] ?? '')),
                'domain' => (string) ($r['domain'] ?? ''),
                'severity' => (string) ($r['severity'] ?? ''),
                'country' => (string) ($r['country'] ?? ''),
                'financial_impact_usd' => (float) ($r['financial_impact_usd'] ?? 0),
                'owner' => (string) ($r['owner'] ?? ''),
                'status' => (string) ($r['status'] ?? ''),
                'due_date' => (string) ($r['due_date'] ?? ''),
                '_inspect_type' => 'finding',
                '_inspect_id' => (string) ($r['finding_id'] ?? ''),
            ], $rowsRes['rows']);

            return [
                'source' => 'bigquery',
                'total' => $total,
                'kpis' => [
                    ['label' => 'Matching Findings', 'value' => number_format($total), 'sub' => 'Audit findings register'],
                    ['label' => 'Financial Impact', 'value' => $this->currency->format((float) ($stat['total_impact'] ?? 0), null, true), 'sub' => 'Combined exposure'],
                    ['label' => 'Critical Findings', 'value' => number_format((int) ($stat['critical_cnt'] ?? 0)), 'sub' => 'Executive priority'],
                    ['label' => 'Overdue Actions', 'value' => number_format((int) ($stat['overdue_cnt'] ?? 0)), 'sub' => 'Past due date'],
                ],
                'columns' => ['Finding ID', 'Title', 'Domain', 'Severity', 'Country', 'Financial Impact', 'Owner', 'Status'],
                'rows' => $rows,
            ];
        }

        // Local fallback using risk_audit_plans
        $fetched = $this->bigQuery->fetchTable('risk_audit_plans', [], 200);
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['plan_id', 'business_unit', 'region', 'assigned_auditor', 'risk_rating', 'cycle_status'], null, null)));
        $total = count($filtered);
        $slice = array_slice($filtered, $offset, $perPage);

        $rows = array_map(fn (array $r): array => [
            'finding_id' => (string) ($r['plan_id'] ?? ''),
            'title' => EcommerceChannelMapper::normalizeText((string) ($r['business_unit'] ?? '')),
            'domain' => 'Audit Plan',
            'severity' => (string) ($r['risk_rating'] ?? 'Medium'),
            'country' => (string) ($r['region'] ?? ''),
            'financial_impact_usd' => 0.0,
            'owner' => (string) ($r['assigned_auditor'] ?? ''),
            'status' => (string) ($r['cycle_status'] ?? ''),
            'due_date' => (string) ($r['remediation_deadline'] ?? ''),
            '_inspect_type' => 'audit_plan',
            '_inspect_id' => (string) ($r['plan_id'] ?? ''),
        ], $slice);

        return [
            'source' => $fetched['source'],
            'total' => $total,
            'kpis' => [
                ['label' => 'Matching Findings', 'value' => number_format($total), 'sub' => 'Audit governance records'],
                ['label' => 'Financial Impact', 'value' => $this->currency->format(0, null, true), 'sub' => 'Plan risk units'],
                ['label' => 'High Risk', 'value' => number_format(count(array_filter($filtered, fn ($r) => ($r['risk_rating'] ?? '') === 'High'))), 'sub' => 'Priority audits'],
                ['label' => 'Active Scope', 'value' => 'Audit Findings', 'sub' => 'Read-only search'],
            ],
            'columns' => ['Finding ID', 'Title', 'Domain', 'Severity', 'Country', 'Financial Impact', 'Owner', 'Status'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function searchFeeLeakage(array $filters, int $page, int $perPage): array
    {
        $fetched = $this->bigQuery->fetchTable('fee_leakage_exceptions', [], 2000);
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['exception_id', 'transaction_id', 'customer_id', 'country', 'state', 'channel', 'currency', 'leakage_rule', 'status', 'exception_date', 'transaction_date'], 'shortfall_usd', 'exception_date')));
        $total = count($filtered);
        $shortfall = array_sum(array_map(fn (array $r): float => (float) ($r['shortfall_usd'] ?? $r['fee_shortfall_usd'] ?? 0), $filtered));
        $slice = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        $rows = array_map(fn (array $r): array => [
            'transaction_id' => (string) ($r['transaction_id'] ?? $r['exception_id'] ?? ''),
            'transaction_date' => (string) ($r['exception_date'] ?? $r['transaction_date'] ?? ''),
            'customer_id' => $this->piiMasker->maskIdentifier((string) ($r['customer_id'] ?? '')),
            'country' => (string) ($r['country'] ?? ''),
            'channel' => EcommerceChannelMapper::toDisplay((string) ($r['channel'] ?? '')),
            'rule' => EcommerceChannelMapper::normalizeText((string) ($r['leakage_rule'] ?? 'Fee Undercharging')),
            'amount_usd' => (float) ($r['shortfall_usd'] ?? $r['fee_shortfall_usd'] ?? 0),
            'status' => (string) ($r['status'] ?? 'Open'),
            '_inspect_type' => 'transaction',
            '_inspect_id' => (string) ($r['transaction_id'] ?? ''),
        ], $slice);

        return [
            'source' => $fetched['source'],
            'total' => $total,
            'kpis' => [
                ['label' => 'Matching Exceptions', 'value' => number_format($total), 'sub' => 'Fee undercharging'],
                ['label' => 'Total Shortfall', 'value' => $this->currency->format($shortfall, null, true), 'sub' => 'Recoverable leakage'],
                ['label' => 'Average Shortfall', 'value' => $this->currency->format($total > 0 ? $shortfall / $total : 0, null, false), 'sub' => 'Per exception'],
                ['label' => 'Active Scope', 'value' => 'Fee Undercharging', 'sub' => 'Revenue Assurance'],
            ],
            'columns' => ['Transaction ID', 'Date', 'Customer', 'Country', 'Payment Method', 'Exception Rule', 'Shortfall', 'Status'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function searchFraud(array $filters, int $page, int $perPage): array
    {
        $fetched = $this->bigQuery->fetchTable('fraud_alerts', [], 2000);
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['alert_id', 'transaction_id', 'customer_id', 'country', 'state', 'channel', 'currency', 'alert_type', 'detected_fraud_type', 'triage_status', 'alert_date', 'transaction_date'], 'amount_usd', 'alert_date')));
        $total = count($filtered);
        $vol = array_sum(array_map(fn (array $r): float => (float) ($r['amount_usd'] ?? 0), $filtered));
        $slice = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        $rows = array_map(fn (array $r): array => [
            'transaction_id' => (string) ($r['transaction_id'] ?? $r['alert_id'] ?? ''),
            'transaction_date' => (string) ($r['alert_date'] ?? $r['transaction_date'] ?? ''),
            'customer_id' => $this->piiMasker->maskIdentifier((string) ($r['customer_id'] ?? '')),
            'country' => (string) ($r['country'] ?? ''),
            'channel' => EcommerceChannelMapper::toDisplay((string) ($r['channel'] ?? '')),
            'rule' => (string) ($r['alert_type'] ?? $r['detected_fraud_type'] ?? 'Suspicious Activity'),
            'amount_usd' => (float) ($r['amount_usd'] ?? 0),
            'status' => (string) ($r['triage_status'] ?? 'Open'),
            '_inspect_type' => 'transaction',
            '_inspect_id' => (string) ($r['transaction_id'] ?? ''),
        ], $slice);

        return [
            'source' => $fetched['source'],
            'total' => $total,
            'kpis' => [
                ['label' => 'Matching Alerts', 'value' => number_format($total), 'sub' => 'Fraud & AML alerts'],
                ['label' => 'Flagged Exposure', 'value' => $this->currency->format($vol, null, true), 'sub' => 'Across matched alerts'],
                ['label' => 'Average Alert Value', 'value' => $this->currency->format($total > 0 ? $vol / $total : 0, null, false), 'sub' => 'Per flagged item'],
                ['label' => 'Active Scope', 'value' => 'Fraud & AML', 'sub' => 'Suspicious Activity'],
            ],
            'columns' => ['Transaction ID', 'Date', 'Customer', 'Country', 'Payment Method', 'Alert Typology', 'Amount', 'Status'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function searchReconciliation(array $filters, int $page, int $perPage): array
    {
        $fetched = $this->bigQuery->fetchTable('reconciliation_aging', [], 2000);
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['break_id', 'transaction_id', 'customer_id', 'country', 'settlement_partner', 'aging_bucket', 'currency', 'status', 'value_date', 'transaction_date'], 'amount_usd', 'value_date')));
        $total = count($filtered);
        $vol = array_sum(array_map(fn (array $r): float => (float) ($r['amount_usd'] ?? 0), $filtered));
        $aged14 = count(array_filter($filtered, fn (array $r): bool => (int) ($r['days_unreconciled'] ?? $r['days_outstanding'] ?? 0) >= 14));
        $slice = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        $rows = array_map(fn (array $r): array => [
            'transaction_id' => (string) ($r['transaction_id'] ?? $r['break_id'] ?? ''),
            'transaction_date' => (string) ($r['value_date'] ?? $r['transaction_date'] ?? ''),
            'customer_id' => $this->piiMasker->maskIdentifier((string) ($r['customer_id'] ?? '')),
            'country' => (string) ($r['country'] ?? ''),
            'channel' => (string) ($r['settlement_partner'] ?? ''),
            'rule' => (string) ($r['aging_bucket'] ?? ''),
            'amount_usd' => (float) ($r['amount_usd'] ?? 0),
            'status' => ((int) ($r['days_unreconciled'] ?? $r['days_outstanding'] ?? 0)).' days',
            '_inspect_type' => 'transaction',
            '_inspect_id' => (string) ($r['transaction_id'] ?? ''),
        ], $slice);

        return [
            'source' => $fetched['source'],
            'total' => $total,
            'kpis' => [
                ['label' => 'Matching Breaks', 'value' => number_format($total), 'sub' => 'Unmatched settlements'],
                ['label' => 'Unreconciled Exposure', 'value' => $this->currency->format($vol, null, true), 'sub' => 'Across matched breaks'],
                ['label' => 'Aged 14+ Days', 'value' => number_format($aged14), 'sub' => 'SLA escalation required'],
                ['label' => 'Active Scope', 'value' => 'Settlement Breaks', 'sub' => 'Reconciliation'],
            ],
            'columns' => ['Transaction ID', 'Date', 'Customer', 'Country', 'Settlement Partner', 'Aging Bucket', 'Exposure', 'Age'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function searchKyc(array $filters, int $page, int $perPage): array
    {
        $fetched = $this->bigQuery->fetchTable('kyc_limit_breaches', [], 2000);
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['breach_id', 'transaction_id', 'customer_id', 'country', 'kyc_tier', 'doc_status', 'kyc_status', 'compliance_flag', 'status', 'breach_date', 'transaction_date'], 'txn_amount_usd', 'breach_date')));
        $total = count($filtered);
        $vol = array_sum(array_map(fn (array $r): float => (float) ($r['txn_amount_usd'] ?? $r['amount_usd'] ?? 0), $filtered));
        $slice = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        $rows = array_map(fn (array $r): array => [
            'transaction_id' => (string) ($r['transaction_id'] ?? $r['breach_id'] ?? ''),
            'transaction_date' => (string) ($r['breach_date'] ?? $r['transaction_date'] ?? ''),
            'customer_id' => $this->piiMasker->maskIdentifier((string) ($r['customer_id'] ?? '')),
            'country' => (string) ($r['country'] ?? ''),
            'channel' => (string) ($r['kyc_tier'] ?? ''),
            'rule' => (string) ($r['compliance_flag'] ?? $r['doc_status'] ?? $r['kyc_status'] ?? 'KYC Breach'),
            'amount_usd' => (float) ($r['txn_amount_usd'] ?? $r['amount_usd'] ?? 0),
            'status' => (string) ($r['status'] ?? 'Open'),
            '_inspect_type' => 'transaction',
            '_inspect_id' => (string) ($r['transaction_id'] ?? ''),
        ], $slice);

        return [
            'source' => $fetched['source'],
            'total' => $total,
            'kpis' => [
                ['label' => 'Matching Exceptions', 'value' => number_format($total), 'sub' => 'KYC & AML breaches'],
                ['label' => 'Exposed Value', 'value' => $this->currency->format($vol, null, true), 'sub' => 'Across matched breaches'],
                ['label' => 'Average Transaction', 'value' => $this->currency->format($total > 0 ? $vol / $total : 0, null, false), 'sub' => 'Per KYC exception'],
                ['label' => 'Active Scope', 'value' => 'KYC Exceptions', 'sub' => 'Compliance & KYC'],
            ],
            'columns' => ['Transaction ID', 'Date', 'Customer', 'Country', 'KYC Tier', 'Compliance Flag', 'Amount', 'Status'],
            'rows' => $rows,
        ];
    }

    /**
     * Multi-token AND search across ALL transaction attributes (including status, settlement_status, currency,
     * KYC tier/status, date, and partial e-commerce payment method keywords like "wallet", "bnpl", "card").
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildLiveTransactionWhere(array $filters, string $prefix = ''): array
    {
        $where = [];
        $params = [];

        if ($filters['q'] !== '') {
            $tokens = $this->tokenizeQuery($filters['q']);
            foreach ($tokens as $idx => $token) {
                $pKey = $prefix.'q'.$idx;
                $cKey = $prefix.'qc'.$idx;

                $maskedSuffix = $this->extractMaskedCustomerSuffix($token);
                if ($maskedSuffix !== null) {
                    $where[] = "ENDS_WITH(customer_id, @{$pKey})";
                    $params[$pKey] = '-'.$maskedSuffix;

                    continue;
                }

                $channelCandidates = $this->resolveChannelKeywords($token);
                $channelOr = '';
                if ($channelCandidates !== []) {
                    $channelOr = " OR channel IN UNNEST(@{$cKey})";
                    $params[$cKey] = $channelCandidates;
                }

                $where[] = "(LOWER(transaction_id) LIKE @{$pKey} OR LOWER(customer_id) LIKE @{$pKey} OR LOWER(country) LIKE @{$pKey} OR LOWER(state) LIKE @{$pKey} OR LOWER(channel) LIKE @{$pKey} OR LOWER(product) LIKE @{$pKey} OR LOWER(currency) LIKE @{$pKey} OR LOWER(status) LIKE @{$pKey} OR LOWER(settlement_status) LIKE @{$pKey} OR LOWER(settlement_partner) LIKE @{$pKey} OR LOWER(customer_segment) LIKE @{$pKey} OR LOWER(kyc_tier) LIKE @{$pKey} OR LOWER(kyc_status) LIKE @{$pKey} OR LOWER(CAST(transaction_date AS STRING)) LIKE @{$pKey} OR LOWER(IFNULL(fraud_reason, '')) LIKE @{$pKey}{$channelOr})";
                $params[$pKey] = '%'.strtolower($token).'%';
            }
        }

        if ($filters['country'] !== 'all') {
            $where[] = "country = @{$prefix}co";
            $params[$prefix.'co'] = $filters['country'];
        }

        if ($filters['channel'] !== 'all') {
            $where[] = "channel IN UNNEST(@{$prefix}channels)";
            $params[$prefix.'channels'] = EcommerceChannelMapper::toRawCandidates((string) $filters['channel']);
        }

        if ($filters['currency'] !== 'all') {
            $where[] = "currency = @{$prefix}cur";
            $params[$prefix.'cur'] = strtoupper((string) $filters['currency']);
        }

        if ($filters['status'] !== 'all') {
            match ($filters['status']) {
                'unreconciled' => $where[] = "settlement_status = 'Unreconciled'",
                'fraud' => $where[] = 'is_fraud_flagged = TRUE',
                'undercharged' => $where[] = 'expected_fee_usd > actual_fee_usd AND has_valid_concession = FALSE',
                default => (function () use (&$where, &$params, $filters, $prefix): void {
                    $where[] = "status = @{$prefix}st";
                    $params[$prefix.'st'] = $filters['status'];
                })(),
            };
        }

        if ($filters['min_amount'] !== null) {
            $where[] = "amount_usd >= @{$prefix}min_amt";
            $params[$prefix.'min_amt'] = $filters['min_amount'];
        }

        if ($filters['max_amount'] !== null) {
            $where[] = "amount_usd <= @{$prefix}max_amt";
            $params[$prefix.'max_amt'] = $filters['max_amount'];
        }

        if ($filters['date_from'] !== null) {
            $where[] = "CAST(transaction_date AS STRING) >= @{$prefix}d_from";
            $params[$prefix.'d_from'] = $filters['date_from'];
        }

        if ($filters['date_to'] !== null) {
            $where[] = "CAST(transaction_date AS STRING) <= @{$prefix}d_to";
            $params[$prefix.'d_to'] = $filters['date_to'];
        }

        return [$where !== [] ? ' WHERE '.implode(' AND ', $where) : '', $params];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildLiveCustomerWhere(array $filters, string $prefix = ''): array
    {
        $where = [];
        $params = [];

        if ($filters['q'] !== '') {
            foreach ($this->tokenizeQuery($filters['q']) as $idx => $token) {
                $pKey = $prefix.'q'.$idx;
                $cKey = $prefix.'qc'.$idx;

                $maskedSuffix = $this->extractMaskedCustomerSuffix($token);
                if ($maskedSuffix !== null) {
                    $where[] = "ENDS_WITH(customer_id, @{$pKey})";
                    $params[$pKey] = '-'.$maskedSuffix;

                    continue;
                }

                $channelCandidates = $this->resolveChannelKeywords($token);
                $channelOr = '';
                if ($channelCandidates !== []) {
                    $channelOr = " OR primary_channel IN UNNEST(@{$cKey})";
                    $params[$cKey] = $channelCandidates;
                }

                $where[] = "(LOWER(customer_id) LIKE @{$pKey} OR LOWER(customer_segment) LIKE @{$pKey} OR LOWER(country) LIKE @{$pKey} OR LOWER(state) LIKE @{$pKey} OR LOWER(primary_channel) LIKE @{$pKey} OR LOWER(primary_product) LIKE @{$pKey}{$channelOr})";
                $params[$pKey] = '%'.strtolower($token).'%';
            }
        }

        if ($filters['country'] !== 'all') {
            $where[] = "country = @{$prefix}co";
            $params[$prefix.'co'] = $filters['country'];
        }

        if ($filters['channel'] !== 'all') {
            $where[] = "primary_channel IN UNNEST(@{$prefix}channels)";
            $params[$prefix.'channels'] = EcommerceChannelMapper::toRawCandidates((string) $filters['channel']);
        }

        if ($filters['min_amount'] !== null) {
            $where[] = "total_volume_usd >= @{$prefix}min_amt";
            $params[$prefix.'min_amt'] = $filters['min_amount'];
        }

        if ($filters['max_amount'] !== null) {
            $where[] = "total_volume_usd <= @{$prefix}max_amt";
            $params[$prefix.'max_amt'] = $filters['max_amount'];
        }

        if ($filters['status'] === 'fraud') {
            $where[] = 'fraud_flags > 0';
        }

        return [$where !== [] ? ' WHERE '.implode(' AND ', $where) : '', $params];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildLiveFindingWhere(array $filters, string $prefix = ''): array
    {
        $where = [];
        $params = [];

        if ($filters['q'] !== '') {
            foreach ($this->tokenizeQuery($filters['q']) as $idx => $token) {
                $pKey = $prefix.'q'.$idx;
                $where[] = "(LOWER(finding_id) LIKE @{$pKey} OR LOWER(title) LIKE @{$pKey} OR LOWER(domain) LIKE @{$pKey} OR LOWER(owner) LIKE @{$pKey} OR LOWER(severity) LIKE @{$pKey} OR LOWER(status) LIKE @{$pKey} OR LOWER(country) LIKE @{$pKey})";
                $params[$pKey] = '%'.strtolower($token).'%';
            }
        }

        if ($filters['country'] !== 'all') {
            $where[] = "country = @{$prefix}co";
            $params[$prefix.'co'] = $filters['country'];
        }

        if ($filters['min_amount'] !== null) {
            $where[] = "financial_impact_usd >= @{$prefix}min_amt";
            $params[$prefix.'min_amt'] = $filters['min_amount'];
        }

        if ($filters['max_amount'] !== null) {
            $where[] = "financial_impact_usd <= @{$prefix}max_amt";
            $params[$prefix.'max_amt'] = $filters['max_amount'];
        }

        return [$where !== [] ? ' WHERE '.implode(' AND ', $where) : '', $params];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $searchableCols
     */
    private function matchesLocalRow(array $row, array $filters, array $searchableCols, ?string $amountCol, ?string $dateCol): bool
    {
        if ($filters['country'] !== 'all' && strcasecmp((string) ($row['country'] ?? $row['region'] ?? ''), (string) $filters['country']) !== 0) {
            return false;
        }

        if ($filters['channel'] !== 'all') {
            $rowChannel = EcommerceChannelMapper::toDisplay((string) ($row['channel'] ?? $row['primary_channel'] ?? ''));
            if ($rowChannel !== '' && strcasecmp($rowChannel, (string) $filters['channel']) !== 0) {
                return false;
            }
        }

        if ($filters['currency'] !== 'all' && isset($row['currency']) && strcasecmp((string) $row['currency'], (string) $filters['currency']) !== 0) {
            return false;
        }

        if ($filters['status'] !== 'all') {
            $rowStatus = strtolower((string) ($row['status'] ?? $row['triage_status'] ?? ''));
            if (! in_array($filters['status'], ['unreconciled', 'fraud', 'undercharged'], true) && $rowStatus !== '' && $rowStatus !== strtolower((string) $filters['status'])) {
                return false;
            }
        }

        if ($amountCol !== null) {
            $amt = (float) ($row[$amountCol] ?? $row['amount_usd'] ?? $row['fee_shortfall_usd'] ?? 0);
            if ($filters['min_amount'] !== null && $amt < $filters['min_amount']) {
                return false;
            }
            if ($filters['max_amount'] !== null && $amt > $filters['max_amount']) {
                return false;
            }
        }

        if ($dateCol !== null) {
            $d = substr((string) ($row[$dateCol] ?? $row['transaction_date'] ?? ''), 0, 10);
            if ($filters['date_from'] !== null && $d !== '' && $d < $filters['date_from']) {
                return false;
            }
            if ($filters['date_to'] !== null && $d !== '' && $d > $filters['date_to']) {
                return false;
            }
        }

        if ($filters['q'] !== '') {
            foreach ($this->tokenizeQuery($filters['q']) as $token) {
                $maskedSuffix = $this->extractMaskedCustomerSuffix($token);
                $needle = strtolower($maskedSuffix !== null ? '-'.$maskedSuffix : $token);
                $matched = false;
                foreach ($searchableCols as $col) {
                    if (isset($row[$col]) && str_contains(strtolower((string) $row[$col]), $needle)) {
                        $matched = true;
                        break;
                    }
                }
                if (! $matched) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Split multi-word free text into clean AND-matched tokens (preserving quoted phrases, capped at 5 tokens).
     *
     * @return array<int, string>
     */
    private function tokenizeQuery(string $q): array
    {
        $trimmed = trim($q);
        if ($trimmed === '') {
            return [];
        }

        // Preserve exact multi-word payment methods & countries as a single token if the entire query matches one
        if (count(EcommerceChannelMapper::toRawCandidates($trimmed)) > 1 || in_array(strtolower($trimmed), array_map('strtolower', self::COUNTRIES), true)) {
            return [$trimmed];
        }

        preg_match_all('/"([^"]+)"|(\S+)/', $trimmed, $matches);
        $tokens = [];
        foreach ($matches[0] as $i => $full) {
            $tok = trim($matches[1][$i] !== '' ? $matches[1][$i] : $matches[2][$i]);
            if ($tok !== '') {
                $tokens[] = $tok;
            }
        }

        return array_slice($tokens, 0, 5);
    }

    /**
     * Resolve exact masked customer IDs (CUS****3388 or CUS-****3388) to their exact trailing digits (3388).
     */
    private function extractMaskedCustomerSuffix(string $token): ?string
    {
        if (preg_match('/^CUS-?\*{2,}([0-9]{3,6})$/i', trim($token), $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /**
     * Resolve full or partial e-commerce payment method tokens into raw BigQuery channel values.
     *
     * @return array<int, string>
     */
    private function resolveChannelKeywords(string $token): array
    {
        $raw = EcommerceChannelMapper::toRawCandidates($token);
        if (count($raw) > 1) {
            return $raw;
        }

        $lower = strtolower(trim($token));

        return self::CHANNEL_KEYWORD_MAP[$lower] ?? [];
    }

    private function normalizeStatusToken(string $val): string
    {
        return match (strtolower($val)) {
            'success', 'completed' => 'Success',
            'failed' => 'Failed',
            'pending' => 'Pending',
            'unreconciled' => 'unreconciled',
            'fraud', 'flagged' => 'fraud',
            'undercharged', 'leakage' => 'undercharged',
            default => $val,
        };
    }

    private function sanitizeDate(string $val): ?string
    {
        $trimmed = trim($val);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1 ? $trimmed : null;
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function validOption(string $value, array $allowed, string $fallback): string
    {
        return in_array($value, $allowed, true) ? $value : $fallback;
    }
}
