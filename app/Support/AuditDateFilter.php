<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

class AuditDateFilter
{
    public const PRESETS = [
        'all' => 'All Time',
        '30d' => 'Last 30 Days',
        '90d' => 'Last 90 Days',
        '6m' => 'Last 6 Months',
        'ytd' => '2026 YTD',
        '2025' => '2025',
    ];

    /**
     * Exact live BigQuery table/view -> [column, granularity ('day'|'month')].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const LIVE_TABLE_DATE_COLUMNS = [
        'unified_transactions' => ['transaction_date', 'day'],
        'public_transactions' => ['transaction_date', 'day'],
        'transactions' => ['transaction_date', 'day'],
        'fee_leakage_exceptions' => ['transaction_date', 'day'],
        'fee_overcharge_exceptions' => ['transaction_date', 'day'],
        'fraud_alerts' => ['transaction_date', 'day'],
        'fraud_risk_scores' => ['transaction_date', 'day'],
        'reconciliation_aging' => ['transaction_date', 'day'],
        'kyc_limit_breaches' => ['transaction_date', 'day'],
        'gl_doa_exceptions' => ['posting_date', 'day'],
        'channel_uptime_incidents' => ['incident_date', 'day'],
        'channel_processing_delays' => ['event_date', 'day'],
        'card_usage_exceptions' => ['event_date', 'day'],
        'partner_settlement_differences' => ['settlement_date', 'day'],
        'revenue_recoveries' => ['identified_date', 'day'],
        'audit_findings_register' => ['opened_date', 'day'],
        'revenue_summary_monthly' => ['period_month', 'month'],
        'channel_failure_rates' => ['period_month', 'month'],
        'cost_to_serve_analysis' => ['period_month', 'month'],
        'financial_regulatory_ratios' => ['period_month', 'month'],
        'hr_payroll_review' => ['review_month', 'month'],
    ];

    /**
     * Local SQLite mirror table -> [column, granularity ('day'|'month')] for test & offline fallback.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const LOCAL_TABLE_DATE_COLUMNS = [
        'transactions' => ['transaction_date', 'day'],
        'fee_leakage_exceptions' => ['exception_date', 'day'],
        'reconciliation_aging' => ['value_date', 'day'],
        'kyc_limit_breaches' => ['breach_date', 'day'],
        'fraud_alerts' => ['alert_date', 'day'],
        'cost_to_serve_analysis' => ['period_month', 'month'],
        'channel_uptime_incidents' => ['incident_date', 'day'],
        'gl_doa_exceptions' => ['posting_date', 'day'],
        'financial_regulatory_ratios' => ['period_month', 'month'],
        'hr_payroll_review' => ['review_month', 'month'],
    ];

    public static function from(): ?string
    {
        if (! app()->bound('session.store')) {
            return null;
        }

        $val = (string) session()->get('audit_date_from', '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $val) === 1 ? $val : null;
    }

    public static function to(): ?string
    {
        if (! app()->bound('session.store')) {
            return null;
        }

        $val = (string) session()->get('audit_date_to', '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $val) === 1 ? $val : null;
    }

    public static function preset(): string
    {
        if (! app()->bound('session.store')) {
            return 'all';
        }

        return (string) session()->get('audit_date_preset', 'all');
    }

    public static function isActive(): bool
    {
        return self::from() !== null || self::to() !== null;
    }

    public static function cacheSegment(): string
    {
        if (! self::isActive()) {
            return 'all';
        }

        return (self::from() ?? '*').'_'.(self::to() ?? '*');
    }

    /**
     * Resolve a preset key into [from, to] YYYY-MM-DD bounds.
     *
     * @return array{from: ?string, to: ?string}
     */
    public static function resolvePresetBounds(string $preset): array
    {
        $today = CarbonImmutable::now();

        return match ($preset) {
            '30d' => ['from' => $today->subDays(30)->format('Y-m-d'), 'to' => $today->format('Y-m-d')],
            '90d' => ['from' => $today->subDays(90)->format('Y-m-d'), 'to' => $today->format('Y-m-d')],
            '6m' => ['from' => $today->subMonths(6)->format('Y-m-d'), 'to' => $today->format('Y-m-d')],
            'ytd' => ['from' => $today->startOfYear()->format('Y-m-d'), 'to' => $today->format('Y-m-d')],
            '2025' => ['from' => '2025-01-01', 'to' => '2025-12-31'],
            default => ['from' => null, 'to' => null],
        };
    }

