@extends('layouts.app')

@section('title', 'Cost-to-Serve Analysis')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
        $fxRate = (float) $currencyMeta['rate'];
        $symbol = $currencyMeta['symbol'];
    @endphp

    <div class="space-y-6" x-data="{ search: '', country: 'all', lossOnly: false }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Cost-to-Serve Analysis
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('operations.uptime') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Uptime</a>
                    <a href="{{ route('operations.failure-rates') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Failure Rates</a>
                    <a href="{{ route('operations.processing-delays') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Delays</a>
                    <a href="{{ route('operations.cost-to-serve') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Cost to Serve</a>
                    <a href="{{ route('operations.ratios') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Ratios</a>
                    {{-- Hidden for demo: <a href="{{ route('operations.data-freshness') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Data Freshness</a> --}}
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Compares gross fee revenue against processing and settlement costs across countries and payment rails to highlight low-margin or loss-making corridors.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('revenue.fee-leakage') }}"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    &larr; Fee Leakage
                </a>
                <a href="{{ route('revenue.cost-to-serve.export') }}"
                   class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Hero KPI Row --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Net Margin</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-500/20 text-emerald-200 border border-emerald-400/30 mp-tabular">
                        {{ number_format($kpis['net_margin_pct'], 1) }}%
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['net_margin_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Gross Revenue</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ $currency->format($kpis['gross_revenue_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Cost</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ $currency->format($kpis['total_cost_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-rose-50/70 p-5 shadow-sm border border-rose-200">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-rose-700">Loss-Making</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-600 text-white mp-tabular">
                        -{{ $currency->format($kpis['loss_amount_usd'], null, true) }}
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold text-rose-900 mp-tabular">
                    {{ $kpis['loss_making_count'] }} corridors
                </div>
            </div>
        </section>

        {{-- Combo Charts Row --}}
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Monthly Revenue vs. Cost &amp; Margin %</h2>
                <div class="relative h-72">
                    <canvas id="chart-cts-monthly"></canvas>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Channel Unit Economics</h2>
                <div class="relative h-72">
                    <canvas id="chart-cts-channel"></canvas>
                </div>
            </div>
        </section>

        {{-- Corridor Profitability Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Corridor Profitability</h2>

                <div class="flex flex-wrap items-center gap-3">
                    <input type="text"
                           x-model="search"
                           placeholder="Search country or channel..."
                           class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-[#B92622] focus:outline-none">

                    <select x-model="country" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Countries</option>
                        @foreach ($data['filters']['countries'] as $ctry)
                            <option value="{{ $ctry }}">{{ $ctry }}</option>
                        @endforeach
                    </select>

                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-rose-700 cursor-pointer select-none">
                        <input type="checkbox" x-model="lossOnly" class="rounded border-rose-300 text-rose-600 focus:ring-rose-500">
                        <span>Loss-making only</span>
                    </label>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Country / Corridor</th>
                            <th class="px-5 py-3.5">Channel</th>
                            <th class="px-5 py-3.5 text-right">Volume</th>
                            <th class="px-5 py-3.5 text-right">Gross Revenue</th>
                            <th class="px-5 py-3.5 text-right">Total Cost</th>
                            <th class="px-5 py-3.5 text-right">Net Margin ({{ $currencyMeta['code'] }})</th>
                            <th class="px-5 py-3.5 text-right">Margin %</th>
                            <th class="px-5 py-3.5 text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach ($data['corridors'] as $row)
                            @php
                                $isLoss = (bool) $row['is_loss_making'];
                                $searchKey = strtolower($row['country'].' '.$row['channel'].' '.$row['currency']);
                            @endphp
                            <tr x-show="(!lossOnly || {{ $isLoss ? 'true' : 'false' }}) && (country === 'all' || country === @js($row['country'])) && (@js($searchKey).includes(search.toLowerCase()))"
                                data-inspect-type="cost_corridor"
                                data-inspect-id="{{ $row['country'].'-'.$row['channel'] }}"
                                data-inspect-context="{{ json_encode(['country' => $row['country'], 'channel' => $row['channel']]) }}"
                                class="cursor-pointer {{ $isLoss ? 'bg-rose-50/70 hover:bg-rose-100/70' : 'hover:bg-[#FFF2F1]/45' }} transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-semibold {{ $isLoss ? 'text-rose-950' : 'text-[#221D1B]' }}">{{ $row['country'] }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $row['currency'] }} currency</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap font-medium {{ $isLoss ? 'text-rose-900' : 'text-slate-700' }}">
                                    {{ $row['channel'] }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right text-slate-600">
                                    {{ number_format($row['txn_count']) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-medium text-slate-800">
                                    {{ $currency->format($row['gross_revenue_usd'], null, true) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right text-slate-700">
                                    {{ $currency->format($row['total_cost_usd'], null, true) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold {{ $isLoss ? 'text-rose-700' : 'text-emerald-700' }}">
                                    {{ $currency->format($row['net_margin_usd'], null, true) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold {{ $isLoss ? 'text-rose-700' : 'text-[#221D1B]' }}">
                                    {{ number_format($row['net_margin_pct'], 2) }}%
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                    @if ($isLoss)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold bg-rose-600 text-white">
                                            Loss-Making
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Profitable
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (!window.Chart) return;

            const fxRate = @json($fxRate);
            const symbol = @json($symbol);
            const monthly = @json($data['charts']['monthly_combo']);
            const channel = @json($data['charts']['channel_combo']);

            const formatVal = (v) => {
                const n = Number(v);
                if (Math.abs(n) >= 1e9) return `${symbol}${(n / 1e9).toFixed(2)}B`;
                if (Math.abs(n) >= 1e6) return `${symbol}${(n / 1e6).toFixed(2)}M`;
                if (Math.abs(n) >= 1e3) return `${symbol}${(n / 1e3).toFixed(1)}K`;
                return `${symbol}${n.toFixed(0)}`;
            };

            const buildComboChart = (canvasId, dataset) => {
                const ctx = document.getElementById(canvasId);
                if (!ctx) return;

                new window.Chart(ctx, {
                    data: {
                        labels: dataset.labels,
                        datasets: [
                            {
                                type: 'bar',
                                label: 'Gross Revenue',
                                data: dataset.revenue_usd.map((v) => Number((v * fxRate).toFixed(2))),
                                backgroundColor: '#B92622',
                                borderRadius: 5,
                                yAxisID: 'y',
                            },
                            {
                                type: 'bar',
                                label: 'Total Cost',
                                data: dataset.cost_usd.map((v) => Number((v * fxRate).toFixed(2))),
                                backgroundColor: '#94A3B8',
                                borderRadius: 5,
                                yAxisID: 'y',
                            },
                            {
                                type: 'line',
                                label: 'Net Margin %',
                                data: dataset.margin_pct,
                                borderColor: '#2B1919',
                                backgroundColor: '#2B1919',
                                borderWidth: 2.5,
                                tension: 0.25,
                                pointRadius: 4,
                                yAxisID: 'y1',
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { position: 'bottom', labels: { font: { size: 11, weight: '600' }, color: '#475569' } },
                            tooltip: {
                                backgroundColor: '#221D1B',
                                callbacks: {
                                    label: (c) => c.dataset.yAxisID === 'y1'
                                        ? `${c.dataset.label}: ${Number(c.parsed.y).toFixed(2)}%`
                                        : `${c.dataset.label}: ${formatVal(c.parsed.y)}`,
                                },
                            },
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { color: '#334155', font: { size: 11, weight: '600' } } },
                            y: { position: 'left', grid: { color: '#F1F5F9' }, ticks: { color: '#64748B', callback: formatVal } },
                            y1: { position: 'right', grid: { drawOnChartArea: false }, ticks: { color: '#2B1919', callback: (v) => `${v}%` } },
                        },
                    },
                });
            };

            buildComboChart('chart-cts-monthly', monthly);
            buildComboChart('chart-cts-channel', channel);
        });
    </script>
@endpush
