@extends('layouts.app')

@section('title', 'Revenue Recovery')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
        $currencyMeta = $auditContext['currency'];
        $canEdit = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#0B1F3A]">
                    Recovery
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('revenue.expected') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#0B1F3A]">Expected</a>
                    <a href="{{ route('revenue.actual') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#0B1F3A]">Actual</a>
                    <a href="{{ route('revenue.fee-leakage') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#0B1F3A]">Undercharging</a>
                    <a href="{{ route('revenue.overcharging') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#0B1F3A]">Overcharging</a>
                    <a href="{{ route('revenue.recovery') }}" class="px-3 py-1.5 rounded-lg bg-[#0047AB] text-white">Recovery</a>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('revenue.recovery.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Summarize revenue leakage recovery performance by owner and highlight the largest disputed or unrecovered shortfalls in revenue_recoveries.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#0047AB] hover:bg-[#0052FF] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#0B2545] text-white p-5 shadow-sm border border-[#143763]">
                <div class="text-xs font-semibold uppercase tracking-wider text-sky-200">Total Recovered</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_recovered_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">
                    {{ number_format($kpis['recovery_rate_pct'], 1) }}% of {{ $currency->format($kpis['total_shortfall_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Outstanding Balance</div>
                <div class="mt-3 text-3xl font-bold text-[#0B1F3A] mp-tabular">
                    {{ $currency->format($kpis['outstanding_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">{{ number_format($kpis['total_cases']) }} tracked cases</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Disputed Shortfalls</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">{{ number_format($kpis['disputed_count']) }} cases</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">
                    {{ $currency->format($kpis['disputed_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Escalated for billing resolution</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Recovery Rate</div>
                <div class="mt-3 text-3xl font-bold text-emerald-700 mp-tabular">
                    {{ number_format($kpis['recovery_rate_pct'], 1) }}%
                </div>
                <div class="mt-2 w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full rounded-full bg-[#0052FF]" style="width: {{ min(100, max(2, $kpis['recovery_rate_pct'])) }}%"></div>
                </div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-6 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#0B1F3A]">Recovery Pipeline by Stage ({{ $currencyMeta['code'] }})</h2>
                    <span class="text-xs text-slate-400">Fee Recovery Tracker</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="recoveryStageChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-6 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#0B1F3A]">Identified vs. Recovered by Owner</h2>
                    <span class="text-xs text-slate-500">{{ $currencyMeta['code'] }}</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="recoveryOwnerChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter Bar & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('revenue.recovery') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search ID, txn, owner..."
                       class="rounded-xl border border-slate-200 bg-[#F4F7FA] px-3.5 py-2 text-xs text-slate-800 focus:border-[#0052FF] focus:bg-white focus:outline-none">

                <select name="recovery_status" class="rounded-xl border border-slate-200 bg-[#F4F7FA] px-3 py-2 text-xs text-slate-700 focus:border-[#0052FF] focus:bg-white focus:outline-none">
                    <option value="all">All Stages</option>
                    @foreach ($options['statuses'] as $st)
                        <option value="{{ $st }}" @selected($filters['recovery_status'] === $st)>{{ $st }}</option>
                    @endforeach
                </select>

                <select name="country" class="rounded-xl border border-slate-200 bg-[#F4F7FA] px-3 py-2 text-xs text-slate-700 focus:border-[#0052FF] focus:bg-white focus:outline-none">
                    <option value="all">All Countries</option>
                    @foreach ($options['countries'] as $c)
                        <option value="{{ $c }}" @selected($filters['country'] === $c)>{{ $c }}</option>
                    @endforeach
                </select>

                <select name="owner" class="rounded-xl border border-slate-200 bg-[#F4F7FA] px-3 py-2 text-xs text-slate-700 focus:border-[#0052FF] focus:bg-white focus:outline-none">
                    <option value="all">All Owners</option>
                    @foreach ($options['owners'] as $own)
                        <option value="{{ $own }}" @selected($filters['owner'] === $own)>{{ $own }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#0047AB] hover:bg-[#0052FF] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                        Apply
                    </button>
                    <a href="{{ route('revenue.recovery') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F4F7FA] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Recovery ID</th>
                            <th class="px-5 py-3.5">Customer</th>
                            <th class="px-5 py-3.5">Country / Channel</th>
                            <th class="px-5 py-3.5 text-right">Shortfall</th>
                            <th class="px-5 py-3.5 text-right">Recovered</th>
                            <th class="px-5 py-3.5">Owner</th>
                            <th class="px-5 py-3.5">Target Date</th>
                            <th class="px-5 py-3.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $status = (string) ($row['recovery_status'] ?? 'Identified');
                                $badgeClass = match ($status) {
                                    'Recovered' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Partially Recovered' => 'bg-sky-50 text-sky-700 border-sky-200',
                                    'Invoiced' => 'bg-blue-50 text-blue-700 border-blue-200',
                                    'Disputed' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default => 'bg-slate-100 text-slate-700 border-slate-200',
                                };
                            @endphp
                            <tr data-inspect-type="recovery"
                                data-inspect-id="{{ $row['recovery_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-blue-50/45 transition-colors">
                                <td class="px-5 py-3.5 font-mono font-semibold text-[#0B1F3A] whitespace-nowrap">{{ $row['recovery_id'] ?? '' }}</td>
                                <td class="px-5 py-3.5 font-mono text-slate-700 whitespace-nowrap">{{ $pii->maskIdentifier((string) ($row['customer_id'] ?? '')) }}</td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="font-medium text-slate-800">{{ $row['country'] ?? '' }}</span>
                                    <span class="text-slate-400"> / </span>
                                    <span class="text-[#0047AB]">{{ $row['channel'] ?? '' }}</span>
                                </td>
                                <td class="px-5 py-3.5 text-right font-semibold text-[#0B1F3A] mp-tabular">{{ $currency->format((float) ($row['shortfall_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3.5 text-right font-semibold text-emerald-700 mp-tabular">{{ $currency->format((float) ($row['recovered_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3.5 text-slate-700 whitespace-nowrap">{{ $row['owner'] ?? '' }}</td>
                                <td class="px-5 py-3.5 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['target_date'] ?? '' }}</td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    @if ($canEdit && ! empty($row['recovery_id']))
                                        <form method="POST" action="{{ route('revenue.recovery.status', $row['recovery_id']) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="shortfall_usd" value="{{ (float) ($row['shortfall_usd'] ?? 0) }}">
                                            <select name="recovery_status"
                                                    onchange="this.form.submit()"
                                                    class="rounded-lg border px-2 py-1 text-[11px] font-semibold focus:outline-none cursor-pointer {{ $badgeClass }}">
                                                @foreach ($options['statuses'] as $st)
                                                    <option value="{{ $st }}" @selected($status === $st)>{{ $st }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $badgeClass }}">
                                            {{ $status }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No recovery cases match the selected filters.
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

            const sCtx = document.getElementById('recoveryStageChart');
            if (sCtx && charts.by_status.labels.length > 0) {
                new window.Chart(sCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.by_status.labels,
                        datasets: [{
                            label: 'Shortfall Value',
                            data: charts.by_status.amounts_usd.map(v => Number((v * rate).toFixed(2))),
                            backgroundColor: ['#64748B', '#0052FF', '#E11D48', '#0EA5E9', '#10B981'],
                            borderRadius: 6,
                            maxBarThickness: 42,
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

            const oCtx = document.getElementById('recoveryOwnerChart');
            if (oCtx && charts.by_owner.labels.length > 0) {
                new window.Chart(oCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.by_owner.labels,
                        datasets: [
                            {
                                label: 'Identified',
                                data: charts.by_owner.shortfall_usd.map(v => Number((v * rate).toFixed(2))),
                                backgroundColor: '#CBD5E1',
                                borderRadius: 4,
                            },
                            {
                                label: 'Recovered',
                                data: charts.by_owner.recovered_usd.map(v => Number((v * rate).toFixed(2))),
                                backgroundColor: '#0047AB',
                                borderRadius: 4,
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
                                ticks: { callback: (v) => `${symbol}${Number(v).toLocaleString()}`, font: { size: 10 } },
                            },
                            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
