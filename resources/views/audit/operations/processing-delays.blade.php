@extends('layouts.app')

@section('title', 'Processing Delays')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Processing Delays
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('operations.uptime') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Uptime</a>
                    <a href="{{ route('operations.failure-rates') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Failure Rates</a>
                    <a href="{{ route('operations.processing-delays') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Delays</a>
                    <a href="{{ route('operations.cost-to-serve') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Cost to Serve</a>
                    <a href="{{ route('operations.ratios') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Ratios</a>
                    {{-- Hidden for demo: <a href="{{ route('operations.data-freshness') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Data Freshness</a> --}}
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Monitors end-to-end payment latency against SLA targets across clearing rails, highlighting delayed batches, affected volumes, and root operational causes.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('operations.processing-delays.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Identify payment channels and clearing partners with the highest P95 latency SLA breaches in channel_processing_delays.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Peak Response Time (95th Pct)</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ number_format($kpis['p95_latency_ms'] / 1000, 2) }} <span class="text-base font-medium text-[#F4DFD9]">sec</span>
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">Average: {{ number_format($kpis['avg_latency_ms'] / 1000, 2) }} sec ({{ number_format($kpis['p95_latency_ms']) }} ms peak)</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Service Target Breaches</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ number_format($kpis['sla_breaches']) }}</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">Out of {{ number_format($kpis['total_events']) }} monitored windows</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Delayed Transactions</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['delayed_txns']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Exceeded clearing SLA</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Primary Bottleneck</div>
                <div class="mt-3 text-lg font-bold text-[#221D1B] leading-snug">{{ $kpis['top_reason'] }}</div>
                <div class="mt-2 text-xs text-slate-500">Most frequent root cause</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Average vs. Peak Processing Time Against Target (ms)</h2>
                    <span class="text-xs text-slate-400">Processing Performance Log</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="delayChannelChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Delay Root Cause Mix</h2>
                    <span class="text-xs text-slate-500 mp-tabular">{{ number_format($kpis['total_events']) }} events</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="delayReasonChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('operations.processing-delays') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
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

                <select name="partner" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Partners</option>
                    @foreach ($options['partners'] as $p)
                        <option value="{{ $p }}" @selected($filters['partner'] === $p)>{{ $p }}</option>
                    @endforeach
                </select>

                <select name="status" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Statuses</option>
                    @foreach ($options['statuses'] as $st)
                        <option value="{{ $st }}" @selected($filters['status'] === $st)>{{ $st }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                        Apply
                    </button>
                    <a href="{{ route('operations.processing-delays') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Delay ID</th>
                            <th class="px-5 py-3.5">Date</th>
                            <th class="px-5 py-3.5">Country / Channel</th>
                            <th class="px-5 py-3.5">Partner</th>
                            <th class="px-5 py-3.5 text-right">Delayed Transactions</th>
                            <th class="px-5 py-3.5 text-right">Average (ms)</th>
                            <th class="px-5 py-3.5 text-right">Peak 95th (ms)</th>
                            <th class="px-5 py-3.5 text-right">Target (ms)</th>
                            <th class="px-5 py-3.5">Root Cause</th>
                            <th class="px-5 py-3.5">Target Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php $breached = filter_var($row['sla_breached'] ?? false, FILTER_VALIDATE_BOOL); @endphp
                            <tr data-inspect-type="delay"
                                data-inspect-id="{{ $row['delay_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors {{ $breached ? 'bg-rose-50/30' : '' }}">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['delay_id'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['event_date'] ?? '' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="font-medium text-slate-800">{{ $row['country'] ?? '' }}</span>
                                    <span class="text-slate-400"> / </span>
                                    <span class="text-[#B92622]">{{ $row['channel'] ?? '' }}</span>
                                </td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap">{{ $row['settlement_partner'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right text-slate-700 mp-tabular">{{ number_format((int) ($row['txn_count_delayed'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ number_format((int) ($row['avg_latency_ms'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-bold mp-tabular {{ $breached ? 'text-rose-700' : 'text-slate-700' }}">{{ number_format((int) ($row['p95_latency_ms'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right text-slate-500 mp-tabular">{{ number_format((int) ($row['sla_threshold_ms'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $row['delay_reason'] ?? '' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $breached ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200' }}">
                                        {{ $breached ? 'Breached' : 'Within SLA' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No processing delay events match the selected filters.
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

            const cCtx = document.getElementById('delayChannelChart');
            if (cCtx && charts.channel_labels.length > 0) {
                new window.Chart(cCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.channel_labels,
                        datasets: [
                            { label: 'Avg Latency (ms)', data: charts.channel_avg_ms, backgroundColor: '#B92622', borderRadius: 4 },
                            { label: 'P95 Latency (ms)', data: charts.channel_p95_ms, backgroundColor: '#2B1919', borderRadius: 4 },
                            { type: 'line', label: 'SLA Target (ms)', data: charts.channel_sla_ms, borderColor: '#E11D48', borderDash: [5, 4], borderWidth: 2, pointRadius: 3 },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                        scales: {
                            y: { grid: { color: '#F1F5F9' }, ticks: { font: { size: 10 } } },
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } },
                        },
                    },
                });
            }

            const rCtx = document.getElementById('delayReasonChart');
            if (rCtx && charts.reason_labels.length > 0) {
                new window.Chart(rCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.reason_labels,
                        datasets: [{
                            data: charts.reason_counts,
                            backgroundColor: ['#2B1919', '#B92622', '#B92622', '#D97706', '#E11D48'],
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
