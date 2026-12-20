@extends('layouts.app')

@section('title', 'Overcharging Exceptions')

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
                    Overcharging
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('revenue.expected') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Expected</a>
                    <a href="{{ route('revenue.actual') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Actual</a>
                    <a href="{{ route('revenue.fee-leakage') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Undercharging</a>
                    <a href="{{ route('revenue.overcharging') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Overcharging</a>
                    <a href="{{ route('revenue.recovery') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Recovery</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Detects customer transactions billed above approved tariff schedules, displaying overcharge exposure, affected segments, and customer refund statuses.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('revenue.overcharging.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Identify top root causes of customer fee overcharging in fee_overcharge_exceptions and summarize pending refund liability.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Total Overcharged</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_overcharge_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['total_cases']) }} exception cases</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pending Refunds</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">{{ number_format($kpis['pending_refund_count']) }} open</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">
                    {{ $currency->format($kpis['pending_refund_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Customer remediation liability</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Refunded</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">{{ number_format($kpis['refunded_count']) }} closed</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ $currency->format($kpis['refunded_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Returned to customers</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Primary Root Cause</div>
                <div class="mt-3 text-lg font-bold text-[#221D1B] leading-snug">
                    {{ $kpis['top_root_cause'] }}
                </div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">Avg overcharge: {{ $currency->format($kpis['avg_overcharge_usd']) }}</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Overcharge Liability by Root Cause ({{ $currencyMeta['code'] }})</h2>
                    <span class="text-xs text-slate-400">Billing Overcharge Register</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="overchargeCauseChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Refund Status Distribution</h2>
                    <span class="text-xs text-slate-500 mp-tabular">{{ number_format($kpis['total_cases']) }} cases</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="overchargeStatusChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('revenue.overcharging') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search ID, txn, cause..."
                       class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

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

                <select name="refund_status" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Refund Statuses</option>
                    @foreach ($options['statuses'] as $st)
                        <option value="{{ $st }}" @selected($filters['refund_status'] === $st)>{{ $st }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                        Apply
                    </button>
                    <a href="{{ route('revenue.overcharging') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Overcharge ID</th>
                            <th class="px-5 py-3.5">Date</th>
                            <th class="px-5 py-3.5">Customer</th>
                            <th class="px-5 py-3.5">Country / Channel</th>
                            <th class="px-5 py-3.5 text-right">Expected Fee</th>
                            <th class="px-5 py-3.5 text-right">Actual Fee</th>
                            <th class="px-5 py-3.5 text-right">Overcharge</th>
                            <th class="px-5 py-3.5">Root Cause</th>
                            <th class="px-5 py-3.5">Refund Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $status = (string) ($row['refund_status'] ?? 'Pending Refund');
                                $badgeClass = match ($status) {
                                    'Refunded' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Refund Approved' => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                    'Under Investigation' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-rose-50 text-rose-700 border-rose-200',
                                };
                            @endphp
                            <tr data-inspect-type="overcharge"
                                data-inspect-id="{{ $row['overcharge_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['overcharge_id'] ?? '' }}</td>
                                <td class="px-5 py-3.5 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['transaction_date'] ?? '' }}</td>
                                <td class="px-5 py-3.5 font-mono text-slate-700 whitespace-nowrap">{{ $pii->maskIdentifier((string) ($row['customer_id'] ?? '')) }}</td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="font-medium text-slate-800">{{ $row['country'] ?? '' }}</span>
                                    <span class="text-slate-400"> / </span>
                                    <span class="text-[#B92622]">{{ $row['channel'] ?? '' }}</span>
                                </td>
                                <td class="px-5 py-3.5 text-right text-slate-600 mp-tabular">{{ $currency->format((float) ($row['expected_fee_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3.5 text-right text-slate-700 mp-tabular">{{ $currency->format((float) ($row['actual_fee_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3.5 text-right font-bold text-rose-700 mp-tabular">{{ $currency->format((float) ($row['overcharge_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3.5 text-slate-700">{{ $row['root_cause'] ?? '' }}</td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $badgeClass }}">
                                        {{ $status }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No overcharging exceptions match the selected filters.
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

            const cCtx = document.getElementById('overchargeCauseChart');
            if (cCtx && charts.by_cause.labels.length > 0) {
                new window.Chart(cCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.by_cause.labels,
                        datasets: [{
                            label: 'Overcharge',
                            data: charts.by_cause.values_usd.map(v => Number((v * rate).toFixed(2))),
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
                            x: {
                                grid: { color: '#F1F5F9' },
                                ticks: { callback: (v) => `${symbol}${Number(v).toLocaleString()}`, font: { size: 10 } },
                            },
                            y: { grid: { display: false }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }

            const sCtx = document.getElementById('overchargeStatusChart');
            if (sCtx && charts.by_status.labels.length > 0) {
                new window.Chart(sCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.by_status.labels,
                        datasets: [{
                            data: charts.by_status.counts,
                            backgroundColor: ['#E11D48', '#B92622', '#10B981', '#D97706'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '66%',
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 10, padding: 14, font: { size: 11 } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
