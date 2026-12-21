@extends('layouts.app')

@section('title', 'Channel Uptime & Incidents')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
    @endphp

    <div class="space-y-6" x-data="{ search: '', channel: 'all', severity: 'all', slaOnly: false }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Channel Uptime &amp; Incidents
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('operations.uptime') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Uptime</a>
                    <a href="{{ route('operations.failure-rates') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Failure Rates</a>
                    <a href="{{ route('operations.processing-delays') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Delays</a>
                    <a href="{{ route('operations.cost-to-serve') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Cost to Serve</a>
                    <a href="{{ route('operations.ratios') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Ratios</a>
                    {{-- Hidden for demo: <a href="{{ route('operations.data-freshness') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Data Freshness</a> --}}
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Tracks payment channel availability, outage duration, mean time to resolution (MTTR), and SLA breaches alongside estimated revenue impact from downtime.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('operations.people') }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    People &amp; Reward &rarr;
                </a>
                <a href="{{ route('operations.uptime.export') }}" class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Hero KPI Row --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Composite Uptime</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white/10 text-[#F9E8E4]">SLA 99.90%</span>
                </div>
                <div class="mt-3 text-3xl font-bold mp-tabular">{{ number_format($kpis['avg_uptime_pct'], 3) }}%</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Avg MTTR</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ $kpis['avg_mttr_minutes'] }} mins</div>
            </div>

            <div class="rounded-2xl bg-rose-50/70 p-5 shadow-sm border border-rose-200">
                <div class="text-xs font-semibold uppercase tracking-wider text-rose-700">SLA Breaches</div>
                <div class="mt-3 text-3xl font-bold text-rose-900 mp-tabular">{{ number_format($kpis['sla_breaches']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Revenue Impact</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ $currency->format($kpis['revenue_impact_usd'], null, true) }}</div>
            </div>
        </section>

        {{-- Channel Uptime Scorecards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach ($data['scorecards'] as $card)
                <button type="button"
                        @click="channel = channel === @js($card['channel']) ? 'all' : @js($card['channel'])"
                        :class="channel === @js($card['channel']) ? 'ring-2 ring-[#B92622] border-[#B92622]' : 'border-slate-100 hover:border-[#B92622]/40'"
                        class="text-left rounded-2xl bg-white p-5 shadow-sm border transition-all cursor-pointer">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-bold text-[#221D1B]">{{ $card['channel'] }}</span>
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold uppercase tracking-wide {{ $card['meets_sla'] ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                            {{ $card['meets_sla'] ? 'On SLA' : 'SLA Watch' }}
                        </span>
                    </div>
                    <div class="mt-3 flex items-baseline justify-between mp-tabular">
                        <span class="text-2xl font-bold text-[#221D1B]">{{ number_format($card['avg_uptime_pct'], 3) }}%</span>
                        <span class="text-xs font-semibold text-slate-500">MTTR {{ $card['avg_mttr_minutes'] }}m</span>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-xs text-slate-500 mp-tabular">
                        <span>{{ $card['sla_breaches'] }} SLA breaches</span>
                        <span>{{ $currency->format($card['revenue_impact_usd'], null, true) }} impact</span>
                    </div>
                </button>
            @endforeach
        </section>

        {{-- 24-Month Uptime & MTTR Trend Chart --}}
        <section class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
            <h2 class="text-sm font-bold text-[#221D1B] mb-3">24-Month Availability vs. MTTR</h2>
            <div class="relative h-72">
                <canvas id="chart-uptime-trend"></canvas>
            </div>
        </section>

        {{-- Incident Timeline Ledger --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Incident Timeline</h2>

                <div class="flex flex-wrap items-center gap-3">
                    <input type="text" x-model="search" placeholder="Search ID, root cause, country..." class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs focus:border-[#B92622] focus:outline-none">
                    <select x-model="severity" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Severities</option>
                        @foreach ($data['filters']['severities'] as $sev)
                            <option value="{{ $sev }}">{{ $sev }}</option>
                        @endforeach
                    </select>
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-rose-700 cursor-pointer select-none">
                        <input type="checkbox" x-model="slaOnly" class="rounded border-rose-300 text-rose-600">
                        <span>SLA breaches only</span>
                    </label>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Incident / Date</th>
                            <th class="px-5 py-3.5">Channel &amp; Country</th>
                            <th class="px-5 py-3.5">Root Cause</th>
                            <th class="px-5 py-3.5 text-right">Uptime %</th>
                            <th class="px-5 py-3.5 text-right">Downtime / Resolution</th>
                            <th class="px-5 py-3.5 text-right">Rev. Impact</th>
                            <th class="px-5 py-3.5 text-right">Severity</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach (array_slice($data['rows'], 0, 80) as $row)
                            @php
                                $breached = (bool) ($row['sla_breached'] ?? false);
                                $sev = (string) ($row['severity'] ?? 'Low');
                                $searchKey = strtolower(($row['incident_id'] ?? '').' '.($row['channel'] ?? '').' '.($row['country'] ?? '').' '.($row['root_cause'] ?? ''));
                            @endphp
                            <tr x-show="(!slaOnly || {{ $breached ? 'true' : 'false' }}) && (channel === 'all' || channel === @js($row['channel'] ?? '')) && (severity === 'all' || severity === @js($sev)) && (@js($searchKey).includes(search.toLowerCase()))"
                                data-inspect-type="uptime"
                                data-inspect-id="{{ $row['incident_id'] ?? '' }}"
                                class="cursor-pointer {{ $breached ? 'bg-rose-50/35 hover:bg-rose-50/75' : 'hover:bg-[#FFF2F1]/45' }} transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-mono text-xs font-semibold text-[#221D1B]">{{ $row['incident_id'] ?? '' }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $row['incident_date'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-semibold text-slate-800">{{ $row['channel'] ?? '' }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $row['country'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 text-xs font-medium text-slate-700">{{ $row['root_cause'] ?? '' }}</td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold {{ $breached ? 'text-rose-700' : 'text-emerald-700' }}">
                                    {{ number_format((float) ($row['uptime_pct'] ?? 100), 3) }}%
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right text-slate-700">
                                    {{ $row['downtime_minutes'] ?? 0 }}m / {{ $row['mttr_minutes'] ?? 0 }}m
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-semibold text-[#221D1B]">
                                    {{ $currency->format($row['revenue_impact_usd'] ?? 0, null, true) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $sev === 'Critical' ? 'bg-rose-600 text-white' : ($sev === 'High' ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-700') }}">
                                        {{ $sev }}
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
            const monthly = @json($data['charts']['monthly']);
            const ctx = document.getElementById('chart-uptime-trend');
            if (!ctx) return;

            new window.Chart(ctx, {
                data: {
                    labels: monthly.labels,
                    datasets: [
                        {
                            type: 'line',
                            label: 'Uptime (%)',
                            data: monthly.uptime_pct,
                            borderColor: '#B92622',
                            backgroundColor: 'rgba(0, 71, 171, 0.12)',
                            fill: true,
                            borderWidth: 2.5,
                            tension: 0.25,
                            yAxisID: 'y',
                        },
                        {
                            type: 'line',
                            label: 'SLA Target (99.90%)',
                            data: monthly.labels.map(() => 99.9),
                            borderColor: '#DC2626',
                            borderWidth: 1.8,
                            pointRadius: 0,
                            fill: false,
                            yAxisID: 'y',
                        },
                        {
                            type: 'bar',
                            label: 'Avg MTTR (mins)',
                            data: monthly.mttr_minutes,
                            backgroundColor: 'rgba(11, 37, 69, 0.25)',
                            borderRadius: 4,
                            yAxisID: 'y1',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: { legend: { position: 'bottom', labels: { font: { size: 11, weight: '600' } } } },
                    scales: {
                        x: { grid: { display: false }, ticks: { maxTicksLimit: 10 } },
                        y: { position: 'left', suggestedMin: 99.4, suggestedMax: 100, grid: { color: '#F1F5F9' }, ticks: { callback: (v) => `${v}%` } },
                        y1: { position: 'right', grid: { drawOnChartArea: false }, ticks: { callback: (v) => `${v}m` } },
                    },
                },
            });
        });
    </script>
@endpush
