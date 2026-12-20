@extends('layouts.app')

@section('title', 'Actual Revenue')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
        $currencyMeta = $auditContext['currency'];
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Actual Revenue
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('revenue.expected') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Expected</a>
                    <a href="{{ route('revenue.actual') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Actual</a>
                    <a href="{{ route('revenue.fee-leakage') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Undercharging</a>
                    <a href="{{ route('revenue.overcharging') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Overcharging</a>
                    <a href="{{ route('revenue.recovery') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Recovery</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Displays realized fee income collected across channels, products, and currencies, comparing billed revenue against expected performance and concession waivers.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('revenue.summary.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Compare actual collected fees against expected fees in revenue_summary_monthly and separate valid concessions from unauthorized leakage.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Actual Collected Fees</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_actual_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">
                    Capture rate: {{ number_format($kpis['capture_rate_pct'], 2) }}%
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Approved Concessions</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ $currency->format($kpis['total_concessions_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Authorized fee waivers</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Unauthorized Leakage</span>
                    <a href="{{ route('revenue.fee-leakage') }}" class="text-[11px] font-semibold text-[#B92622] hover:underline">Inspect &rarr;</a>
                </div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">
                    {{ $currency->format($kpis['total_leakage_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Unapproved fee shortfalls</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Net Fee Variance</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ $currency->format($kpis['total_variance_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Actual minus contracted expected</div>
            </div>
        </section>

        {{-- Filters --}}
        <form method="GET" action="{{ route('revenue.actual') }}" class="rounded-2xl bg-white p-4 shadow-sm border border-slate-100 grid grid-cols-1 sm:grid-cols-4 gap-3">
            <select name="country" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <option value="all">All Countries</option>
                @foreach ($options['countries'] as $c)
                    <option value="{{ $c }}" @selected($filters['country'] === $c)>{{ $c }}</option>
                @endforeach
            </select>

            <select name="channel" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <option value="all">All Channels</option>
                @foreach ($options['channels'] as $ch)
                    <option value="{{ $ch }}" @selected($filters['channel'] === $ch)>{{ $ch }}</option>
                @endforeach
            </select>

            <select name="currency" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <option value="all">All Source Currencies</option>
                @foreach ($options['currencies'] as $cur)
                    <option value="{{ $cur }}" @selected($filters['currency'] === $cur)>{{ $cur }}</option>
                @endforeach
            </select>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                    Apply
                </button>
                <a href="{{ route('revenue.actual') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                    Reset
                </a>
            </div>
        </form>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Actual vs. Expected Revenue &amp; Concessions ({{ $currencyMeta['code'] }})</h2>
                    <span class="text-xs text-slate-400">Fee Collection Schedule</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="actualVsExpectedChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Fee Capture Rate by Channel (%)</h2>
                    <span class="text-xs text-slate-500">Target 100%</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="actualCaptureChannelChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-[#221D1B]">Actual Revenue Collection Ledger</h2>
                <span class="text-xs text-slate-500 mp-tabular">Showing {{ count($rows) }} rows</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Period</th>
                            <th class="px-5 py-3.5">Country</th>
                            <th class="px-5 py-3.5">Channel</th>
                            <th class="px-5 py-3.5 text-right">Expected Fee</th>
                            <th class="px-5 py-3.5 text-right">Actual Fee</th>
                            <th class="px-5 py-3.5 text-right">Valid Concessions</th>
                            <th class="px-5 py-3.5 text-right">Unauthorized Leakage</th>
                            <th class="px-5 py-3.5 text-right">Capture %</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            <tr data-inspect-type="revenue_period"
                                data-inspect-id="{{ $row['period_month'] ?? '' }}"
                                data-inspect-context="{{ json_encode(['period_month' => $row['period_month'] ?? '', 'country' => $row['country'] ?? '', 'channel' => $row['channel'] ?? '']) }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B]">{{ $row['period_month'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $row['country'] ?? '' }}</td>
                                <td class="px-5 py-3 font-medium text-[#B92622]">{{ $row['channel'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right text-slate-600 mp-tabular">{{ $currency->format((float) ($row['expected_revenue_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format((float) ($row['actual_revenue_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right text-amber-700 mp-tabular">{{ $currency->format((float) ($row['concession_waived_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-semibold {{ ((float) ($row['unauthorized_leakage_usd'] ?? 0)) > 0 ? 'text-rose-700' : 'text-slate-500' }} mp-tabular">
                                    {{ $currency->format((float) ($row['unauthorized_leakage_usd'] ?? 0)) }}
                                </td>
                                <td class="px-5 py-3 text-right font-semibold mp-tabular {{ ((float) ($row['capture_rate_pct'] ?? 100)) < 95 ? 'text-rose-700' : 'text-emerald-700' }}">
                                    {{ number_format((float) ($row['capture_rate_pct'] ?? 100), 2) }}%
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No actual revenue records match the selected filters.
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
            const rate = {{ (float) $currencyMeta['rate'] }};
            const symbol = @json($currencyMeta['symbol']);

            const ctx1 = document.getElementById('actualVsExpectedChart');
            if (ctx1 && charts.monthly.labels.length > 0) {
                new window.Chart(ctx1, {
                    type: 'bar',
                    data: {
                        labels: charts.monthly.labels,
                        datasets: [
                            {
                                label: 'Actual Collected',
                                data: charts.monthly.actual_usd.map(v => Number((v * rate).toFixed(2))),
                                backgroundColor: '#B92622',
                                borderRadius: 4,
                            },
                            {
                                label: 'Approved Concessions',
                                data: charts.monthly.concessions_usd.map(v => Number((v * rate).toFixed(2))),
                                backgroundColor: '#D97706',
                                borderRadius: 4,
                            },
                            {
                                label: 'Unauthorized Leakage',
                                data: charts.monthly.leakage_usd.map(v => Number((v * rate).toFixed(2))),
                                backgroundColor: '#E11D48',
                                borderRadius: 4,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                        scales: {
                            x: { stacked: true, grid: { display: false }, ticks: { font: { size: 10 } } },
                            y: {
                                stacked: true,
                                grid: { color: '#F1F5F9' },
                                ticks: { callback: (v) => `${symbol}${Number(v).toLocaleString()}`, font: { size: 10 } },
                            },
                        },
                    },
                });
            }

            const ctx2 = document.getElementById('actualCaptureChannelChart');
            if (ctx2 && charts.by_channel.labels.length > 0) {
                new window.Chart(ctx2, {
                    type: 'bar',
                    data: {
                        labels: charts.by_channel.labels,
                        datasets: [{
                            label: 'Capture Rate %',
                            data: charts.by_channel.capture_pct,
                            backgroundColor: '#B92622',
                            borderRadius: 6,
                            maxBarThickness: 34,
                        }],
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: {
                                min: 80,
                                max: 100,
                                grid: { color: '#F1F5F9' },
                                ticks: { callback: (v) => `${v}%`, font: { size: 10 } },
                            },
                            y: { grid: { display: false }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
