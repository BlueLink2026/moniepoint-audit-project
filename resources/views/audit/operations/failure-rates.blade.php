@extends('layouts.app')

@section('title', 'Failure Rates')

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
                    Failure Rates
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('operations.uptime') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Uptime</a>
                    <a href="{{ route('operations.failure-rates') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Failure Rates</a>
                    <a href="{{ route('operations.processing-delays') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Delays</a>
                    <a href="{{ route('operations.cost-to-serve') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Cost to Serve</a>
                    <a href="{{ route('operations.ratios') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Ratios</a>
                    {{-- Hidden for demo: <a href="{{ route('operations.data-freshness') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Data Freshness</a> --}}
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Measures transaction failure rates across payment channels, markets, and products to pinpoint technical friction and reliability bottlenecks.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('operations.failure-rates.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Identify channels, countries, and products with the highest transaction failure rates and failed payment volume in channel_failure_rates.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Overall Failure Rate</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ number_format($kpis['failure_rate_pct'], 2) }}%
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['failed_count']) }} failed of {{ number_format($kpis['total_txns']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Failed Payment Volume</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">
                    {{ $currency->format($kpis['failed_volume_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Uncompleted transaction value</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pending Rate</div>
                <div class="mt-3 text-3xl font-bold text-amber-700 mp-tabular">{{ number_format($kpis['pending_rate_pct'], 2) }}%</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">{{ number_format($kpis['pending_count']) }} pending settlements</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Highest Failure Channel</div>
                <div class="mt-3 text-xl font-bold text-[#221D1B] truncate">{{ $kpis['worst_channel'] }}</div>
                <div class="mt-2 text-xs text-rose-700 font-semibold mp-tabular">{{ number_format($kpis['worst_channel_rate'], 2) }}% fail rate</div>
            </div>
        </section>

        {{-- Filters --}}
        <form method="GET" action="{{ route('operations.failure-rates') }}" class="rounded-2xl bg-white p-4 shadow-sm border border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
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

            <select name="customer_segment" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <option value="all">All Segments</option>
                @foreach ($options['segments'] as $seg)
                    <option value="{{ $seg }}" @selected($filters['customer_segment'] === $seg)>{{ $seg }}</option>
                @endforeach
            </select>

            <select name="product" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <option value="all">All Products</option>
                @foreach ($options['products'] as $prod)
                    <option value="{{ $prod }}" @selected($filters['product'] === $prod)>{{ $prod }}</option>
                @endforeach
            </select>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                    Apply
                </button>
                <a href="{{ route('operations.failure-rates') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                    Reset
                </a>
            </div>
        </form>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Monthly Failure &amp; Pending Rate Trend (%)</h2>
                    <span class="text-xs text-slate-400">Payment Reliability</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="failureMonthlyChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Failure Rate by Channel (%)</h2>
                    <span class="text-xs text-slate-500">Live Transaction Ledger</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="failureChannelChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-[#221D1B]">Highest Failure Segments</h2>
                <span class="text-xs text-slate-500 mp-tabular">Showing {{ count($rows) }} segments</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Period</th>
                            <th class="px-5 py-3.5">Country</th>
                            <th class="px-5 py-3.5">Channel</th>
                            <th class="px-5 py-3.5">Segment / Product</th>
                            <th class="px-5 py-3.5 text-right">Transactions</th>
                            <th class="px-5 py-3.5 text-right">Failed</th>
                            <th class="px-5 py-3.5 text-right">Pending</th>
                            <th class="px-5 py-3.5 text-right">Failure %</th>
                            <th class="px-5 py-3.5 text-right">Failed Volume</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php $ratePct = (float) ($row['failure_rate_pct'] ?? 0); @endphp
                            <tr data-inspect-type="failure_cohort"
                                data-inspect-id="{{ ($row['period_month'] ?? '').'-'.($row['channel'] ?? '') }}"
                                data-inspect-context="{{ json_encode(['period_month' => $row['period_month'] ?? '', 'country' => $row['country'] ?? '', 'channel' => $row['channel'] ?? '', 'product' => $row['product'] ?? '']) }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B]">{{ $row['period_month'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $row['country'] ?? '' }}</td>
                                <td class="px-5 py-3 font-medium text-[#B92622]">{{ $row['channel'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-600">{{ $row['customer_segment'] ?? '' }} / {{ $row['product'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right text-slate-700 mp-tabular">{{ number_format((int) ($row['total_txns'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-rose-700 mp-tabular">{{ number_format((int) ($row['failed_count'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right text-amber-700 mp-tabular">{{ number_format((int) ($row['pending_count'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-bold mp-tabular {{ $ratePct >= 10 ? 'text-rose-700' : 'text-[#221D1B]' }}">
                                    {{ number_format($ratePct, 2) }}%
                                </td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format((float) ($row['failed_volume_usd'] ?? 0)) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No failure rate cohorts match the selected filters.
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

            const mCtx = document.getElementById('failureMonthlyChart');
            if (mCtx && charts.monthly.labels.length > 0) {
                new window.Chart(mCtx, {
                    type: 'line',
                    data: {
                        labels: charts.monthly.labels,
                        datasets: [
                            {
                                label: 'Failure Rate %',
                                data: charts.monthly.failure_pct,
                                borderColor: '#E11D48',
                                backgroundColor: 'rgba(225, 29, 72, 0.1)',
                                borderWidth: 2,
                                fill: true,
                                tension: 0.25,
                            },
                            {
                                label: 'Pending Rate %',
                                data: charts.monthly.pending_pct,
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

            const cCtx = document.getElementById('failureChannelChart');
            if (cCtx && charts.by_channel.labels.length > 0) {
                new window.Chart(cCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.by_channel.labels,
                        datasets: [{
                            label: 'Failure Rate %',
                            data: charts.by_channel.failure_pct,
                            backgroundColor: '#E11D48',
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
                            x: { grid: { color: '#F1F5F9' }, ticks: { callback: (v) => `${v}%`, font: { size: 10 } } },
                            y: { grid: { display: false }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
