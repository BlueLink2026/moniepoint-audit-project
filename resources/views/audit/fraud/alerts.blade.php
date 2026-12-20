@extends('layouts.app')

@section('title', 'Fraud Monitoring & Alerts')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
        $fxRate = (float) $currencyMeta['rate'];
        $symbol = $currencyMeta['symbol'];
        $canTriage = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6" x-data="{ search: '', typology: 'all', triage: 'all' }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Fraud Monitoring &amp; Alerts
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('fraud.alerts') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Suspicious Activity</a>
                    <a href="{{ route('fraud.risk-score') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Risk Score</a>
                    <a href="{{ route('fraud.velocity') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Transaction Patterns</a>
                    <a href="{{ route('fraud.outcomes') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Alert Outcomes</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Surfaces real-time suspicious activity and AML alerts across late-night high-value transfers, rapid velocity bursts, and sub-threshold structuring for investigator triage.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('fraud.velocity') }}"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    Velocity &amp; Structuring &rarr;
                </a>
                <a href="{{ route('fraud.alerts.export') }}"
                   class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Hero KPI Row --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Flagged Exposure</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white/10 text-[#F9E8E4] mp-tabular">
                        {{ number_format($kpis['open_alerts']) }} open
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_exposure_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Late-Night High-Value</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-[#221D1B] mp-tabular">
                        Risk {{ $kpis['late_night']['avg_risk'] }}
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['late_night']['count']) }}
                </div>
                <div class="mt-1 text-xs font-medium text-slate-500 mp-tabular">
                    {{ $currency->format($kpis['late_night']['amount_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Rapid Velocity</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-[#FFF2F1] text-[#B92622] mp-tabular">
                        Risk {{ $kpis['rapid_velocity']['avg_risk'] }}
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['rapid_velocity']['count']) }}
                </div>
                <div class="mt-1 text-xs font-medium text-slate-500 mp-tabular">
                    {{ $currency->format($kpis['rapid_velocity']['amount_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Sub-$10k Structuring</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-50 text-rose-700 mp-tabular">
                        Risk {{ $kpis['structuring']['avg_risk'] }}
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['structuring']['count']) }}
                </div>
                <div class="mt-1 text-xs font-medium text-slate-500 mp-tabular">
                    {{ $currency->format($kpis['structuring']['amount_usd'], null, true) }}
                </div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-8 rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Risk Score vs. Amount ({{ $currencyMeta['code'] }})</h2>
                <div class="relative h-72">
                    <canvas id="chart-fraud-scatter"></canvas>
                </div>
            </div>

            <div class="lg:col-span-4 rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Triage Status</h2>
                <div class="relative h-72">
                    <canvas id="chart-fraud-status"></canvas>
                </div>
            </div>
        </section>

        {{-- Interactive Alert Triage Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Alert Triage Queue</h2>

                <div class="flex flex-wrap items-center gap-2.5">
                    <input type="text"
                           x-model="search"
                           placeholder="Search alert ID, customer, country..."
                           class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-[#B92622] focus:outline-none">

                    <select x-model="typology" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Typologies</option>
                        @foreach ($data['filters']['typologies'] as $type)
                            <option value="{{ $type }}">{{ $type }}</option>
                        @endforeach
                    </select>

                    <select x-model="triage" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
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
                            <th class="px-5 py-3.5">Alert / Timestamp</th>
                            <th class="px-5 py-3.5">Customer ID</th>
                            <th class="px-5 py-3.5">Typology</th>
                            <th class="px-5 py-3.5 text-right">Amount ({{ $currencyMeta['code'] }})</th>
                            <th class="px-5 py-3.5 text-center">Risk Score</th>
                            <th class="px-5 py-3.5">Status</th>
                            @if ($canTriage)
                                <th class="px-5 py-3.5 text-right">Triage Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach (array_slice($data['rows'], 0, 80) as $row)
                            @php
                                $alertId = (string) ($row['alert_id'] ?? '');
                                $maskedCustomer = $pii->maskIdentifier((string) ($row['customer_id'] ?? ''));
                                $type = (string) ($row['alert_type'] ?? '');
                                $st = (string) ($row['triage_status'] ?? 'New');
                                $risk = (int) ($row['risk_score'] ?? 0);
                                $searchKey = strtolower($alertId.' '.$maskedCustomer.' '.($row['country'] ?? '').' '.$type.' '.$st);
                            @endphp
                            <tr x-show="(typology === 'all' || typology === @js($type)) && (triage === 'all' || triage === @js($st)) && (@js($searchKey).includes(search.toLowerCase()))"
                                data-inspect-type="fraud"
                                data-inspect-id="{{ $alertId }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-mono text-xs font-semibold text-[#221D1B]">{{ $alertId }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $row['alert_date'] ?? '' }} at {{ sprintf('%02d:00', (int) ($row['transaction_hour'] ?? 0)) }} UTC</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-mono text-xs text-slate-800">{{ $maskedCustomer }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $row['country'] ?? '' }} / {{ $row['channel'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $type === 'Sub-$10k Structuring' ? 'bg-rose-50 text-rose-700 border border-rose-200' : ($type === 'Rapid Velocity' ? 'bg-[#FFF2F1] text-[#B92622] border border-[#F3D5D2]' : 'bg-slate-100 text-[#221D1B] border border-slate-200') }}">
                                        {{ $type }}
                                    </span>
                                    <div class="text-[11px] text-slate-400 mt-0.5">{{ $row['velocity_count'] ?? 1 }} transactions in window</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold text-[#221D1B]">
                                    {{ $currency->format($row['amount_usd'] ?? 0) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-center">
                                    <span class="inline-flex items-center justify-center w-9 h-7 rounded-lg text-xs font-bold {{ $risk >= 90 ? 'bg-rose-600 text-white' : ($risk >= 80 ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-700') }}">
                                        {{ $risk }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $st === 'Confirmed Fraud' || $st === 'Escalated to AML' ? 'bg-rose-50 text-rose-700 border border-rose-200' : ($st === 'False Positive' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200') }}">
                                        {{ $st }}
                                    </span>
                                </td>
                                @if ($canTriage)
                                    <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                        <div class="inline-flex items-center gap-1">
                                            @foreach ([
                                                'Investigating' => ['label' => 'Investigate', 'cls' => 'bg-slate-100 hover:bg-slate-200 text-slate-700'],
                                                'Escalated to AML' => ['label' => 'Escalate', 'cls' => 'bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200'],
                                                'False Positive' => ['label' => 'Clear', 'cls' => 'bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border border-emerald-200'],
                                            ] as $nextStatus => $btn)
                                                <form method="POST" action="{{ route('fraud.alerts.triage', $alertId) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="triage_status" value="{{ $nextStatus }}">
                                                    <button type="submit"
                                                            class="px-2 py-1 rounded-md text-[11px] font-semibold transition-colors cursor-pointer {{ $btn['cls'] }}">
                                                        {{ $btn['label'] }}
                                                    </button>
                                                </form>
                                            @endforeach
                                        </div>
                                    </td>
                                @endif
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
            const scatter = @json($data['charts']['scatter']);
            const statusLabels = @json($data['charts']['status_labels']);
            const statusCounts = @json($data['charts']['status_counts']);

            const formatVal = (v) => {
                const n = Number(v);
                if (Math.abs(n) >= 1e6) return `${symbol}${(n / 1e6).toFixed(2)}M`;
                if (Math.abs(n) >= 1e3) return `${symbol}${(n / 1e3).toFixed(1)}K`;
                return `${symbol}${n.toFixed(0)}`;
            };

            const scalePoints = (pts) => (pts || []).map((p) => ({
                x: Number((p.x * fxRate).toFixed(2)),
                y: p.y,
                id: p.id,
                country: p.country,
                hour: p.hour,
            }));

            const scatterCtx = document.getElementById('chart-fraud-scatter');
            if (scatterCtx) {
                new window.Chart(scatterCtx, {
                    type: 'scatter',
                    data: {
                        datasets: [
                            {
                                label: 'Late-Night High-Value',
                                data: scalePoints(scatter['Late-Night High-Value']),
                                backgroundColor: 'rgba(11, 37, 69, 0.78)',
                                pointRadius: 5,
                            },
                            {
                                label: 'Rapid Velocity',
                                data: scalePoints(scatter['Rapid Velocity']),
                                backgroundColor: 'rgba(0, 82, 255, 0.75)',
                                pointRadius: 5,
                            },
                            {
                                label: 'Sub-$10k Structuring',
                                data: scalePoints(scatter['Sub-$10k Structuring']),
                                backgroundColor: 'rgba(220, 38, 38, 0.8)',
                                pointRadius: 5.5,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { position: 'bottom', labels: { font: { size: 11, weight: '600' }, color: '#475569' } },
                            tooltip: {
                                backgroundColor: '#221D1B',
                                callbacks: {
                                    label: (c) => {
                                        const pt = c.raw;
                                        return `${pt.id} (${pt.country}): ${formatVal(pt.x)} | Risk ${pt.y}`;
                                    },
                                },
                            },
                        },
                        scales: {
                            x: {
                                title: { display: true, text: 'Transaction Amount', color: '#475569', font: { size: 11, weight: '600' } },
                                grid: { color: '#F1F5F9' },
                                ticks: { color: '#64748B', callback: formatVal },
                            },
                            y: {
                                min: 60,
                                max: 100,
                                title: { display: true, text: 'Risk Score', color: '#475569', font: { size: 11, weight: '600' } },
                                grid: { color: '#F1F5F9' },
                                ticks: { color: '#64748B' },
                            },
                        },
                    },
                });
            }

            const statusCtx = document.getElementById('chart-fraud-status');
            if (statusCtx) {
                new window.Chart(statusCtx, {
                    type: 'doughnut',
                    data: {
                        labels: statusLabels,
                        datasets: [{
                            data: statusCounts,
                            backgroundColor: ['#B92622', '#F59E0B', '#DC2626', '#10B981', '#2B1919'],
                            borderWidth: 2,
                            borderColor: '#FFFFFF',
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '62%',
                        plugins: {
                            legend: { position: 'bottom', labels: { font: { size: 11, weight: '600' }, color: '#334155', padding: 12 } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
