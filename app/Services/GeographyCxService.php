<?php

namespace App\Services;

class GeographyCxService
{
    public function __construct(
        private readonly BigQueryService $bigQuery,
    ) {}

    /**
     * PRD 9: Global Country -> State/Region Geo Map & Multi-Currency / Channel CX Analytics.
     *
     * @return array<string, mixed>
     */
    public function getGeographyCxData(): array
    {
        $result = $this->bigQuery->fetchTable('geography_currency_summary', [], 2000);
        $rows = $result['rows'];

        $totalVolumeUsd = 0.0;
        $totalTxns = 0;
        $weightedFailureSum = 0.0;

        $countryAgg = [];
        $currencyAgg = [];
        $channelAgg = [];
        $statesByCountry = [];

        foreach ($rows as $row) {
            $country = (string) ($row['country'] ?? 'Unknown');
            $code = (string) ($row['country_code'] ?? '');
            $state = (string) ($row['state_region'] ?? 'National');
            $currency = (string) ($row['currency'] ?? 'USD');
            $channel = (string) ($row['channel'] ?? 'POS Terminal');
            $txns = (int) ($row['txn_count'] ?? 0);
            $vol = (float) ($row['volume_usd'] ?? 0);
            $failPct = (float) ($row['failure_rate_pct'] ?? 0);

            $totalVolumeUsd += $vol;
            $totalTxns += $txns;
            $weightedFailureSum += $failPct * max(1, $txns);

            // Country aggregation
            if (! isset($countryAgg[$country])) {
                $countryAgg[$country] = [
                    'country' => $country,
                    'country_code' => $code,
                    'currency' => $currency,
                    'txn_count' => 0,
                    'volume_usd' => 0.0,
                    'fail_weighted' => 0.0,
                    'states' => [],
                    'channels' => [],
                ];
            }
            $countryAgg[$country]['txn_count'] += $txns;
            $countryAgg[$country]['volume_usd'] += $vol;
            $countryAgg[$country]['fail_weighted'] += $failPct * max(1, $txns);

            // State aggregation inside country
            if (! isset($statesByCountry[$country][$state])) {
                $statesByCountry[$country][$state] = [
                    'state_region' => $state,
                    'currency' => $currency,
                    'txn_count' => 0,
                    'volume_usd' => 0.0,
                    'fail_weighted' => 0.0,
                ];
            }
            $statesByCountry[$country][$state]['txn_count'] += $txns;
            $statesByCountry[$country][$state]['volume_usd'] += $vol;
            $statesByCountry[$country][$state]['fail_weighted'] += $failPct * max(1, $txns);

            // Country-level channel breakdown
            if (! isset($countryAgg[$country]['channels'][$channel])) {
                $countryAgg[$country]['channels'][$channel] = ['channel' => $channel, 'txn_count' => 0, 'volume_usd' => 0.0, 'fail_weighted' => 0.0];
            }
            $countryAgg[$country]['channels'][$channel]['txn_count'] += $txns;
            $countryAgg[$country]['channels'][$channel]['volume_usd'] += $vol;
            $countryAgg[$country]['channels'][$channel]['fail_weighted'] += $failPct * max(1, $txns);

            // Global currency mix
            if (! isset($currencyAgg[$currency])) {
                $currencyAgg[$currency] = ['currency' => $currency, 'txn_count' => 0, 'volume_usd' => 0.0, 'fail_weighted' => 0.0];
            }
            $currencyAgg[$currency]['txn_count'] += $txns;
            $currencyAgg[$currency]['volume_usd'] += $vol;
            $currencyAgg[$currency]['fail_weighted'] += $failPct * max(1, $txns);

            // Global channel CX
            if (! isset($channelAgg[$channel])) {
                $channelAgg[$channel] = ['channel' => $channel, 'txn_count' => 0, 'volume_usd' => 0.0, 'fail_weighted' => 0.0];
            }
            $channelAgg[$channel]['txn_count'] += $txns;
            $channelAgg[$channel]['volume_usd'] += $vol;
            $channelAgg[$channel]['fail_weighted'] += $failPct * max(1, $txns);
        }

        // Normalize country summaries (ordered by volume descending -> US #1, Nigeria #2, UK #3, etc.)
        $countries = [];
        foreach ($countryAgg as $countryName => $c) {
            $states = array_values(array_map(function (array $s): array {
                return [
                    'state_region' => $s['state_region'],
                    'currency' => $s['currency'],
                    'txn_count' => $s['txn_count'],
                    'volume_usd' => round($s['volume_usd'], 2),
                    'avg_ticket_usd' => $s['txn_count'] > 0 ? round($s['volume_usd'] / $s['txn_count'], 2) : 0.0,
                    'failure_rate_pct' => $s['txn_count'] > 0 ? round($s['fail_weighted'] / $s['txn_count'], 2) : 0.0,
                ];
            }, $statesByCountry[$countryName] ?? []));
            usort($states, fn (array $a, array $b): int => $b['volume_usd'] <=> $a['volume_usd']);

            $channels = array_values(array_map(fn (array $ch): array => [
                'channel' => $ch['channel'],
                'txn_count' => $ch['txn_count'],
                'volume_usd' => round($ch['volume_usd'], 2),
                'failure_rate_pct' => $ch['txn_count'] > 0 ? round($ch['fail_weighted'] / $ch['txn_count'], 2) : 0.0,
            ], $c['channels']));
            usort($channels, fn (array $a, array $b): int => $b['volume_usd'] <=> $a['volume_usd']);

            $countries[] = [
                'country' => $c['country'],
                'country_code' => $c['country_code'],
                'currency' => $c['currency'],
                'txn_count' => $c['txn_count'],
                'volume_usd' => round($c['volume_usd'], 2),
                'share_pct' => $totalVolumeUsd > 0 ? round(($c['volume_usd'] / $totalVolumeUsd) * 100, 1) : 0.0,
                'avg_ticket_usd' => $c['txn_count'] > 0 ? round($c['volume_usd'] / $c['txn_count'], 2) : 0.0,
                'failure_rate_pct' => $c['txn_count'] > 0 ? round($c['fail_weighted'] / $c['txn_count'], 2) : 0.0,
                'states' => $states,
                'channels' => $channels,
            ];
        }
        usort($countries, fn (array $a, array $b): int => $b['volume_usd'] <=> $a['volume_usd']);

        $currencies = array_values(array_map(fn (array $cur): array => [
            'currency' => $cur['currency'],
            'txn_count' => $cur['txn_count'],
            'volume_usd' => round($cur['volume_usd'], 2),
            'share_pct' => $totalVolumeUsd > 0 ? round(($cur['volume_usd'] / $totalVolumeUsd) * 100, 1) : 0.0,
            'failure_rate_pct' => $cur['txn_count'] > 0 ? round($cur['fail_weighted'] / $cur['txn_count'], 2) : 0.0,
        ], $currencyAgg));
        usort($currencies, fn (array $a, array $b): int => $b['volume_usd'] <=> $a['volume_usd']);

        $channelsGlobal = array_values(array_map(fn (array $ch): array => [
            'channel' => $ch['channel'],
            'txn_count' => $ch['txn_count'],
            'volume_usd' => round($ch['volume_usd'], 2),
            'share_pct' => $totalVolumeUsd > 0 ? round(($ch['volume_usd'] / $totalVolumeUsd) * 100, 1) : 0.0,
            'failure_rate_pct' => $ch['txn_count'] > 0 ? round($ch['fail_weighted'] / $ch['txn_count'], 2) : 0.0,
        ], $channelAgg));
        usort($channelsGlobal, fn (array $a, array $b): int => $b['failure_rate_pct'] <=> $a['failure_rate_pct']);

        return [
            'source' => $result['source'],
            'rows' => $rows,
            'countries' => $countries,
            'currencies' => $currencies,
            'channels' => $channelsGlobal,
            'kpis' => [
                'total_volume_usd' => round($totalVolumeUsd, 2),
                'total_txns' => $totalTxns,
                'global_failure_rate_pct' => $totalTxns > 0 ? round($weightedFailureSum / $totalTxns, 2) : 0.0,
                'active_markets' => count($countries),
                'active_currencies' => count($currencies),
                'top_market' => $countries[0]['country'] ?? 'United States',
                'highest_failure_channel' => $channelsGlobal[0]['channel'] ?? 'POS Terminal',
                'highest_failure_rate_pct' => $channelsGlobal[0]['failure_rate_pct'] ?? 0.0,
            ],
        ];
    }

