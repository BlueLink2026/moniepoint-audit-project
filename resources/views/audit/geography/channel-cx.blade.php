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
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Multi-Currency &amp; Channel CX Analytics
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('geography.map') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Geo Map</a>
                    <a href="{{ route('geography.behaviour') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Behaviour</a>
                    <a href="{{ route('geography.concentration') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Concentration</a>
                    <a href="{{ route('geography.currency-mix') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Currency Mix</a>
                    <a href="{{ route('geography.cx') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Customer CX</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Measures payment reliability from the customer perspective across channels and regions, highlighting failure rates and high-friction corridors impacting retention.</p>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('geography.map') }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    &larr; Geo Map
                </a>
                <a href="{{ route('geography.export') }}" class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Global Volume</div>
                <div class="mt-3 text-3xl font-bold mp-tabular">{{ $currency->format($kpis['total_volume_usd'], null, true) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Failure Rate</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['global_failure_rate_pct'], 2) }}%</div>
            </div>

            <div class="rounded-2xl bg-rose-50/70 p-5 shadow-sm border border-rose-200">
                <div class="text-xs font-semibold uppercase tracking-wider text-rose-700">Highest Friction Rail</div>
                <div class="mt-3 text-2xl font-bold text-rose-900">{{ $kpis['highest_failure_channel'] }}</div>
                <div class="mt-1 text-xs font-semibold text-rose-800 mp-tabular">{{ number_format($kpis['highest_failure_rate_pct'], 2) }}%</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Active Currencies</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ $kpis['active_currencies'] }}</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Volume Share by Currency ({{ $currencyMeta['code'] }})</h2>
                <div class="relative h-64">
                    <canvas id="chart-cx-currency"></canvas>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Channel Failure Rate (%) by Payment Rail</h2>
                <div class="relative h-64">
                    <canvas id="chart-cx-failure"></canvas>
                </div>
            </div>
        </section>

        {{-- Currency Rail Matrix Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-5 border-b border-slate-100">
                <h2 class="text-base font-bold text-[#221D1B]">Currency Performance Scorecard</h2>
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
                                data-inspect-context="{{ json_encode(['country' => $data['countries'][0]['country'] ?? 'United States', 'state_region' => '', 'channel' => $data['channels'][0]['channel'] ?? 'Online Card', 'currency' => $cur['currency']]) }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 font-mono font-bold text-[#221D1B]">{{ $cur['currency'] }}</td>
                                <td class="px-5 py-3.5 text-right text-slate-700">{{ number_format($cur['txn_count']) }}</td>
                                <td class="px-5 py-3.5 text-right font-bold text-[#B92622]">{{ $currency->format($cur['volume_usd'], null, true) }}</td>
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
                            backgroundColor: ['#2B1919', '#B92622', '#B92622', '#B92622', '#D44842', '#E58A84', '#94A3B8'],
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
                            backgroundColor: channels.map((c) => (c.failure_rate_pct > 1.8 ? '#DC2626' : '#B92622')),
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
