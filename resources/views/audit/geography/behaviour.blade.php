@extends('layouts.app')

@section('title', 'Customer Behaviour')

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
                    Customer Behaviour
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('geography.map') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Geo Map</a>
                    <a href="{{ route('geography.behaviour') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Behaviour</a>
                    <a href="{{ route('geography.concentration') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Concentration</a>
                    <a href="{{ route('geography.currency-mix') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Currency Mix</a>
                    <a href="{{ route('geography.cx') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Customer CX</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Profiles active customers by segment, average ticket size, preferred payment channel, failure experience, and fraud flags, with click-to-inspect account histories.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('geography.behaviour.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Profile customer segments, average transaction values, and high-failure customers across our active customer base.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Active Customers</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">{{ number_format($kpis['active_customers']) }}</div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['total_txns']) }} transactions | {{ number_format($kpis['avg_txns_per_customer'], 1) }} avg per customer</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Average Transaction Value</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ $currency->format($kpis['avg_ticket_usd']) }}</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">Volume: {{ $currency->format($kpis['total_volume_usd'], null, true) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">High-Failure Customers</div>
                <div class="mt-3 text-3xl font-bold text-amber-700 mp-tabular">{{ number_format($kpis['high_friction_customers']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Failure rate 15% or higher</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Fraud-Flagged Accounts</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ number_format($kpis['fraud_flagged_customers']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Accounts with 1 or more fraud flags</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Payment Volume by Customer Segment ({{ $currencyMeta['code'] }})</h2>
                    <span class="text-xs text-slate-400">Customer Activity Ledger</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="behaviourSegmentChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Primary Channel Preference</h2>
                    <span class="text-xs text-slate-500">By customer count</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="behaviourChannelChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('geography.behaviour') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search customer, state, product..."
                       class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

                <select name="country" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Countries</option>
                    @foreach ($options['countries'] as $c)
                        <option value="{{ $c }}" @selected($filters['country'] === $c)>{{ $c }}</option>
                    @endforeach
                </select>

                <select name="customer_segment" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Segments</option>
                    @foreach ($options['segments'] as $seg)
                        <option value="{{ $seg }}" @selected($filters['customer_segment'] === $seg)>{{ $seg }}</option>
                    @endforeach
                </select>

                <select name="primary_channel" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Channels</option>
                    @foreach ($options['channels'] as $ch)
                        <option value="{{ $ch }}" @selected($filters['primary_channel'] === $ch)>{{ $ch }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                        Apply
                    </button>
                    <a href="{{ route('geography.behaviour') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Customer</th>
                            <th class="px-5 py-3.5">Segment</th>
                            <th class="px-5 py-3.5">Country / State</th>
                            <th class="px-5 py-3.5">Primary Channel &amp; Product</th>
                            <th class="px-5 py-3.5 text-right">Transactions</th>
                            <th class="px-5 py-3.5 text-right">Volume</th>
                            <th class="px-5 py-3.5 text-right">Average Value</th>
                            <th class="px-5 py-3.5 text-right">Failure %</th>
                            <th class="px-5 py-3.5 text-right">Fraud Flags</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $failPct = (float) ($row['failure_rate_pct'] ?? 0);
                                $fraudFlags = (int) ($row['fraud_flags'] ?? 0);
                            @endphp
                            <tr data-inspect-type="customer"
                                data-inspect-id="{{ $row['customer_id'] ?? '' }}"
                                title="Click to inspect full customer profile and transactions"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $pii->maskIdentifier((string) ($row['customer_id'] ?? '')) }}</td>
                                <td class="px-5 py-3 font-medium text-[#B92622] whitespace-nowrap">{{ $row['customer_segment'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap">{{ $row['country'] ?? '' }} / {{ $row['state'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-600 whitespace-nowrap">{{ $row['primary_channel'] ?? '' }} / {{ $row['primary_product'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right text-slate-700 mp-tabular">{{ number_format((int) ($row['txn_count'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format((float) ($row['total_volume_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right text-slate-600 mp-tabular">{{ $currency->format((float) ($row['avg_ticket_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-semibold mp-tabular {{ $failPct >= 15 ? 'text-rose-700' : 'text-slate-700' }}">{{ number_format($failPct, 1) }}%</td>
                                <td class="px-5 py-3 text-right font-bold mp-tabular {{ $fraudFlags > 0 ? 'text-rose-700' : 'text-slate-400' }}">{{ $fraudFlags }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No customer behaviour profiles match the selected filters.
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

            const sCtx = document.getElementById('behaviourSegmentChart');
            if (sCtx && charts.segment_labels.length > 0) {
                new window.Chart(sCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.segment_labels,
                        datasets: [{
                            label: 'Payment Volume',
                            data: charts.segment_volume_usd.map(v => Number((v * rate).toFixed(2))),
                            backgroundColor: ['#2B1919', '#B92622', '#B92622', '#E58A84'],
                            borderRadius: 6,
                            maxBarThickness: 48,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: {
                                grid: { color: '#F1F5F9' },
                                ticks: { callback: (v) => `${symbol}${Number(v).toLocaleString()}`, font: { size: 10 } },
                            },
                            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }

            const cCtx = document.getElementById('behaviourChannelChart');
            if (cCtx && charts.channel_labels.length > 0) {
                new window.Chart(cCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.channel_labels,
                        datasets: [{
                            data: charts.channel_customers,
                            backgroundColor: ['#2B1919', '#B92622', '#B92622', '#D97757', '#E58A84', '#94A3B8'],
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