    /**
     * Customer Behaviour analytics powered 100% by live BigQuery `customer_behaviour_concentration`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getCustomerBehaviourData(array $filters = []): array
    {
        $result = $this->bigQuery->fetchTable('customer_behaviour_concentration', [], 3000, 'total_volume_usd', 'DESC');
        $allRows = $result['rows'];

        $countries = $this->distinctSorted($allRows, 'country');
        $segments = $this->distinctSorted($allRows, 'customer_segment');
        $channels = $this->distinctSorted($allRows, 'primary_channel');

        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $selectedSegment = trim((string) ($filters['customer_segment'] ?? 'all'));
        $selectedChannel = trim((string) ($filters['primary_channel'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));

        $rows = array_values(array_filter($allRows, function (array $row) use ($selectedCountry, $selectedSegment, $selectedChannel, $search): bool {
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($selectedSegment !== '' && $selectedSegment !== 'all' && (string) ($row['customer_segment'] ?? '') !== $selectedSegment) {
                return false;
            }
            if ($selectedChannel !== '' && $selectedChannel !== 'all' && (string) ($row['primary_channel'] ?? '') !== $selectedChannel) {
                return false;
            }
            if ($search !== '') {
                $haystack = strtolower(implode(' ', [
                    (string) ($row['customer_id'] ?? ''),
                    (string) ($row['country'] ?? ''),
                    (string) ($row['state'] ?? ''),
                    (string) ($row['primary_channel'] ?? ''),
                    (string) ($row['primary_product'] ?? ''),
                ]));
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        $count = count($rows);
        $totalTxns = 0;
        $totalVolUsd = 0.0;
        $highFriction = 0;
        $fraudFlagged = 0;
        $bySegment = [];
        $byChannel = [];

        foreach ($rows as $row) {
            $txns = (int) ($row['txn_count'] ?? 0);
            $vol = (float) ($row['total_volume_usd'] ?? 0);
            $failRate = (float) ($row['failure_rate_pct'] ?? 0);
            $fraud = (int) ($row['fraud_flags'] ?? 0);
            $seg = (string) ($row['customer_segment'] ?? 'Retail');
            $ch = (string) ($row['primary_channel'] ?? 'Other');

            $totalTxns += $txns;
            $totalVolUsd += $vol;
            if ($failRate >= 15.0) {
                $highFriction++;
            }
            if ($fraud > 0) {
                $fraudFlagged++;
            }

            if (! isset($bySegment[$seg])) {
                $bySegment[$seg] = ['customers' => 0, 'volume' => 0.0, 'txns' => 0];
            }
            $bySegment[$seg]['customers']++;
            $bySegment[$seg]['volume'] += $vol;
            $bySegment[$seg]['txns'] += $txns;

            $byChannel[$ch] = ($byChannel[$ch] ?? 0) + 1;
        }

        uasort($bySegment, fn (array $a, array $b): int => $b['volume'] <=> $a['volume']);
        arsort($byChannel);

        return [
            'source' => $result['source'],
            'rows' => array_slice($rows, 0, 200),
            'all_rows' => $rows,
            'filters' => [
                'country' => $selectedCountry ?: 'all',
                'customer_segment' => $selectedSegment ?: 'all',
                'primary_channel' => $selectedChannel ?: 'all',
                'search' => (string) ($filters['search'] ?? ''),
            ],
            'options' => [
                'countries' => $countries,
                'segments' => $segments,
                'channels' => $channels,
            ],
            'kpis' => [
                'active_customers' => $count,
                'total_txns' => $totalTxns,
                'avg_txns_per_customer' => $count > 0 ? round($totalTxns / $count, 1) : 0.0,
                'avg_ticket_usd' => $totalTxns > 0 ? round($totalVolUsd / $totalTxns, 2) : 0.0,
                'high_friction_customers' => $highFriction,
                'fraud_flagged_customers' => $fraudFlagged,
                'total_volume_usd' => round($totalVolUsd, 2),
            ],
            'charts' => [
                'segment_labels' => array_keys($bySegment),
                'segment_volume_usd' => array_values(array_map(fn (array $s): float => round($s['volume'], 2), $bySegment)),
                'segment_customers' => array_values(array_map(fn (array $s): int => $s['customers'], $bySegment)),
                'channel_labels' => array_keys($byChannel),
                'channel_customers' => array_values($byChannel),
            ],
        ];
    }

    /**
     * Concentration Risk analytics powered 100% by BigQuery `customer_behaviour_concentration` & `geography_currency_summary`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getConcentrationRiskData(array $filters = []): array
    {
        $custResult = $this->bigQuery->fetchTable('customer_behaviour_concentration', [], 3000, 'total_volume_usd', 'DESC');
        $geo = $this->getGeographyCxData();

        $allCustomers = $custResult['rows'];
        $countries = $this->distinctSorted($allCustomers, 'country');
        $segments = $this->distinctSorted($allCustomers, 'customer_segment');

        $selectedCountry = trim((string) ($filters['country'] ?? 'all'));
        $selectedSegment = trim((string) ($filters['customer_segment'] ?? 'all'));

        $customers = array_values(array_filter($allCustomers, function (array $row) use ($selectedCountry, $selectedSegment): bool {
            if ($selectedCountry !== '' && $selectedCountry !== 'all' && (string) ($row['country'] ?? '') !== $selectedCountry) {
                return false;
            }
            if ($selectedSegment !== '' && $selectedSegment !== 'all' && (string) ($row['customer_segment'] ?? '') !== $selectedSegment) {
                return false;
            }

            return true;
        }));

        usort($customers, fn (array $a, array $b): int => ((float) ($b['total_volume_usd'] ?? 0)) <=> ((float) ($a['total_volume_usd'] ?? 0)));

        $scopedVol = array_sum(array_map(fn (array $r): float => (float) ($r['total_volume_usd'] ?? 0), $customers));
        $top10 = array_slice($customers, 0, 10);
        $top25 = array_slice($customers, 0, 25);
        $top10Vol = array_sum(array_map(fn (array $r): float => (float) ($r['total_volume_usd'] ?? 0), $top10));
        $top25Vol = array_sum(array_map(fn (array $r): float => (float) ($r['total_volume_usd'] ?? 0), $top25));

        $top10Share = $scopedVol > 0 ? round(($top10Vol / $scopedVol) * 100, 2) : 0.0;
        $top25Share = $scopedVol > 0 ? round(($top25Vol / $scopedVol) * 100, 2) : 0.0;
        $largestShare = ($scopedVol > 0 && isset($customers[0]))
            ? round((((float) ($customers[0]['total_volume_usd'] ?? 0)) / $scopedVol) * 100, 2)
            : 0.0;

        $geoCountries = $geo['countries'];
        $topCountryName = $geoCountries[0]['country'] ?? 'N/A';
        $topCountryShare = (float) ($geoCountries[0]['share_pct'] ?? 0.0);
        $top3CountriesShare = round(array_sum(array_map(fn (array $c): float => (float) ($c['share_pct'] ?? 0), array_slice($geoCountries, 0, 3))), 1);

        $top15 = array_slice($customers, 0, 15);

        return [
            'source' => $custResult['source'],
            'top_customers' => array_slice($customers, 0, 100),
            'countries' => $geoCountries,
            'filters' => [
                'country' => $selectedCountry ?: 'all',
                'customer_segment' => $selectedSegment ?: 'all',
            ],
            'options' => [
                'countries' => $countries,
                'segments' => $segments,
            ],
            'kpis' => [
                'scoped_volume_usd' => round($scopedVol, 2),
                'customer_count' => count($customers),
                'top10_share_pct' => $top10Share,
                'top25_share_pct' => $top25Share,
                'largest_customer_share_pct' => $largestShare,
                'top_country_name' => $topCountryName,
                'top_country_share_pct' => $topCountryShare,
                'top3_countries_share_pct' => $top3CountriesShare,
            ],
            'charts' => [
                'top15_ids' => array_map(fn (array $c): string => (string) ($c['customer_id'] ?? ''), $top15),
                'top15_volume_usd' => array_map(fn (array $c): float => round((float) ($c['total_volume_usd'] ?? 0), 2), $top15),
                'country_labels' => array_map(fn (array $c): string => (string) $c['country'], $geoCountries),
                'country_shares' => array_map(fn (array $c): float => (float) $c['share_pct'], $geoCountries),
            ],
        ];
    }

    /**
     * Multi-Currency Mix powered 100% by live BigQuery `geography_currency_summary`.
     *
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function getCurrencyMixData(array $filters = []): array
    {
        $base = $this->getGeographyCxData();
        $selectedCurrency = trim((string) ($filters['currency'] ?? 'all'));

        $allCurrencies = $base['currencies'];
        $currencyNames = array_map(fn (array $c): string => (string) $c['currency'], $allCurrencies);

        $filteredRows = array_values(array_filter($base['rows'], function (array $row) use ($selectedCurrency): bool {
            if ($selectedCurrency !== '' && $selectedCurrency !== 'all' && (string) ($row['currency'] ?? '') !== $selectedCurrency) {
                return false;
            }

            return true;
        }));

        $usdVolume = 0.0;
        $totalVol = (float) $base['kpis']['total_volume_usd'];
        foreach ($allCurrencies as $c) {
            if (($c['currency'] ?? '') === 'USD') {
                $usdVolume = (float) ($c['volume_usd'] ?? 0);
            }
        }
        $nonUsdShare = $totalVol > 0 ? round((($totalVol - $usdVolume) / $totalVol) * 100, 1) : 0.0;

        return [
            'source' => $base['source'],
            'currencies' => $allCurrencies,
            'rows' => array_slice($filteredRows, 0, 200),
            'filters' => [
                'currency' => $selectedCurrency ?: 'all',
            ],
            'options' => [
                'currencies' => $currencyNames,
            ],
            'kpis' => [
                'active_currencies' => count($allCurrencies),
                'total_volume_usd' => $totalVol,
                'total_txns' => (int) $base['kpis']['total_txns'],
                'leading_currency' => $allCurrencies[0]['currency'] ?? 'USD',
                'leading_share_pct' => (float) ($allCurrencies[0]['share_pct'] ?? 0.0),
                'non_usd_share_pct' => $nonUsdShare,
            ],
            'charts' => [
                'currency_labels' => array_map(fn (array $c): string => (string) $c['currency'], $allCurrencies),
                'currency_volume_usd' => array_map(fn (array $c): float => (float) $c['volume_usd'], $allCurrencies),
                'currency_shares' => array_map(fn (array $c): float => (float) $c['share_pct'], $allCurrencies),
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, string>
     */
    private function distinctSorted(array $rows, string $column): array
    {
        $values = array_values(array_unique(array_filter(array_map(
            fn (array $r): string => trim((string) ($r[$column] ?? '')),
            $rows,
        ), fn (string $v): bool => $v !== '')));

        sort($values);

        return $values;
    }
}
