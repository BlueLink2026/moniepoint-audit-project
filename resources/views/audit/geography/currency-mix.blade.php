@extends('layouts.app')

@section('title', 'Currency Mix')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $currencies = $data['currencies'];
        $rows = $data['rows'];
        $currencyMeta = $auditContext['currency'];
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Currency Mix
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('geography.map') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Geo Map</a>
                    <a href="{{ route('geography.behaviour') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Behaviour</a>
                    <a href="{{ route('geography.concentration') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Concentration</a>
                    <a href="{{ route('geography.currency-mix') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Currency Mix</a>
                    <a href="{{ route('geography.cx') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Customer CX</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Breaks down multi-currency transaction flows across operating markets, comparing local currency volumes, USD equivalents, and cross-currency failure exposure.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('geography.export') }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Summarize multi-currency volume distribution and FX exposure across geography_currency_summary.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Total Multi-Currency Volume</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_volume_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['total_txns']) }} transactions</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Active Currencies</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['active_currencies']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Normalized to USD base</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Leading Currency</div>
                <div class="mt-3 text-3xl font-bold text-[#B92622] mp-tabular">{{ $kpis['leading_currency'] }}</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">{{ number_format($kpis['leading_share_pct'], 1) }}% volume share</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Non-USD FX Share</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['non_usd_share_pct'], 1) }}%</div>
                <div class="mt-2 text-xs text-slate-500">Cross-currency FX exposure</div>
            </div>
        </section>

        {{-- Charts + Currency Cards --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Volume Share by Source Currency</h2>
                    <span class="text-xs text-slate-400">Multi-Currency Ledger</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="currencyMixDoughnut"></canvas>
                </div>
            </div>

            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Currency Portfolio Breakdown ({{ $currencyMeta['code'] }})</h2>
                    <span class="text-xs text-slate-500">Click a currency to filter</span>
                </div>
                <div class="mt-4 grid grid-cols-2 sm:grid-cols-3 gap-3">
                    @foreach ($currencies as $cur)
                        <a href="{{ route('geography.currency-mix', ['currency' => $filters['currency'] === $cur['currency'] ? 'all' : $cur['currency']]) }}"
                           class="rounded-xl p-4 border transition-all {{ $filters['currency'] === $cur['currency'] ? 'bg-[#FFF2F1]/70 border-[#B92622] ring-1 ring-[#B92622]' : 'bg-[#F7F7F7] border-slate-200/70 hover:border-[#B92622]/40' }}">
                            <div class="flex items-center justify-between">
                                <span class="font-mono text-sm font-bold text-[#221D1B]">{{ $cur['currency'] }}</span>
                                <span class="text-xs font-semibold text-[#B92622] mp-tabular">{{ number_format($cur['share_pct'], 1) }}%</span>
                            </div>
                            <div class="mt-2 text-lg font-bold text-[#221D1B] mp-tabular">{{ $currency->format($cur['volume_usd'], null, true) }}</div>
                            <div class="mt-1 text-[11px] text-slate-500 mp-tabular">{{ number_format($cur['txn_count']) }} transactions</div>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Filtered Corridor Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-[#221D1B]">
                    Currency Corridors {{ $filters['currency'] !== 'all' ? '('.$filters['currency'].')' : '(All Currencies)' }}
                </h2>
                @if ($filters['currency'] !== 'all')
                    <a href="{{ route('geography.currency-mix') }}" class="text-xs font-semibold text-[#B92622] hover:underline">Show all currencies</a>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Source Currency</th>
                            <th class="px-5 py-3.5">Country</th>
                            <th class="px-5 py-3.5">State / Region</th>
                            <th class="px-5 py-3.5">Channel</th>
                            <th class="px-5 py-3.5 text-right">Transactions</th>
                            <th class="px-5 py-3.5 text-right">Volume ({{ $currencyMeta['code'] }})</th>
                            <th class="px-5 py-3.5 text-right">Average Value</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            <tr data-inspect-type="currency_corridor"
                                data-inspect-id="{{ ($row['country'] ?? '').'-'.($row['channel'] ?? '') }}"
                                data-inspect-context="{{ json_encode(['country' => $row['country'] ?? '', 'state_region' => $row['state_region'] ?? '', 'channel' => $row['channel'] ?? '', 'currency' => $row['currency'] ?? '']) }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-mono font-bold text-[#B92622]">{{ $row['currency'] ?? '' }}</td>
                                <td class="px-5 py-3 font-medium text-[#221D1B]">{{ $row['country'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $row['state_region'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $row['channel'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right text-slate-700 mp-tabular">{{ number_format((int) ($row['txn_count'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format((float) ($row['volume_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right text-slate-600 mp-tabular">{{ $currency->format((float) ($row['avg_ticket_usd'] ?? 0)) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No currency corridors match the selected filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof window.Chart === 'undefined') return;

            const charts = @json($data['charts']);

            const ctx = document.getElementById('currencyMixDoughnut');
            if (ctx && charts.currency_labels.length > 0) {
                new window.Chart(ctx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.currency_labels,
                        datasets: [{
                            data: charts.currency_shares,
                            backgroundColor: ['#2B1919', '#B92622', '#B92622', '#D97757', '#E58A84', '#D97706', '#10B981'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '64%',
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 12, font: { size: 11 } } } },
                    },
                });
            }
        });
    </script>
@endpush
