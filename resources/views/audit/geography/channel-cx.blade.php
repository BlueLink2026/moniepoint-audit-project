@extends('layouts.app')

@section('title', 'Multi-Currency & Channel CX')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
        $fxRate = (float) $currencyMeta['rate'];
        $symbol = $currencyMeta['symbol'];
    @endphp

    <div class="space-y-6">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#0B1F3A]">
                    Multi-Currency &amp; Channel CX Analytics
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('geography.map') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#0B1F3A]">Geo Map</a>
                    <a href="{{ route('geography.behaviour') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#0B1F3A]">Behaviour</a>
                    <a href="{{ route('geography.concentration') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#0B1F3A]">Concentration</a>
                    <a href="{{ route('geography.currency-mix') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#0B1F3A]">Currency Mix</a>
                    <a href="{{ route('geography.cx') }}" class="px-3 py-1.5 rounded-lg bg-[#0047AB] text-white">Customer CX</a>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('geography.map') }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    &larr; Geo Map
                </a>
                <a href="{{ route('geography.export') }}" class="px-4 py-2 rounded-xl bg-[#0047AB] hover:bg-[#0052FF] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#0B2545] text-white p-5 shadow-sm border border-[#143763]">
                <div class="text-xs font-semibold uppercase tracking-wider text-sky-200">Global Volume</div>
                <div class="mt-3 text-3xl font-bold mp-tabular">{{ $currency->format($kpis['total_volume_usd'], null, true) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Failure Rate</div>
                <div class="mt-3 text-3xl font-bold text-[#0B1F3A] mp-tabular">{{ number_format($kpis['global_failure_rate_pct'], 2) }}%</div>
            </div>

            <div class="rounded-2xl bg-rose-50/70 p-5 shadow-sm border border-rose-200">
                <div class="text-xs font-semibold uppercase tracking-wider text-rose-700">Highest Friction Rail</div>
                <div class="mt-3 text-2xl font-bold text-rose-900">{{ $kpis['highest_failure_channel'] }}</div>
                <div class="mt-1 text-xs font-semibold text-rose-800 mp-tabular">{{ number_format($kpis['highest_failure_rate_pct'], 2) }}%</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Active Currencies</div>
                <div class="mt-3 text-3xl font-bold text-[#0B1F3A] mp-tabular">{{ $kpis['active_currencies'] }}</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#0B1F3A] mb-3">Volume Share by Currency ({{ $currencyMeta['code'] }})</h2>
                <div class="relative h-64">
                    <canvas id="chart-cx-currency"></canvas>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#0B1F3A] mb-3">Channel Failure Rate (%) by Payment Rail</h2>
                <div class="relative h-64">
                    <canvas id="chart-cx-failure"></canvas>
                </div>
            </div>
        </section>

        {{-- Currency Rail Matrix Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-5 border-b border-slate-100">
                <h2 class="text-base font-bold text-[#0B1F3A]">Currency Performance Scorecard</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Currency</th>
                            <th class="px-5 py-3.5 text-right">Transactions</th>
                            <th class="px-5 py-3.5 text-right">Volume ({{ $currencyMeta['code'] }})</th>
                            <th class="px-5 py-3.5 text-right">Global Share</th>
                            <th class="px-5 py-3.5 text-right">Failure Rate %</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach ($data['currencies'] as $cur)
                            <tr data-inspect-type="currency_corridor"
                                data-inspect-id="{{ $cur['currency'] }}"
                                data-inspect-context="{{ json_encode(['country' => $data['countries'][0]['country'] ?? 'United States', 'state_region' => '', 'channel' => $data['channels'][0]['channel'] ?? 'Card/POS', 'currency' => $cur['currency']]) }}"
                                class="cursor-pointer hover:bg-blue-50/45 transition-colors">
                                <td class="px-5 py-3.5 font-mono font-bold text-[#0B1F3A]">{{ $cur['currency'] }}</td>
                                <td class="px-5 py-3.5 text-right text-slate-700">{{ number_format($cur['txn_count']) }}</td>
                                <td class="px-5 py-3.5 text-right font-bold text-[#0047AB]">{{ $currency->format($cur['volume_usd'], null, true) }}</td>
                                <td class="px-5 py-3.5 text-right text-slate-600">{{ number_format($cur['share_pct'], 1) }}%</td>
                                <td class="px-5 py-3.5 text-right font-semibold {{ $cur['failure_rate_pct'] > 1.8 ? 'text-rose-700' : 'text-emerald-700' }}">{{ number_format($cur['failure_rate_pct'], 2) }}%</td>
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
            const currencies = @json($data['currencies']);
            const channels = @json($data['channels']);

            const curCtx = document.getElementById('chart-cx-currency');
            if (curCtx) {
                new window.Chart(curCtx, {
                    type: 'doughnut',
                    data: {
                        labels: currencies.map((c) => c.currency),
                        datasets: [{
                            data: currencies.map((c) => Number((c.volume_usd * fxRate).toFixed(2))),
                            backgroundColor: ['#0B2545', '#0047AB', '#0052FF', '#2563EB', '#3B82F6', '#60A5FA', '#94A3B8'],
                            borderWidth: 2,
                            borderColor: '#FFFFFF',
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '58%',
                        plugins: { legend: { position: 'right', labels: { font: { size: 11, weight: '600' } } } },
                    },
                });
            }

            const failCtx = document.getElementById('chart-cx-failure');
            if (failCtx) {
                new window.Chart(failCtx, {
                    type: 'bar',
                    data: {
                        labels: channels.map((c) => c.channel),
                        datasets: [{
                            label: 'Failure Rate (%)',
                            data: channels.map((c) => c.failure_rate_pct),
                            backgroundColor: channels.map((c) => (c.failure_rate_pct > 1.8 ? '#DC2626' : '#0047AB')),
                            borderRadius: 6,
                        }],
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { color: '#F1F5F9' }, ticks: { callback: (v) => `${v}%` } },
                            y: { grid: { display: false }, ticks: { font: { size: 11, weight: '600' } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
