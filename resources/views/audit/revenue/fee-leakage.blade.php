@extends('layouts.app')

@section('title', 'Fee Leakage Exceptions')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
        $fxRate = (float) $currencyMeta['rate'];
        $symbol = $currencyMeta['symbol'];
    @endphp

    <div class="space-y-6" x-data="{ search: '', channel: 'all', sourceCurrency: 'all', status: 'all' }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Fee Leakage Exceptions
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('revenue.expected') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Expected</a>
                    <a href="{{ route('revenue.actual') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Actual</a>
                    <a href="{{ route('revenue.fee-leakage') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Undercharging</a>
                    <a href="{{ route('revenue.overcharging') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Overcharging</a>
                    <a href="{{ route('revenue.recovery') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Recovery</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Identifies transactions where actual fees charged fell below contracted fee schedules without a valid concession, quantifying recoverable revenue shortfalls by channel and currency.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('revenue.cost-to-serve') }}"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    Cost-to-Serve &rarr;
                </a>
                <a href="{{ route('revenue.fee-leakage.export') }}"
                   class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Hero KPI Row --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Total Shortfall</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white/10 text-[#F9E8E4] mp-tabular">
                        {{ number_format($kpis['total_exceptions']) }} cases
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_shortfall_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Fee Capture Rate</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['fee_capture_rate_pct'], 1) }}%
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Avg Shortfall</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ $currency->format($kpis['avg_shortfall_usd']) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Top Driver</div>
                <div class="mt-3 text-sm font-bold text-[#221D1B] truncate">
                    {{ $kpis['top_rule'] }}
                </div>
                <div class="mt-1 text-xs font-semibold text-[#B92622] mp-tabular">
                    {{ $currency->format($kpis['top_rule_usd'], null, true) }}
                </div>
            </div>
        </section>

        {{-- Charts Row --}}
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Leakage by Channel ({{ $currencyMeta['code'] }})</h2>
                <div class="relative h-64">
                    <canvas id="chart-leakage-channel"></canvas>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Leakage by Currency ({{ $currencyMeta['code'] }})</h2>
                <div class="relative h-64">
                    <canvas id="chart-leakage-currency"></canvas>
                </div>
            </div>
        </section>

        {{-- Evidence Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Exceptions Ledger</h2>

                <div class="flex flex-wrap items-center gap-2.5">
                    <input type="text"
                           x-model="search"
                           placeholder="Search ID, rule, country..."
                           class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-[#B92622] focus:outline-none">

                    <select x-model="channel" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Channels</option>
                        @foreach ($data['filters']['channels'] as $ch)
                            <option value="{{ $ch }}">{{ $ch }}</option>
                        @endforeach
                    </select>

                    <select x-model="sourceCurrency" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Currencies</option>
                        @foreach ($data['filters']['currencies'] as $cur)
                            <option value="{{ $cur }}">{{ $cur }}</option>
                        @endforeach
                    </select>

                    <select x-model="status" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Statuses</option>
                        @foreach ($data['filters']['statuses'] as $st)
                            <option value="{{ $st }}">{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Exception / Date</th>
                            <th class="px-5 py-3.5">Customer ID</th>
                            <th class="px-5 py-3.5">Country &amp; Rail</th>
                            <th class="px-5 py-3.5">Leakage Rule</th>
                            <th class="px-5 py-3.5 text-right">Expected Fee</th>
                            <th class="px-5 py-3.5 text-right">Charged Fee</th>
                            <th class="px-5 py-3.5 text-right">Shortfall ({{ $currencyMeta['code'] }})</th>
                            <th class="px-5 py-3.5 text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach (array_slice($data['rows'], 0, 100) as $row)
                            @php
                                $maskedCustomer = $pii->maskIdentifier((string) ($row['customer_id'] ?? ''));
                                $searchKey = strtolower(($row['exception_id'] ?? '').' '.($row['country'] ?? '').' '.($row['channel'] ?? '').' '.($row['leakage_rule'] ?? '').' '.$maskedCustomer);
                                $st = (string) ($row['status'] ?? 'Open');
                            @endphp
                            <tr x-show="(channel === 'all' || channel === @js($row['channel'] ?? '')) && (sourceCurrency === 'all' || sourceCurrency === @js($row['currency'] ?? '')) && (status === 'all' || status === @js($st)) && (@js($searchKey).includes(search.toLowerCase()))"
                                data-inspect-type="fee_leakage"
                                data-inspect-id="{{ $row['transaction_id'] ?? $row['exception_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-mono text-xs font-semibold text-[#221D1B]">{{ $row['exception_id'] ?? '' }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $row['exception_date'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap font-mono text-xs text-slate-700">
                                    {{ $maskedCustomer }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-semibold text-slate-800">{{ $row['country'] ?? '' }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $row['channel'] ?? '' }} ({{ $row['currency'] ?? '' }})</div>
                                </td>
                                <td class="px-5 py-3.5 text-xs font-medium text-slate-700">
                                    {{ $row['leakage_rule'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right text-slate-600">
                                    {{ $currency->format($row['expected_fee_usd'] ?? 0) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right text-slate-600">
                                    {{ $currency->format($row['charged_fee_usd'] ?? 0) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold text-rose-700">
                                    {{ $currency->format($row['shortfall_usd'] ?? 0) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $st === 'Resolved' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : ($st === 'Open' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-amber-50 text-amber-800 border border-amber-200') }}">
                                        {{ $st }}
                                    </span>
                                </td>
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
            const symbol = @json($symbol);
            const channelData = @json($data['charts']['by_channel']);
            const currencyData = @json($data['charts']['by_currency']);

            const formatVal = (v) => {
                const n = Number(v);
                if (Math.abs(n) >= 1e9) return `${symbol}${(n / 1e9).toFixed(2)}B`;
                if (Math.abs(n) >= 1e6) return `${symbol}${(n / 1e6).toFixed(2)}M`;
                if (Math.abs(n) >= 1e3) return `${symbol}${(n / 1e3).toFixed(1)}K`;
                return `${symbol}${n.toFixed(0)}`;
            };

            const chCtx = document.getElementById('chart-leakage-channel');
            if (chCtx) {
                new window.Chart(chCtx, {
                    type: 'bar',
                    data: {
                        labels: channelData.labels,
                        datasets: [{
                            label: 'Fee Shortfall',
                            data: channelData.values_usd.map((v) => Number((v * fxRate).toFixed(2))),
                            backgroundColor: '#B92622',
                            borderRadius: 6,
                        }],
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: '#221D1B',
                                callbacks: { label: (c) => `Shortfall: ${formatVal(c.parsed.x)}` },
                            },
                        },
                        scales: {
                            x: { grid: { color: '#F1F5F9' }, ticks: { color: '#64748B', callback: formatVal } },
                            y: { grid: { display: false }, ticks: { color: '#0F172A', font: { weight: '600', size: 11 } } },
                        },
                    },
                });
            }

            const curCtx = document.getElementById('chart-leakage-currency');
            if (curCtx) {
                new window.Chart(curCtx, {
                    type: 'bar',
                    data: {
                        labels: currencyData.labels,
                        datasets: [{
                            label: 'Fee Shortfall',
                            data: currencyData.values_usd.map((v) => Number((v * fxRate).toFixed(2))),
                            backgroundColor: ['#2B1919', '#B92622', '#B92622', '#B92622', '#D44842', '#E58A84', '#F2B8B3'],
                            borderRadius: 6,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                backgroundColor: '#221D1B',
                                callbacks: { label: (c) => `Shortfall: ${formatVal(c.parsed.y)}` },
                            },
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { color: '#0F172A', font: { weight: '600', size: 11 } } },
                            y: { grid: { color: '#F1F5F9' }, ticks: { color: '#64748B', callback: formatVal } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