    /**
     * Summary payload shared across Blade views via ShareAuditShellContext.
     *
     * @return array<string, mixed>
     */
    public static function context(): array
    {
        $from = self::from();
        $to = self::to();
        $preset = self::preset();
        $active = self::isActive();

        $label = self::PRESETS[$preset] ?? 'Custom Range';
        if ($active && $preset === 'custom') {
            $label = match (true) {
                $from !== null && $to !== null => "{$from} to {$to}",
                $from !== null => "From {$from}",
                default => "Up to {$to}",
            };
        }

        return [
            'active' => $active,
            'preset' => $preset,
            'from' => $from,
            'to' => $to,
            'label' => $label,
            'presets' => self::PRESETS,
        ];
    }

    /**
     * Safely wrap eligible BigQuery tables in a date-filtered inline subquery when a global date range is active.
     * Never modifies INFORMATION_SCHEMA queries or real-time storefront feed queries.
     */
    public static function applyToBigQuerySql(string $sql, string $dataset): string
    {
        if (! self::isActive()) {
            return $sql;
        }

        if (stripos($sql, 'INFORMATION_SCHEMA') !== false || stripos($sql, 'continuous__audit_storefront__activity') !== false) {
            return $sql;
        }

        $from = self::from();
        $to = self::to();
        $quotedDataset = preg_quote($dataset, '/');

        foreach (self::LIVE_TABLE_DATE_COLUMNS as $table => [$col, $granularity]) {
            $quotedTable = preg_quote($table, '/');

            $conditions = [];
            if ($from !== null) {
                $bound = $granularity === 'month' ? substr($from, 0, 7) : $from;
                $conditions[] = sprintf("CAST(`%s` AS STRING) >= '%s'", $col, $bound);
            }
            if ($to !== null) {
                $bound = $granularity === 'month' ? substr($to, 0, 7) : $to;
                $conditions[] = sprintf("CAST(`%s` AS STRING) <= '%s'", $col, $bound);
            }

            if ($conditions === []) {
                continue;
            }

            $whereClause = implode(' AND ', $conditions);

            // Match FROM or JOIN followed by backticked or unquoted table ref (`proj.dataset.table`, `dataset.table`, dataset.table)
            $pattern = '/\b(FROM|JOIN)\s+(`(?:[a-zA-Z0-9_-]+\.)?'.$quotedDataset.'\.'.$quotedTable.'`|(?:[a-zA-Z0-9_-]+\.)?'.$quotedDataset.'\.'.$quotedTable.')(?=\s|$|,|\)|;)/i';

            $sql = preg_replace_callback($pattern, function (array $m) use ($whereClause): string {
                return sprintf('%s (SELECT * FROM %s WHERE %s)', $m[1], $m[2], $whereClause);
            }, $sql) ?? $sql;
        }

        return $sql;
    }

    /**
     * Apply active global date filter to a local SQLite/MySQL Query Builder instance.
     */
    public static function applyToLocalQueryBuilder(Builder $builder, string $bqTable): void
    {
        if (! self::isActive() || ! isset(self::LOCAL_TABLE_DATE_COLUMNS[$bqTable])) {
            return;
        }

        [$col, $granularity] = self::LOCAL_TABLE_DATE_COLUMNS[$bqTable];
        $from = self::from();
        $to = self::to();

        if ($from !== null) {
            $builder->where($col, '>=', $granularity === 'month' ? substr($from, 0, 7) : $from);
        }

        if ($to !== null) {
            $builder->where($col, '<=', $granularity === 'month' ? substr($to, 0, 7) : $to);
        }
    }
}
