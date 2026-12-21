<?php

namespace App\Support;

class EcommerceChannelMapper
{
    /**
     * Exact raw-to-display mapping from legacy banking/POS rails to e-commerce payment methods.
     *
     * @var array<string, string>
     */
    private const RAW_TO_DISPLAY = [
        'card/pos' => 'Online Card',
        'card acquiring' => 'Online Card',
        'pos terminal' => 'Express Checkout',
        'bank transfer' => 'Coupons',
        'buy now pay later' => 'Coupons',
        'atm' => 'Digital Wallet',
        'api/direct debit' => 'Recurring Billing',
        'cross-border wire' => 'International Checkout',
        'open banking api' => 'Instant Pay API',
        'web checkout' => 'Web Checkout',
        'mobile app' => 'Mobile App',
    ];

    /**
     * Reverse lookup from e-commerce display names to all matching raw warehouse values.
     *
     * @var array<string, array<int, string>>
     */
    private const DISPLAY_TO_RAW = [
        'online card' => ['Online Card', 'Card/POS', 'Card Acquiring'],
        'express checkout' => ['Express Checkout', 'POS Terminal'],
        'coupons' => ['Coupons', 'Bank Transfer', 'Buy Now Pay Later'],
        'digital wallet' => ['Digital Wallet', 'ATM'],
        'recurring billing' => ['Recurring Billing', 'API/Direct Debit'],
        'international checkout' => ['International Checkout', 'Cross-Border Wire'],
        'instant pay api' => ['Instant Pay API', 'Open Banking API'],
        'web checkout' => ['Web Checkout'],
        'mobile app' => ['Mobile App'],
    ];

    /**
     * Column names representing payment channels across all BigQuery tables and views.
     *
     * @var array<int, string>
     */
    private const CHANNEL_COLUMNS = [
        'channel',
        'primary_channel',
        'payment_channel',
        'top_channel',
        'highest_failure_channel',
    ];

    /**
     * Descriptive text columns that may contain legacy POS/ATM/Bank Transfer phrasing.
     *
     * @var array<int, string>
     */
    private const TEXT_COLUMNS = [
        'title',
        'business_unit',
        'scope_notes',
        'root_cause',
        'leakage_rule',
        'description',
        'evidence_summary',
        'exception_reason',
        'fraud_reason',
        'alert_reason',
        'rule_name',
        'script_name',
        'asset_name',
        'incident_summary',
        'delay_reason',
        'summary',
    ];

    public static function isChannelColumn(string $column): bool
    {
        return in_array(strtolower($column), self::CHANNEL_COLUMNS, true);
    }

    /**
     * Map any raw BigQuery channel label to its e-commerce payment method name.
     */
    public static function toDisplay(?string $channel): string
    {
        $clean = trim((string) $channel);
        if ($clean === '') {
            return '';
        }

        $lower = strtolower($clean);
        if (isset(self::RAW_TO_DISPLAY[$lower])) {
            return self::RAW_TO_DISPLAY[$lower];
        }

        return self::normalizeText($clean);
    }

    /**
     * Resolve an e-commerce display name (or raw name) into all matching raw BigQuery channel values.
     *
     * @return array<int, string>
     */
    public static function toRawCandidates(string $channel): array
    {
        $clean = trim($channel);
        if ($clean === '') {
            return [];
        }

        $lower = strtolower($clean);
        if (isset(self::DISPLAY_TO_RAW[$lower])) {
            return self::DISPLAY_TO_RAW[$lower];
        }

        if (isset(self::RAW_TO_DISPLAY[$lower])) {
            $displayLower = strtolower(self::RAW_TO_DISPLAY[$lower]);

            return self::DISPLAY_TO_RAW[$displayLower] ?? [$clean];
        }

        return [$clean];
    }

    /**
     * Normalize narrative/title text so POS, ATM, and Bank Transfer terminology never surfaces in e-commerce views.
     */
    public static function normalizeText(?string $text): string
    {
        $str = (string) $text;
        if ($str === '') {
            return '';
        }

        $replacements = [
            '/\bPOS Acquiring\s*&\s*Agency Network\b/i' => 'Online Card & Checkout Gateway',
            '/\bPOS and Transfer rails\b/i' => 'Express Checkout and Coupons rails',
            '/\bPOS terminal\b/i' => 'Express Checkout',
            '/\bPOS MDR\b/i' => 'Online Card Processing',
            '/\bCard\/POS\b/i' => 'Online Card',
            '/\bCard Acquiring\b/i' => 'Online Card',
            '/\bBank Transfers\b/i' => 'Coupons payments',
            '/\bBank Transfer\b/i' => 'Coupons',
            '/\bBuy Now Pay Later\b/i' => 'Coupons',
            '/\bBNPL\b/i' => 'Coupons',
            '/\bAPI\/Direct Debit\b/i' => 'Recurring Billing',
            '/\bCross-Border Wire\b/i' => 'International Checkout',
            '/\bOpen Banking API\b/i' => 'Instant Pay API',
            '/\bATMs\b/' => 'Digital Wallets',
            '/\bATM\b/' => 'Digital Wallet',
            '/\bPOS\b/' => 'Online Card',
        ];

        return (string) preg_replace(array_keys($replacements), array_values($replacements), $str);
    }

    /**
     * Normalize channel and descriptive text fields on a single audit data row.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public static function normalizeRow(array $row): array
    {
        foreach ($row as $key => $value) {
            if (! is_string($value) || $value === '') {
                continue;
            }

            $lowerKey = strtolower((string) $key);
            if (in_array($lowerKey, self::CHANNEL_COLUMNS, true)) {
                $row[$key] = self::toDisplay($value);
            } elseif (in_array($lowerKey, self::TEXT_COLUMNS, true)) {
                $row[$key] = self::normalizeText($value);
            }
        }

        return $row;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeRows(array $rows): array
    {
        return array_map(fn (array $row): array => self::normalizeRow($row), $rows);
    }
}
