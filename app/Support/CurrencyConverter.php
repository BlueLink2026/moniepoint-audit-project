<?php

namespace App\Support;

class CurrencyConverter
{
    /**
     * Resolve currency metadata for the given code or active session currency.
     *
     * @return array{code: string, symbol: string, name: string, rate: float}
     */
    public function meta(?string $currencyCode = null): array
    {
        $currencies = config('audit.currencies', []);
        $code = strtoupper($currencyCode ?: (string) session('audit_currency', 'USD'));

        if (! isset($currencies[$code])) {
            $code = 'USD';
        }

        $meta = $currencies[$code] ?? [
            'code' => 'USD',
            'symbol' => '$',
            'name' => 'US Dollar',
            'rate' => 1.0,
        ];

        return [
            'code' => (string) $meta['code'],
            'symbol' => (string) $meta['symbol'],
            'name' => (string) $meta['name'],
            'rate' => (float) $meta['rate'],
        ];
    }

    /**
     * @return array<string, array{code: string, symbol: string, name: string, rate: float}>
     */
    public function supported(): array
    {
        return config('audit.currencies', []);
    }

    /**
     * Convert a USD-normalized base amount into the target display currency.
     */
    public function fromUsd(float|int|string $usdAmount, ?string $targetCurrency = null): float
    {
        $meta = $this->meta($targetCurrency);

        return round((float) $usdAmount * $meta['rate'], 2);
    }

    /**
     * Format a USD-normalized amount into the target display currency.
     */
    public function format(
        float|int|string $usdAmount,
        ?string $targetCurrency = null,
        bool $compact = false,
        int $decimals = 2,
    ): string {
        $meta = $this->meta($targetCurrency);
        $converted = (float) $usdAmount * $meta['rate'];
        $negative = $converted < 0;
        $abs = abs($converted);
        $prefix = ($negative ? '-' : '').$meta['symbol'];

        if ($compact) {
            if ($abs >= 1_000_000_000) {
                return $prefix.number_format($abs / 1_000_000_000, 2).'B';
            }
            if ($abs >= 1_000_000) {
                return $prefix.number_format($abs / 1_000_000, 2).'M';
            }
            if ($abs >= 1_000) {
                return $prefix.number_format($abs / 1_000, 1).'K';
            }
        }

        return $prefix.number_format($abs, $decimals);
    }
}
