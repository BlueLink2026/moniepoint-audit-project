@extends('layouts.app')

@section('title', 'Alert Outcomes')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
        $currencyMeta = $auditContext['currency'];
        $canTriage = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Alert Outcomes
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('fraud.alerts') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Suspicious Activity</a>
                    <a href="{{ route('fraud.risk-score') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Risk Score</a>
                    <a href="{{ route('fraud.velocity') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Transaction Patterns</a>
                    <a href="{{ route('fraud.outcomes') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Alert Outcomes</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Measures investigation resolution performance across fraud rules, showing confirmed fraud rates, AML escalations, false positives, and open triage backlogs.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('fraud.alerts.export') }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Evaluate fraud detection alert precision and identify which typologies in fraud_alerts carry the highest exposure.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Total Monitored Alerts</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ number_format($kpis['total_alerts']) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">
                    {{ number_format($kpis['dispositioned_count']) }} dispositioned | {{ number_format($kpis['pending_triage_count']) }} open
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Confirmed Fraud</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ number_format($kpis['confirmed_fraud_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">Volume: {{ $currency->format($kpis['confirmed_fraud_usd'], null, true) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Escalated to AML</div>
                <div class="mt-3 text-3xl font-bold text-[#B92622] mp-tabular">{{ number_format($kpis['escalated_aml_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">Volume: {{ $currency->format($kpis['escalated_aml_usd'], null, true) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">False Positive Rate</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['false_positive_rate_pct'], 1) }}%</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">Alert accuracy: {{ number_format($kpis['precision_rate_pct'], 1) }}%</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-6 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Alert Disposition Funnel</h2>
                    <span class="text-xs text-slate-400">Fraud Case Log</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="outcomeFunnelChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-6 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Outcomes by Detection Typology</h2>
                    <span class="text-xs text-slate-500">Rule effectiveness</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="outcomeRuleChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('fraud.outcomes') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-4 gap-3">
                <select name="triage_status" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Outcomes</option>
                    @foreach ($options['statuses'] as $st)
                        <option value="{{ $st }}" @selected($filters['triage_status'] === $st)>{{ $st }}</option>
                    @endforeach
                </select>

                <select name="alert_type" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Typologies</option>
                    @foreach ($options['typologies'] as $typ)
                        <option value="{{ $typ }}" @selected($filters['alert_type'] === $typ)>{{ $typ }}</option>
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
                    <a href="{{ route('fraud.outcomes') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Alert ID</th>
                            <th class="px-5 py-3.5">Date</th>
                            <th class="px-5 py-3.5">Customer</th>
                            <th class="px-5 py-3.5">Country</th>
                            <th class="px-5 py-3.5">Typology</th>
                            <th class="px-5 py-3.5 text-right">Amount</th>
                            <th class="px-5 py-3.5 text-right">Risk</th>
                            <th class="px-5 py-3.5">Outcome</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse (array_slice($rows, 0, 150) as $row)
                            @php
                                $status = (string) ($row['triage_status'] ?? 'New');
                                $badgeClass = match ($status) {
                                    'Confirmed Fraud' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'Escalated to AML' => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                    'False Positive' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Investigating' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-slate-100 text-slate-700 border-slate-200',
                                };
                            @endphp
                            <tr data-inspect-type="fraud"
                                data-inspect-id="{{ $row['alert_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['alert_id'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['alert_date'] ?? '' }}</td>
                                <td class="px-5 py-3 font-mono text-slate-700 whitespace-nowrap">{{ $pii->maskIdentifier((string) ($row['customer_id'] ?? '')) }}</td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap">{{ $row['country'] ?? '' }}</td>
                                <td class="px-5 py-3 font-medium text-[#B92622] whitespace-nowrap">{{ $row['alert_type'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format((float) ($row['amount_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-bold mp-tabular">{{ (int) ($row['risk_score'] ?? 0) }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    @if ($canTriage && ! empty($row['alert_id']))
                                        <form method="POST" action="{{ route('fraud.alerts.triage', $row['alert_id']) }}">
                                            @csrf
                                            @method('PATCH')
                                            <select name="triage_status"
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
                                    No alert outcomes match the selected filters.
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

            const fCtx = document.getElementById('outcomeFunnelChart');
            if (fCtx) {
                new window.Chart(fCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.funnel_labels,
                        datasets: [{
                            label: 'Alert Count',
                            data: charts.funnel_counts,
                            backgroundColor: ['#64748B', '#D97706', '#B92622', '#E11D48', '#10B981'],
                            borderRadius: 6,
                            maxBarThickness: 42,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { grid: { color: '#F1F5F9' }, ticks: { font: { size: 11 } } },
                            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }

            const rCtx = document.getElementById('outcomeRuleChart');
            if (rCtx && charts.rule_labels.length > 0) {
                new window.Chart(rCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.rule_labels,
                        datasets: [
                            { label: 'Open / Triage', data: charts.rule_open, backgroundColor: '#94A3B8', borderRadius: 4 },
                            { label: 'Escalated AML', data: charts.rule_escalated, backgroundColor: '#B92622', borderRadius: 4 },
                            { label: 'Confirmed Fraud', data: charts.rule_confirmed, backgroundColor: '#E11D48', borderRadius: 4 },
                            { label: 'False Positive', data: charts.rule_fp, backgroundColor: '#10B981', borderRadius: 4 },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                        scales: {
                            x: { stacked: true, grid: { display: false }, ticks: { font: { size: 10 } } },
                            y: { stacked: true, grid: { color: '#F1F5F9' }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
