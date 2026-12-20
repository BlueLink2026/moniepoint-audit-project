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

        // When searching "all" with a keyword, also surface top matching customers & findings
        if ($scope === 'all' && ($filters['q'] !== '' || $filters['country'] !== 'all')) {
            try {
                $quickMatches['customers'] = array_slice($this->searchCustomers($filters, 1, 5)['rows'], 0, 4);
            } catch (Throwable) {
            }

            try {
                $quickMatches['findings'] = array_slice($this->searchFindings($filters, 1, 5)['rows'], 0, 4);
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
     * Fast instant lookup for the top-header live search dropdown.
     *
     * @return array<string, mixed>
     */
    public function suggest(string $rawQuery): array
    {
        $filters = $this->normalizeFilters(['q' => $rawQuery]);
        if ($filters['q'] === '' && $filters['country'] === 'all' && $filters['channel'] === 'all' && $filters['status'] === 'all' && $filters['min_amount'] === null) {
            return ['groups' => [], 'total' => 0];
        }

        $groups = [];
        $isMasked = $this->piiMasker->isMasked();

        // 1. Transactions
        try {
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
                        'inspect' => [
                            'type' => 'transaction',
                            'id' => (string) ($r['transaction_id'] ?? ''),
                        ],
                    ], $txns['rows']),
                ];
            }
        } catch (Throwable) {
        }

        // 2. Customers
        try {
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
        } catch (Throwable) {
        }

        // 3. Audit Findings
        try {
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
                        'inspect' => [
                            'type' => 'finding',
                            'id' => (string) ($r['finding_id'] ?? ''),
                        ],
                    ], $findings['rows']),
                ];
            }
        } catch (Throwable) {
        }

        $total = array_sum(array_map(fn (array $g): int => (int) $g['total'], $groups));

        return [
            'groups' => $groups,
            'total' => $total,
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
            $table = $this->bigQuery->qualifiedTable('public_transactions');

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
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['transaction_id', 'customer_id', 'country', 'state_region', 'channel', 'settlement_partner', 'currency', 'status'], 'amount_usd', 'transaction_date')));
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
            $where = [];
            $params = [];

            if ($filters['q'] !== '') {
                $needle = $this->extractSearchNeedle($filters['q']);
                $where[] = '(LOWER(customer_id) LIKE @q OR LOWER(customer_segment) LIKE @q OR LOWER(country) LIKE @q OR LOWER(state) LIKE @q OR LOWER(primary_channel) LIKE @q OR LOWER(primary_product) LIKE @q)';
                $params['q'] = '%'.strtolower($needle).'%';
            }
            if ($filters['country'] !== 'all') {
                $where[] = 'country = @co';
                $params['co'] = $filters['country'];
            }
            if ($filters['channel'] !== 'all') {
                $where[] = 'primary_channel IN UNNEST(@channels)';
                $params['channels'] = EcommerceChannelMapper::toRawCandidates((string) $filters['channel']);
            }
            if ($filters['min_amount'] !== null) {
                $where[] = 'total_volume_usd >= @min_amt';
                $params['min_amt'] = $filters['min_amount'];
            }
            if ($filters['max_amount'] !== null) {
                $where[] = 'total_volume_usd <= @max_amt';
                $params['max_amt'] = $filters['max_amount'];
            }
            if ($filters['status'] === 'fraud') {
                $where[] = 'fraud_flags > 0';
            }

            $whereSql = $where !== [] ? ' WHERE '.implode(' AND ', $where) : '';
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

        $filtered = array_values(array_filter($grouped, fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['customer_id', 'country', 'state', 'primary_channel'], 'total_volume_usd', null)));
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
            $where = [];
            $params = [];

            if ($filters['q'] !== '') {
                $needle = strtolower($filters['q']);
                $where[] = '(LOWER(finding_id) LIKE @q OR LOWER(title) LIKE @q OR LOWER(domain) LIKE @q OR LOWER(owner) LIKE @q OR LOWER(severity) LIKE @q OR LOWER(status) LIKE @q OR LOWER(country) LIKE @q)';
                $params['q'] = '%'.$needle.'%';
            }
            if ($filters['country'] !== 'all') {
                $where[] = 'country = @co';
                $params['co'] = $filters['country'];
            }
            if ($filters['min_amount'] !== null) {
                $where[] = 'financial_impact_usd >= @min_amt';
                $params['min_amt'] = $filters['min_amount'];
            }
            if ($filters['max_amount'] !== null) {
                $where[] = 'financial_impact_usd <= @max_amt';
                $params['max_amt'] = $filters['max_amount'];
            }

            $whereSql = $where !== [] ? ' WHERE '.implode(' AND ', $where) : '';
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
        $fetched = $this->bigQuery->fetchTable('fee_leakage_exceptions', [], 1500);
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['exception_id', 'transaction_id', 'customer_id', 'country', 'channel', 'currency', 'leakage_rule', 'status'], 'shortfall_usd', 'exception_date')));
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
        $fetched = $this->bigQuery->fetchTable('fraud_alerts', [], 1500);
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['alert_id', 'transaction_id', 'customer_id', 'country', 'channel', 'alert_type', 'detected_fraud_type', 'triage_status'], 'amount_usd', 'alert_date')));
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
        $fetched = $this->bigQuery->fetchTable('reconciliation_aging', [], 1500);
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['break_id', 'transaction_id', 'customer_id', 'country', 'settlement_partner', 'aging_bucket', 'currency', 'status'], 'amount_usd', 'value_date')));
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
        $fetched = $this->bigQuery->fetchTable('kyc_limit_breaches', [], 1500);
        $filtered = array_values(array_filter($fetched['rows'], fn (array $r): bool => $this->matchesLocalRow($r, $filters, ['breach_id', 'transaction_id', 'customer_id', 'country', 'kyc_tier', 'doc_status', 'kyc_status', 'compliance_flag', 'status'], 'txn_amount_usd', 'breach_date')));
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
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildLiveTransactionWhere(array $filters): array
    {
        $where = [];
        $params = [];

        if ($filters['q'] !== '') {
            $needle = $this->extractSearchNeedle($filters['q']);
            $rawCandidates = EcommerceChannelMapper::toRawCandidates($filters['q']);
            $channelOr = '';
            if (count($rawCandidates) > 1) {
                $channelOr = ' OR channel IN UNNEST(@q_channels)';
                $params['q_channels'] = $rawCandidates;
            }
            $where[] = "(LOWER(transaction_id) LIKE @q OR LOWER(customer_id) LIKE @q OR LOWER(country) LIKE @q OR LOWER(state) LIKE @q OR LOWER(channel) LIKE @q OR LOWER(product) LIKE @q OR LOWER(settlement_partner) LIKE @q OR LOWER(customer_segment) LIKE @q OR LOWER(IFNULL(fraud_reason, '')) LIKE @q{$channelOr})";
            $params['q'] = '%'.strtolower($needle).'%';
        }

        if ($filters['country'] !== 'all') {
            $where[] = 'country = @co';
            $params['co'] = $filters['country'];
        }

        if ($filters['channel'] !== 'all') {
            $where[] = 'channel IN UNNEST(@channels)';
            $params['channels'] = EcommerceChannelMapper::toRawCandidates((string) $filters['channel']);
        }

        if ($filters['currency'] !== 'all') {
            $where[] = 'currency = @cur';
            $params['cur'] = strtoupper((string) $filters['currency']);
        }

        if ($filters['status'] !== 'all') {
            match ($filters['status']) {
                'unreconciled' => $where[] = "settlement_status = 'Unreconciled'",
                'fraud' => $where[] = 'is_fraud_flagged = TRUE',
                'undercharged' => $where[] = 'expected_fee_usd > actual_fee_usd AND has_valid_concession = FALSE',
                default => (function () use (&$where, &$params, $filters): void {
                    $where[] = 'status = @st';
                    $params['st'] = $filters['status'];
                })(),
            };
        }

        if ($filters['min_amount'] !== null) {
            $where[] = 'amount_usd >= @min_amt';
            $params['min_amt'] = $filters['min_amount'];
        }

        if ($filters['max_amount'] !== null) {
            $where[] = 'amount_usd <= @max_amt';
            $params['max_amt'] = $filters['max_amount'];
        }

        if ($filters['date_from'] !== null) {
            $where[] = 'CAST(transaction_date AS STRING) >= @d_from';
            $params['d_from'] = $filters['date_from'];
        }

        if ($filters['date_to'] !== null) {
            $where[] = 'CAST(transaction_date AS STRING) <= @d_to';
            $params['d_to'] = $filters['date_to'];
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
            $needle = strtolower($this->extractSearchNeedle($filters['q']));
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

        return true;
    }

    /**
     * Resolve masked customer IDs pasted from tables (e.g. CUS****3388 or CUS-****3388 -> 3388).
     */
    private function extractSearchNeedle(string $q): string
    {
        if (preg_match('/^CUS-?\*{2,}([0-9]{3,6})$/i', trim($q), $m) === 1) {
            return $m[1];
        }

        return trim($q);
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
