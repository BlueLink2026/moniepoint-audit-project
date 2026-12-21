@extends('layouts.app')

@section('title', 'Financial & Regulatory Ratios')

@section('content')
    @php
        $latest = $ratios['latest'];
        $previous = $ratios['previous'];
        $selectedEntity = $ratios['selected_entity'];
        $currencyCode = $auditContext['currency']['code'];

        $delta = function (?array $cur, ?array $prev, string $key): ?float {
            if (! $cur || ! $prev) {
                return null;
            }
            return round((float) $cur[$key] - (float) $prev[$key], 2);
        };
    @endphp

    <div class="space-y-6" x-data="{ breachesOnly: false, searchMonth: '' }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Financial &amp; Regulatory Ratios
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('operations.uptime') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Uptime</a>
                    <a href="{{ route('operations.failure-rates') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Failure Rates</a>
                    <a href="{{ route('operations.processing-delays') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Delays</a>
                    <a href="{{ route('operations.cost-to-serve') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Cost to Serve</a>
                    <a href="{{ route('operations.ratios') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Ratios</a>
                    {{-- Hidden for demo: <a href="{{ route('operations.data-freshness') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Data Freshness</a> --}}
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Tracks 24-month Capital Adequacy (CAR), Liquidity, Non-Performing Loan (NPL), and Cost-to-Income ratios against regulatory thresholds to flag early compliance breaches.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="px-3 py-1.5 rounded-xl bg-white border border-slate-200 text-xs font-semibold text-slate-700 mp-tabular">
                    {{ $ratios['breach_months_count'] }} Breach Months (24M)
                </span>
                <a href="{{ route('overview.ratios.export', ['entity' => $selectedEntity]) }}"
                   class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Entity / Regulator Switcher Bar --}}
        <div class="rounded-2xl bg-white p-3 shadow-sm border border-slate-100 flex flex-wrap items-center gap-2">
            <span class="px-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Entity</span>
            @foreach ($ratios['entities'] as $entityName)
                <a href="{{ route('overview.ratios', ['entity' => $entityName]) }}"
                   class="px-3.5 py-2 rounded-xl text-xs font-semibold transition-colors {{ $selectedEntity === $entityName ? 'bg-[#2B1919] text-white shadow-xs' : 'bg-[#F7F7F7] text-slate-700 hover:bg-slate-200/70' }}">
                    {{ $entityName }}
                </a>
            @endforeach
        </div>

        {{-- 4 Statutory Ratio Hero KPI Cards --}}
        @if ($latest)
            @php
                $kpiCards = [
                    [
                        'title' => 'Capital Adequacy (CAR)',
                        'value' => (float) $latest['car_pct'],
                        'threshold' => (float) $latest['car_threshold_pct'],
                        'comparator' => 'Min',
                        'breach' => (bool) $latest['car_breach'],
                        'delta' => $delta($latest, $previous, 'car_pct'),
                        'higherIsBetter' => true,
                        'navy' => true,
                    ],
                    [
                        'title' => 'Liquidity Ratio',
                        'value' => (float) $latest['liquidity_ratio_pct'],
                        'threshold' => (float) $latest['liquidity_threshold_pct'],
                        'comparator' => 'Min',
                        'breach' => (bool) $latest['liquidity_breach'],
                        'delta' => $delta($latest, $previous, 'liquidity_ratio_pct'),
                        'higherIsBetter' => true,
                        'navy' => false,
                    ],
                    [
                        'title' => 'Non-Performing Loans (NPL)',
                        'value' => (float) $latest['npl_ratio_pct'],
                        'threshold' => (float) $latest['npl_threshold_pct'],
                        'comparator' => 'Max',
                        'breach' => (bool) $latest['npl_breach'],
                        'delta' => $delta($latest, $previous, 'npl_ratio_pct'),
                        'higherIsBetter' => false,
                        'navy' => false,
                    ],
                    [
                        'title' => 'Cost-to-Income Ratio',
                        'value' => (float) $latest['cost_to_income_pct'],
                        'threshold' => (float) $latest['cti_threshold_pct'],
                        'comparator' => 'Max',
                        'breach' => (bool) $latest['cti_breach'],
                        'delta' => $delta($latest, $previous, 'cost_to_income_pct'),
                        'higherIsBetter' => false,
                        'navy' => false,
                    ],
                ];
            @endphp

            <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                @foreach ($kpiCards as $card)
                    <div class="rounded-2xl p-5 shadow-sm border {{ $card['navy'] ? 'bg-[#2B1919] text-white border-[#492322]' : ($card['breach'] ? 'bg-white border-rose-200 ring-1 ring-rose-100' : 'bg-white border-slate-100') }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold {{ $card['navy'] ? 'text-[#F4DFD9]' : 'text-slate-500' }}">
                                {{ $card['title'] }}
                            </span>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold uppercase tracking-wide {{ $card['breach'] ? 'bg-rose-600 text-white' : ($card['navy'] ? 'bg-emerald-500/20 text-emerald-200 border border-emerald-400/30' : 'bg-emerald-50 text-emerald-700 border border-emerald-200') }}">
                                {{ $card['breach'] ? 'Threshold Breach' : 'Compliant' }}
                            </span>
                        </div>

                        <div class="mt-3 flex items-baseline gap-2.5">
                            <span class="text-3xl font-bold tracking-tight mp-tabular {{ $card['navy'] ? 'text-white' : 'text-[#221D1B]' }}">
                                {{ number_format($card['value'], 2) }}%
                            </span>
                            @if ($card['delta'] !== null)
                                @php
                                    $favorable = $card['higherIsBetter'] ? $card['delta'] >= 0 : $card['delta'] <= 0;
                                @endphp
                                <span class="text-xs font-semibold mp-tabular {{ $card['navy'] ? ($favorable ? 'text-emerald-300' : 'text-rose-300') : ($favorable ? 'text-emerald-600' : 'text-rose-600') }}">
                                    {{ $card['delta'] >= 0 ? '+' : '' }}{{ number_format($card['delta'], 2) }}% MoM
                                </span>
                            @endif
                        </div>

                        <div class="mt-3 pt-3 border-t {{ $card['navy'] ? 'border-white/10 text-slate-300' : 'border-slate-100 text-slate-500' }} flex items-center justify-between text-xs">
                            <span>Regulatory {{ $card['comparator'] }}</span>
                            <span class="font-semibold mp-tabular {{ $card['navy'] ? 'text-white' : 'text-slate-800' }}">
                                {{ number_format($card['threshold'], 1) }}%
                            </span>
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        {{-- 2x2 Grid of 24-Month Trend Charts with Red Regulatory Threshold Lines --}}
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            @foreach ([
                ['id' => 'chart-car', 'title' => 'Capital Adequacy Ratio (CAR %)', 'subtitle' => 'Statutory floor: 15.0% minimum', 'badge' => 'Min 15.0%'],
                ['id' => 'chart-liquidity', 'title' => 'Liquidity Ratio (%)', 'subtitle' => 'Statutory floor: 30.0% minimum', 'badge' => 'Min 30.0%'],
                ['id' => 'chart-npl', 'title' => 'Non-Performing Loans (NPL %)', 'subtitle' => 'Regulatory ceiling: 5.0% maximum', 'badge' => 'Max 5.0%'],
                ['id' => 'chart-cti', 'title' => 'Cost-to-Income Ratio (%)', 'subtitle' => 'Board efficiency cap: 60.0% maximum', 'badge' => 'Max 60.0%'],
            ] as $chartSpec)
                <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h2 class="text-sm font-bold text-[#221D1B]">{{ $chartSpec['title'] }}</h2>
                        <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200 mp-tabular">
                            {{ $chartSpec['badge'] }}
                        </span>
                    </div>
                    <div class="relative h-64">
                        <canvas id="{{ $chartSpec['id'] }}"></canvas>
                    </div>
                </div>
            @endforeach
        </section>

        {{-- 24-Month Regulatory Ratio Ledger Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">24-Month Ledger ({{ $selectedEntity }})</h2>

                <div class="flex flex-wrap items-center gap-3">
                    <input type="text"
                           x-model="searchMonth"
                           placeholder="Search month (e.g. 2026-08)..."
                           class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs text-slate-900 placeholder:text-slate-400 focus:border-[#B92622] focus:outline-none">

                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer select-none">
                        <input type="checkbox" x-model="breachesOnly" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                        <span>Breaches only</span>
                    </label>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Period</th>
                            <th class="px-5 py-3.5 text-right">CAR (%)</th>
                            <th class="px-5 py-3.5 text-right">Liquidity (%)</th>
                            <th class="px-5 py-3.5 text-right">NPL (%)</th>
                            <th class="px-5 py-3.5 text-right">Cost-to-Income (%)</th>
                            <th class="px-5 py-3.5 text-right">Total Assets ({{ $currencyCode }})</th>
                            <th class="px-5 py-3.5 text-right">Reg. Capital ({{ $currencyCode }})</th>
                            <th class="px-5 py-3.5 text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach ($ratios['series_desc'] as $row)
                            @php
                                $anyBreach = (bool) $row['any_breach'];
                            @endphp
                            <tr x-show="(!breachesOnly || {{ $anyBreach ? 'true' : 'false' }}) && ('{{ $row['period_month'] }}'.includes(searchMonth.trim()))"
                                data-inspect-type="ratio_period"
                                data-inspect-id="{{ $row['period_month'] }}"
                                data-inspect-context="{{ json_encode(['period_month' => $row['period_month'], 'entity_region' => $selectedEntity]) }}"
                                class="cursor-pointer {{ $anyBreach ? 'bg-rose-50/40 hover:bg-rose-50/80' : 'hover:bg-[#FFF2F1]/45' }} transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap font-mono font-semibold text-[#221D1B]">
                                    {{ $row['period_month'] }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-semibold {{ $row['car_breach'] ? 'text-rose-700' : 'text-slate-800' }}">
                                    {{ number_format((float) $row['car_pct'], 2) }}%
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-semibold {{ $row['liquidity_breach'] ? 'text-rose-700' : 'text-slate-800' }}">
                                    {{ number_format((float) $row['liquidity_ratio_pct'], 2) }}%
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-semibold {{ $row['npl_breach'] ? 'text-rose-700' : 'text-slate-800' }}">
                                    {{ number_format((float) $row['npl_ratio_pct'], 2) }}%
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-semibold {{ $row['cti_breach'] ? 'text-rose-700' : 'text-slate-800' }}">
                                    {{ number_format((float) $row['cost_to_income_pct'], 2) }}%
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right text-slate-700">
                                    {{ $currency->format($row['total_assets_usd'], null, true) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right text-slate-700">
                                    {{ $currency->format($row['regulatory_capital_usd'], null, true) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                    @if ($anyBreach)
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold bg-rose-100 text-rose-800 border border-rose-200">
                                            Breach Flagged
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Compliant
                                        </span>
                                    @endif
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

            const payload = @json($ratios['chart_payload']);

            const buildRatioChart = (canvasId, label, values, threshold, breaches, minY, maxY) => {
                const canvas = document.getElementById(canvasId);
                if (!canvas) return;

                const ctx = canvas.getContext('2d');
                const gradient = ctx.createLinearGradient(0, 0, 0, 240);
                gradient.addColorStop(0, 'rgba(0, 71, 171, 0.16)');
                gradient.addColorStop(1, 'rgba(0, 71, 171, 0.00)');

                new window.Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: payload.labels,
                        datasets: [
                            {
                                label: label,
                                data: values,
                                borderColor: '#B92622',
                                backgroundColor: gradient,
                                borderWidth: 2.5,
                                fill: true,
                                tension: 0.28,
                                pointRadius: breaches.map((isBreach) => (isBreach ? 5 : 2.5)),
                                pointHoverRadius: 6,
                                pointBackgroundColor: breaches.map((isBreach) => (isBreach ? '#DC2626' : '#B92622')),
                                pointBorderColor: '#FFFFFF',
                                pointBorderWidth: 1.5,
                            },
                            {
                                label: 'Regulatory Threshold',
                                data: threshold,
                                borderColor: '#DC2626',
                                borderWidth: 2,
                                pointRadius: 0,
                                pointHoverRadius: 0,
                                fill: false,
                                tension: 0,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: {
                            mode: 'index',
                            intersect: false,
                        },
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    boxWidth: 14,
                                    boxHeight: 3,
                                    usePointStyle: false,
                                    color: '#475569',
                                    font: { size: 11, weight: '600' },
                                },
                            },
                            tooltip: {
                                backgroundColor: '#221D1B',
                                titleColor: '#F8FAFC',
                                bodyColor: '#E2E8F0',
                                padding: 10,
                                cornerRadius: 8,
                                callbacks: {
                                    label: (context) => `${context.dataset.label}: ${Number(context.parsed.y).toFixed(2)}%`,
                                },
                            },
                        },
                        scales: {
                            x: {
                                grid: { display: false },
                                ticks: {
                                    color: '#64748B',
                                    maxTicksLimit: 8,
                                    font: { size: 11 },
                                },
                            },
                            y: {
                                suggestedMin: minY,
                                suggestedMax: maxY,
                                grid: { color: '#F1F5F9' },
                                ticks: {
                                    color: '#64748B',
                                    font: { size: 11 },
                                    callback: (val) => `${val}%`,
                                },
                            },
                        },
                    },
                });
            };

            buildRatioChart('chart-car', 'CAR (%)', payload.car, payload.carThreshold, payload.carBreaches, 12, 22);
            buildRatioChart('chart-liquidity', 'Liquidity (%)', payload.liquidity, payload.liquidityThreshold, payload.liquidityBreaches, 24, 50);
            buildRatioChart('chart-npl', 'NPL (%)', payload.npl, payload.nplThreshold, payload.nplBreaches, 0, 8);
            buildRatioChart('chart-cti', 'Cost-to-Income (%)', payload.cti, payload.ctiThreshold, payload.ctiBreaches, 42, 68);
        });
    </script>
@endpush
