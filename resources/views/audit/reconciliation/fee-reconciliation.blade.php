@extends('layouts.app')

@section('title', 'Fee Reconciliation')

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
                    Fee Reconciliation
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('reconciliation.aging') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Aging</a>
                    <a href="{{ route('reconciliation.breaks') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Unmatched</a>
                    <a href="{{ route('reconciliation.differences') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Differences</a>
                    <a href="{{ route('reconciliation.fee-recon') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Fee Recon</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Reconciles expected fee schedules against actual fees collected across settlement partners and channels to isolate systematic pricing or posting discrepancies.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('reconciliation.fee-recon.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Identify settlement partners and channels with the largest unapproved fee variances in fee_reconciliation_summary.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Net Fee Variance</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['net_variance_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">
                    Expected {{ $currency->format($kpis['total_expected_usd'], null, true) }} vs. Actual {{ $currency->format($kpis['total_actual_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Fee Match Rate</div>
                <div class="mt-3 text-3xl font-bold text-emerald-700 mp-tabular">
                    {{ number_format($kpis['match_rate_pct'], 2) }}%
                </div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">{{ number_format($kpis['total_txns']) }} reconciled transactions</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Unapproved Variances</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">
                    {{ number_format($kpis['unapproved_variance_count']) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Missing tariff approval</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Approved Concessions</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['total_concessions']) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Verified merchant waivers</div>
            </div>
        </section>

        {{-- Filters --}}
        <form method="GET" action="{{ route('reconciliation.fee-recon') }}" class="rounded-2xl bg-white p-4 shadow-sm border border-slate-100 grid grid-cols-1 sm:grid-cols-4 gap-3">
            <select name="partner" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <option value="all">All Partners</option>
                @foreach ($options['partners'] as $p)
                    <option value="{{ $p }}" @selected($filters['partner'] === $p)>{{ $p }}</option>
                @endforeach
            </select>

            <select name="channel" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <option value="all">All Channels</option>
                @foreach ($options['channels'] as $ch)
                    <option value="{{ $ch }}" @selected($filters['channel'] === $ch)>{{ $ch }}</option>
                @endforeach
            </select>

            <select name="country" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <option value="all">All Countries</option>
                @foreach ($options['countries'] as $c)
                    <option value="{{ $c }}" @selected($filters['country'] === $c)>{{ $c }}</option>
                @endforeach
            </select>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                    Apply
                </button>
                <a href="{{ route('reconciliation.fee-recon') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                    Reset
                </a>
            </div>
        </form>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Expected vs. Actual Fees by Partner ({{ $currencyMeta['code'] }})</h2>
                    <span class="text-xs text-slate-400">Fee Schedule Reconciliation</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="feeReconPartnerChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Fee Variance Magnitude by Channel</h2>
                    <span class="text-xs text-slate-500">{{ $currencyMeta['code'] }}</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="feeReconChannelChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-[#221D1B]">Partner &amp; Channel Fee Reconciliation Matrix</h2>
                <span class="text-xs text-slate-500 mp-tabular">{{ count($rows) }} corridors</span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Settlement Partner</th>
                            <th class="px-5 py-3.5">Channel</th>
                            <th class="px-5 py-3.5">Country</th>
                            <th class="px-5 py-3.5 text-right">Transactions</th>
                            <th class="px-5 py-3.5 text-right">Expected Fee</th>
                            <th class="px-5 py-3.5 text-right">Actual Fee</th>
                            <th class="px-5 py-3.5 text-right">Variance</th>
                            <th class="px-5 py-3.5 text-right">Concessions</th>
                            <th class="px-5 py-3.5 text-right">Unapproved</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $var = (float) ($row['variance_usd'] ?? 0);
                                $unapp = (int) ($row['unapproved_variance_count'] ?? 0);
                            @endphp
                            <tr data-inspect-type="fee_recon_corridor"
                                data-inspect-id="{{ ($row['settlement_partner'] ?? '').'-'.($row['channel'] ?? '') }}"
                                data-inspect-context="{{ json_encode(['settlement_partner' => $row['settlement_partner'] ?? '', 'channel' => $row['channel'] ?? '', 'country' => $row['country'] ?? '']) }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-semibold text-[#221D1B]">{{ $row['settlement_partner'] ?? '' }}</td>
                                <td class="px-5 py-3 font-medium text-[#B92622]">{{ $row['channel'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-700">{{ $row['country'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right text-slate-700 mp-tabular">{{ number_format((int) ($row['txn_count'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right text-slate-600 mp-tabular">{{ $currency->format((float) ($row['expected_fee_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right text-slate-800 font-semibold mp-tabular">{{ $currency->format((float) ($row['actual_fee_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-bold mp-tabular {{ $var < -0.01 ? 'text-rose-700' : 'text-emerald-700' }}">
                                    {{ $currency->format($var) }}
                                </td>
                                <td class="px-5 py-3 text-right text-amber-700 mp-tabular">{{ number_format((int) ($row['concession_count'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-semibold mp-tabular {{ $unapp > 0 ? 'text-rose-700' : 'text-slate-500' }}">
                                    {{ number_format($unapp) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No fee reconciliation rows match the selected filters.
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

            const pCtx = document.getElementById('feeReconPartnerChart');
            if (pCtx && charts.by_partner.labels.length > 0) {
                new window.Chart(pCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.by_partner.labels,
                        datasets: [
                            {
                                label: 'Expected Fee',
                                data: charts.by_partner.expected_usd.map(v => Number((v * rate).toFixed(2))),
                                backgroundColor: '#2B1919',
                                borderRadius: 4,
                            },
                            {
                                label: 'Actual Fee',
                                data: charts.by_partner.actual_usd.map(v => Number((v * rate).toFixed(2))),
                                backgroundColor: '#B92622',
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
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } },
                        },
                    },
                });
            }

            const cCtx = document.getElementById('feeReconChannelChart');
            if (cCtx && charts.by_channel.labels.length > 0) {
                new window.Chart(cCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.by_channel.labels,
                        datasets: [{
                            label: 'Absolute Variance',
                            data: charts.by_channel.variance_abs_usd.map(v => Number((v * rate).toFixed(2))),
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
        });
    </script>
@endpush
