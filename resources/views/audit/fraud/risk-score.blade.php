@extends('layouts.app')

@section('title', 'Fraud Risk Score')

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
                    Risk Score
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('fraud.alerts') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Suspicious Activity</a>
                    <a href="{{ route('fraud.risk-score') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Risk Score</a>
                    <a href="{{ route('fraud.velocity') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Transaction Patterns</a>
                    <a href="{{ route('fraud.outcomes') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Alert Outcomes</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Ranks customer accounts and transaction cohorts by composite fraud risk score, combining velocity, structuring behavior, and anomaly signals to focus investigations.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('fraud.risk-score.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Analyze Critical risk band transactions (risk_score >= 88) in fraud_risk_scores by country and channel.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Average Risk Score</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ number_format($kpis['avg_risk_score'], 1) }} <span class="text-base font-medium text-[#F4DFD9]">/ 100</span>
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['total_scored']) }} scored alerts</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Critical Band (88+)</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">Immediate</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ number_format($kpis['critical_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">Exposure: {{ $currency->format($kpis['critical_exposure_usd'], null, true) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">High Band (78 to 87)</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['high_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Priority investigation queue</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Highest Risk Channel</div>
                <div class="mt-3 text-xl font-bold text-[#221D1B] truncate">{{ $kpis['top_risk_channel'] }}</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">Total exposure: {{ $currency->format($kpis['total_exposure_usd'], null, true) }}</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Risk Band Distribution</h2>
                    <span class="text-xs text-slate-400">Risk Scoring Model</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="riskBandChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Average Risk Score by Country</h2>
                    <span class="text-xs text-slate-500">0 to 100 scale</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="riskCountryChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('fraud.risk-score') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search txn, customer, rule..."
                       class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

                <select name="risk_band" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Risk Bands</option>
                    @foreach ($options['bands'] as $b)
                        <option value="{{ $b }}" @selected($filters['risk_band'] === $b)>{{ $b }}</option>
                    @endforeach
                </select>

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

                <select name="customer_segment" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Segments</option>
                    @foreach ($options['segments'] as $seg)
                        <option value="{{ $seg }}" @selected($filters['customer_segment'] === $seg)>{{ $seg }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                        Apply
                    </button>
                    <a href="{{ route('fraud.risk-score') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Transaction ID</th>
                            <th class="px-5 py-3.5">Date</th>
                            <th class="px-5 py-3.5">Customer</th>
                            <th class="px-5 py-3.5">Country / Channel</th>
                            <th class="px-5 py-3.5 text-right">Amount</th>
                            <th class="px-5 py-3.5 text-right">Daily Transactions</th>
                            <th class="px-5 py-3.5">Detection Signal</th>
                            <th class="px-5 py-3.5 text-right">Score</th>
                            <th class="px-5 py-3.5">Band</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $band = (string) ($row['risk_band'] ?? 'Medium');
                                $bandClass = match ($band) {
                                    'Critical' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'High' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    'Elevated' => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                    default => 'bg-slate-100 text-slate-700 border-slate-200',
                                };
                            @endphp
                            <tr data-inspect-type="risk_score"
                                data-inspect-id="{{ $row['transaction_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['transaction_id'] ?? '' }}</td>
                                <td class="px-5 py-3.5 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['transaction_date'] ?? '' }}</td>
                                <td class="px-5 py-3.5 font-mono text-slate-700 whitespace-nowrap">{{ $pii->maskIdentifier((string) ($row['customer_id'] ?? '')) }}</td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="font-medium text-slate-800">{{ $row['country'] ?? '' }}</span>
                                    <span class="text-slate-400"> / </span>
                                    <span class="text-[#B92622]">{{ $row['channel'] ?? '' }}</span>
                                </td>
                                <td class="px-5 py-3.5 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format((float) ($row['amount_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3.5 text-right text-slate-700 mp-tabular">{{ number_format((int) ($row['daily_txn_count'] ?? 1)) }}</td>
                                <td class="px-5 py-3.5 text-slate-700">{{ $row['detected_fraud_type'] ?? '' }}</td>
                                <td class="px-5 py-3.5 text-right font-bold text-[#221D1B] mp-tabular">{{ (int) ($row['risk_score'] ?? 0) }}</td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $bandClass }}">
                                        {{ $band }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No scored alerts match the selected filters.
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

            const bCtx = document.getElementById('riskBandChart');
            if (bCtx) {
                new window.Chart(bCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.band_labels,
                        datasets: [{
                            data: charts.band_counts,
                            backgroundColor: ['#E11D48', '#D97706', '#B92622', '#94A3B8'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '66%',
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 14, font: { size: 11 } } } },
                    },
                });
            }

            const cCtx = document.getElementById('riskCountryChart');
            if (cCtx && charts.country_labels.length > 0) {
                new window.Chart(cCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.country_labels,
                        datasets: [{
                            label: 'Avg Risk Score',
                            data: charts.country_scores,
                            backgroundColor: '#B92622',
                            borderRadius: 6,
                            maxBarThickness: 36,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { min: 50, max: 100, grid: { color: '#F1F5F9' }, ticks: { font: { size: 11 } } },
                            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
