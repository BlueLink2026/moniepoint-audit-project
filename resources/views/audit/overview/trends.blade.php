@extends('layouts.app')

@section('title', 'Executive Trends')

@section('content')
    @php
        $kpis = $trends['kpis'];
        $ratios = $trends['ratios'];
        $currencyMeta = $auditContext['currency'];
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Trends
                </h1>
                <div class="inline-flex items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('overview.exposure') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Exposure</a>
                    <a href="{{ route('overview.critical-findings') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Critical Findings</a>
                    <a href="{{ route('overview.control-health') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Control Health</a>
                    <a href="{{ route('overview.trends') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Trends</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Visualizes 24-month historical trends in transaction volume, revenue variance, reconciliation exposure, and exception counts to surface emerging risks early.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('overview.trends') }}" class="flex flex-wrap items-center gap-2">
                    <select name="country" onchange="this.form.submit()" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all" @selected($trends['selected_country'] === 'all')>All Countries</option>
                        @foreach ($trends['countries'] as $c)
                            <option value="{{ $c }}" @selected($trends['selected_country'] === $c)>{{ $c }}</option>
                        @endforeach
                    </select>
                    <select name="entity" onchange="this.form.submit()" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 focus:border-[#B92622] focus:outline-none">
                        @foreach ($ratios['entities'] as $ent)
                            <option value="{{ $ent }}" @selected($ratios['selected_entity'] === $ent)>{{ $ent }}</option>
                        @endforeach
                    </select>
                </form>

                <a href="{{ route('overview.trends.export', request()->query()) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    <span>Export CSV</span>
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Identify month-over-month fee leakage and transaction failure anomalies across revenue_summary_monthly and channel_failure_rates.')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    <span>AI Brief</span>
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Cumulative Gross Volume</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_volume_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">
                    {{ number_format($kpis['months_tracked']) }} months tracked | Latest {{ $kpis['latest_month'] }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Fee Capture Rate</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Actual / Expected</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['overall_capture_rate_pct'], 2) }}%
                </div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">
                    Leakage: {{ $currency->format($kpis['total_leakage_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Overall Failure Rate</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">Channel Health</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['overall_failure_rate_pct'], 2) }}%
                </div>
                <div class="mt-2 text-xs text-slate-500">Across all payment channels</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Regulatory Breach Months</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $kpis['breach_months_count'] > 0 ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                        {{ $ratios['selected_entity'] }}
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['breach_months_count']) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">24-month CAR, Liquidity, NPL &amp; CTI</div>
            </div>
        </section>

        {{-- Primary Trend Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Expected vs. Actual Fee Revenue ({{ $currencyMeta['code'] }})</h2>
                    <span class="text-xs text-slate-400">Monthly Fee Schedule</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="revenueTrendChart"></canvas>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Unauthorized Leakage &amp; Capture Rate (%)</h2>
                    <span class="text-xs text-slate-400">Revenue Assurance</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="leakageTrendChart"></canvas>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Transaction Failure &amp; Pending Rates (%)</h2>
                    <span class="text-xs text-slate-400">Payment Channel Health</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="failureTrendChart"></canvas>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Capital Adequacy (CAR) &amp; Liquidity vs. Thresholds</h2>
                    <a href="{{ route('operations.ratios') }}" class="text-xs font-semibold text-[#B92622] hover:text-[#971E18]">
                        Full ratios &rarr;
                    </a>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="regulatoryTrendChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Monthly Summary Ledger --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-[#221D1B]">Monthly Performance Series</h2>
                <span class="text-xs text-slate-500 mp-tabular">{{ count($trends['series_desc']) }} periods</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Period</th>
                            <th class="px-5 py-3.5 text-right">Transactions</th>
                            <th class="px-5 py-3.5 text-right">Gross Volume</th>
                            <th class="px-5 py-3.5 text-right">Expected Fee</th>
                            <th class="px-5 py-3.5 text-right">Actual Fee</th>
                            <th class="px-5 py-3.5 text-right">Leakage</th>
                            <th class="px-5 py-3.5 text-right">Capture %</th>
                            <th class="px-5 py-3.5 text-right">Failure %</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($trends['series_desc'] as $row)
                            <tr data-inspect-type="trend_period"
                                data-inspect-id="{{ $row['period_month'] }}"
                                data-inspect-context="{{ json_encode(['period_month' => $row['period_month'], 'country' => $trends['selected_country']]) }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B]">{{ $row['period_month'] }}</td>
                                <td class="px-5 py-3 text-right text-slate-700 mp-tabular">{{ number_format($row['txn_count']) }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format($row['gross_volume_usd'], null, true) }}</td>
                                <td class="px-5 py-3 text-right text-slate-700 mp-tabular">{{ $currency->format($row['expected_revenue_usd']) }}</td>
                                <td class="px-5 py-3 text-right text-slate-700 mp-tabular">{{ $currency->format($row['actual_revenue_usd']) }}</td>
                                <td class="px-5 py-3 text-right font-semibold {{ $row['unauthorized_leakage_usd'] > 0 ? 'text-rose-700' : 'text-emerald-700' }} mp-tabular">
                                    {{ $currency->format($row['unauthorized_leakage_usd']) }}
                                </td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ number_format($row['capture_rate_pct'], 2) }}%</td>
                                <td class="px-5 py-3 text-right font-semibold {{ $row['failure_rate_pct'] >= 7 ? 'text-rose-700' : 'text-slate-700' }} mp-tabular">
                                    {{ number_format($row['failure_rate_pct'], 2) }}%
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No trend records available for the selected filter.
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

            const payload = @json($trends['chart_payload']);
            const ratioPayload = @json($ratios['chart_payload']);
            const rate = {{ (float) $currencyMeta['rate'] }};
            const symbol = @json($currencyMeta['symbol']);

            const revCtx = document.getElementById('revenueTrendChart');
            if (revCtx && payload.labels.length > 0) {
                new window.Chart(revCtx, {
                    type: 'line',
                    data: {
                        labels: payload.labels,
                        datasets: [
                            {
                                label: 'Expected Fee',
                                data: payload.expectedRevenue.map(v => Number((v * rate).toFixed(2))),
                                borderColor: '#2B1919',
                                backgroundColor: 'rgba(11, 37, 69, 0.08)',
                                borderWidth: 2,
                                tension: 0.25,
                            },
                            {
                                label: 'Actual Fee',
                                data: payload.actualRevenue.map(v => Number((v * rate).toFixed(2))),
                                borderColor: '#B92622',
                                backgroundColor: 'rgba(0, 82, 255, 0.12)',
                                borderWidth: 2,
                                fill: true,
                                tension: 0.25,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                        scales: {
                            y: {
                                grid: { color: '#F1F5F9' },
                                ticks: { callback: (v) => `${symbol}${Number(v).toLocaleString()}`, font: { size: 11 } },
                            },
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } },
                        },
                    },
                });
            }

            const leakCtx = document.getElementById('leakageTrendChart');
            if (leakCtx && payload.labels.length > 0) {
                new window.Chart(leakCtx, {
                    type: 'bar',
                    data: {
                        labels: payload.labels,
                        datasets: [
                            {
                                type: 'bar',
                                label: 'Unauthorized Leakage',
                                data: payload.leakage.map(v => Number((v * rate).toFixed(2))),
                                backgroundColor: 'rgba(225, 29, 72, 0.78)',
                                borderRadius: 4,
                                yAxisID: 'y',
                            },
                            {
                                type: 'line',
                                label: 'Capture Rate %',
                                data: payload.captureRate,
                                borderColor: '#B92622',
                                borderWidth: 2,
                                tension: 0.25,
                                yAxisID: 'y1',
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                        scales: {
                            y: {
                                position: 'left',
                                grid: { color: '#F1F5F9' },
                                ticks: { callback: (v) => `${symbol}${Number(v).toLocaleString()}`, font: { size: 10 } },
                            },
                            y1: {
                                position: 'right',
                                min: 80,
                                max: 101,
                                grid: { display: false },
                                ticks: { callback: (v) => `${v}%`, font: { size: 10 } },
                            },
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } },
                        },
                    },
                });
            }

            const failCtx = document.getElementById('failureTrendChart');
            if (failCtx && payload.labels.length > 0) {
                new window.Chart(failCtx, {
                    type: 'line',
                    data: {
                        labels: payload.labels,
                        datasets: [
                            {
                                label: 'Failure Rate %',
                                data: payload.failureRate,
                                borderColor: '#E11D48',
                                backgroundColor: 'rgba(225, 29, 72, 0.08)',
                                borderWidth: 2,
                                fill: true,
                                tension: 0.25,
                            },
                            {
                                label: 'Pending Rate %',
                                data: payload.pendingRate,
                                borderColor: '#D97706',
                                borderWidth: 2,
                                tension: 0.25,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                        scales: {
                            y: { grid: { color: '#F1F5F9' }, ticks: { callback: (v) => `${v}%`, font: { size: 11 } } },
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } },
                        },
                    },
                });
            }

            const regCtx = document.getElementById('regulatoryTrendChart');
            if (regCtx && ratioPayload.labels.length > 0) {
                new window.Chart(regCtx, {
                    type: 'line',
                    data: {
                        labels: ratioPayload.labels,
                        datasets: [
                            {
                                label: 'CAR %',
                                data: ratioPayload.car,
                                borderColor: '#B92622',
                                borderWidth: 2,
                                tension: 0.25,
                            },
                            {
                                label: 'CAR Floor',
                                data: ratioPayload.carThreshold,
                                borderColor: '#E11D48',
                                borderDash: [5, 4],
                                borderWidth: 1.5,
                                pointRadius: 0,
                            },
                            {
                                label: 'Liquidity %',
                                data: ratioPayload.liquidity,
                                borderColor: '#D97757',
                                borderWidth: 2,
                                tension: 0.25,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                        scales: {
                            y: { grid: { color: '#F1F5F9' }, ticks: { callback: (v) => `${v}%`, font: { size: 11 } } },
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
