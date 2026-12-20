@extends('layouts.app')

@section('title', 'Velocity & Structuring Patterns')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
    @endphp

    <div class="space-y-6" x-data="{ tab: 'structuring', search: '' }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Velocity &amp; Structuring Patterns
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('fraud.alerts') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Suspicious Activity</a>
                    <a href="{{ route('fraud.risk-score') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Risk Score</a>
                    <a href="{{ route('fraud.velocity') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Transaction Patterns</a>
                    <a href="{{ route('fraud.outcomes') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Alert Outcomes</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Analyzes abnormal transaction frequency, off-hours spikes, and structured payment clusters to expose coordinated fraud and money laundering patterns.</p>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('fraud.alerts') }}"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    &larr; Fraud Alerts
                </a>
                <a href="{{ route('fraud.alerts.export') }}"
                   class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- 24-Hour Temporal Distribution Chart --}}
        <section class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
            <div class="flex items-center justify-between gap-2 mb-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Alerts by Hour (UTC)</h2>
                <span class="px-2.5 py-1 rounded-lg text-xs font-semibold bg-[#2B1919] text-white mp-tabular">
                    {{ number_format($kpis['late_night']['count']) }} Late-Night
                </span>
            </div>
            <div class="relative h-64">
                <canvas id="chart-fraud-hourly"></canvas>
            </div>
        </section>

        {{-- Pattern Tabs + Evidence Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-1.5 bg-slate-100 p-1 rounded-xl">
                    <button type="button" @click="tab = 'structuring'"
                            :class="tab === 'structuring' ? 'bg-white text-[#221D1B] shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                        Sub-$10k Structuring ({{ count($data['structuring_alerts']) }})
                    </button>
                    <button type="button" @click="tab = 'velocity'"
                            :class="tab === 'velocity' ? 'bg-white text-[#221D1B] shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                        Rapid Velocity ({{ count($data['velocity_alerts']) }})
                    </button>
                    <button type="button" @click="tab = 'late_night'"
                            :class="tab === 'late_night' ? 'bg-white text-[#221D1B] shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                            class="px-3.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                        Late-Night High-Value ({{ count($data['late_night_alerts']) }})
                    </button>
                </div>

                <input type="text"
                       x-model="search"
                       placeholder="Search alert ID, customer, country..."
                       class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-[#B92622] focus:outline-none">
            </div>

            @foreach ([
                'structuring' => $data['structuring_alerts'],
                'velocity' => $data['velocity_alerts'],
                'late_night' => $data['late_night_alerts'],
            ] as $tabKey => $rows)
                <div x-show="tab === '{{ $tabKey }}'" class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                        <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-5 py-3.5">Alert ID</th>
                                <th class="px-5 py-3.5">Customer ID</th>
                                <th class="px-5 py-3.5">Country / Channel</th>
                                <th class="px-5 py-3.5 text-center">Hour (UTC)</th>
                                <th class="px-5 py-3.5 text-right">Burst Count</th>
                                <th class="px-5 py-3.5 text-right">Amount ({{ $currencyMeta['code'] }})</th>
                                <th class="px-5 py-3.5 text-center">Risk Score</th>
                                <th class="px-5 py-3.5 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                            @foreach (array_slice($rows, 0, 50) as $row)
                                @php
                                    $masked = $pii->maskIdentifier((string) ($row['customer_id'] ?? ''));
                                    $searchKey = strtolower(($row['alert_id'] ?? '').' '.$masked.' '.($row['country'] ?? '').' '.($row['channel'] ?? ''));
                                @endphp
                                <tr x-show="@js($searchKey).includes(search.toLowerCase())"
                                    data-inspect-type="fraud"
                                    data-inspect-id="{{ $row['alert_id'] ?? '' }}"
                                    class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                    <td class="px-5 py-3.5 whitespace-nowrap font-mono text-xs font-semibold text-[#221D1B]">
                                        {{ $row['alert_id'] ?? '' }}
                                    </td>
                                    <td class="px-5 py-3.5 whitespace-nowrap font-mono text-xs text-slate-700">
                                        {{ $masked }}
                                    </td>
                                    <td class="px-5 py-3.5 whitespace-nowrap">
                                        <span class="font-semibold text-slate-800">{{ $row['country'] ?? '' }}</span>
                                        <span class="text-slate-400"> / </span>
                                        <span class="text-slate-600">{{ $row['channel'] ?? '' }}</span>
                                    </td>
                                    <td class="px-5 py-3.5 whitespace-nowrap text-center font-mono text-xs text-slate-700">
                                        {{ sprintf('%02d:00', (int) ($row['transaction_hour'] ?? 0)) }}
                                    </td>
                                    <td class="px-5 py-3.5 whitespace-nowrap text-right font-semibold text-[#B92622]">
                                        {{ number_format((int) ($row['velocity_count'] ?? 1)) }} transactions
                                    </td>
                                    <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold text-[#221D1B]">
                                        {{ $currency->format($row['amount_usd'] ?? 0) }}
                                    </td>
                                    <td class="px-5 py-3.5 whitespace-nowrap text-center">
                                        <span class="inline-flex items-center justify-center px-2 py-0.5 rounded-md text-xs font-bold {{ ((int) ($row['risk_score'] ?? 0)) >= 90 ? 'bg-rose-600 text-white' : 'bg-amber-100 text-amber-900' }}">
                                            {{ $row['risk_score'] ?? 0 }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 whitespace-nowrap text-right text-xs font-semibold text-slate-700">
                                        {{ $row['triage_status'] ?? 'New' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (!window.Chart) return;

            const labels = @json($data['charts']['hourly_labels']);
            const counts = @json($data['charts']['hourly_counts']);

            const ctx = document.getElementById('chart-fraud-hourly');
            if (!ctx) return;

            new window.Chart(ctx, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                        label: 'Flagged Alerts',
                        data: counts,
                        backgroundColor: labels.map((_, idx) => (idx <= 4 ? '#2B1919' : '#B92622')),
                        borderRadius: 5,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { backgroundColor: '#221D1B' },
                    },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: '#64748B', font: { size: 10 } } },
                        y: { grid: { color: '#F1F5F9' }, ticks: { color: '#64748B', stepSize: 2 } },
                    },
                },
            });
        });
    </script>
@endpush
