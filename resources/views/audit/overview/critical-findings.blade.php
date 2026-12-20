@extends('layouts.app')

@section('title', 'Critical Findings')

@section('content')
    @php
        $kpis = $findings['kpis'];
        $filters = $findings['filters'];
        $options = $findings['options'];
        $rows = $findings['rows'];
        $currencyMeta = $auditContext['currency'];
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Critical Findings
                </h1>
                <div class="inline-flex items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('overview.exposure') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Exposure</a>
                    <a href="{{ route('overview.critical-findings') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Critical Findings</a>
                    <a href="{{ route('overview.control-health') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Control Health</a>
                    <a href="{{ route('overview.trends') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Trends</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Highlights the highest-severity open audit findings across all control domains, displaying financial impact, assigned owners, and remediation deadlines.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('overview.critical-findings.export', request()->query()) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    <span>Export CSV</span>
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Summarize the highest financial impact open critical findings from audit_findings_register and highlight overdue owners.')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    <span>AI Brief</span>
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Active Financial Impact</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_impact_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">
                    {{ number_format($kpis['filtered_count']) }} findings matched
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Open Critical</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">Priority 1</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['open_critical_count']) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Unclosed critical severity items</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Overdue Actions</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">SLA Breach</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['overdue_count']) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Past remediation due date</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Verification Queue</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">{{ number_format($kpis['closed_count']) }} closed</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['pending_verification_count']) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Awaiting independent audit sign-off</div>
            </div>
        </section>

        {{-- Charts Row --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-8 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Financial Impact by Audit Domain ({{ $currencyMeta['code'] }})</h2>
                    <span class="text-xs text-slate-400">Audit Findings Register</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="findingsDomainChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-4 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Severity Mix</h2>
                    <span class="text-xs text-slate-500 mp-tabular">{{ number_format($kpis['filtered_count']) }} total</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="findingsSeverityChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter Bar + Findings Register Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('overview.critical-findings') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search ID, title, owner..."
                       class="lg:col-span-2 rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

                <select name="severity" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Severities</option>
                    @foreach ($options['severities'] as $sev)
                        <option value="{{ $sev }}" @selected($filters['severity'] === $sev)>{{ $sev }}</option>
                    @endforeach
                </select>

                <select name="domain" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Domains</option>
                    @foreach ($options['domains'] as $dom)
                        <option value="{{ $dom }}" @selected($filters['domain'] === $dom)>{{ $dom }}</option>
                    @endforeach
                </select>

                <select name="status" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Statuses</option>
                    @foreach ($options['statuses'] as $st)
                        <option value="{{ $st }}" @selected($filters['status'] === $st)>{{ $st }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                        Apply
                    </button>
                    <a href="{{ route('overview.critical-findings') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Finding ID</th>
                            <th class="px-5 py-3.5">Domain</th>
                            <th class="px-5 py-3.5">Finding</th>
                            <th class="px-5 py-3.5">Country</th>
                            <th class="px-5 py-3.5">Severity</th>
                            <th class="px-5 py-3.5 text-right">Impact ({{ $currencyMeta['code'] }})</th>
                            <th class="px-5 py-3.5">Owner</th>
                            <th class="px-5 py-3.5">Due Date</th>
                            <th class="px-5 py-3.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $sev = (string) ($row['severity'] ?? 'Medium');
                                $status = (string) ($row['status'] ?? 'Open');
                                $overdue = filter_var($row['is_overdue'] ?? false, FILTER_VALIDATE_BOOL);
                                $sevClass = match ($sev) {
                                    'Critical' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'High' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                };
                                $statusClass = match ($status) {
                                    'Closed' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Pending Verification' => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                    'In Remediation' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-slate-100 text-slate-700 border-slate-200',
                                };
                            @endphp
                            <tr data-inspect-type="finding"
                                data-inspect-id="{{ $row['finding_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 font-mono font-semibold text-[#221D1B] whitespace-nowrap">
                                    {{ $row['finding_id'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 font-medium text-[#B92622] whitespace-nowrap">
                                    {{ $row['domain'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 text-slate-800 font-medium max-w-sm">
                                    {{ $row['title'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 text-slate-600 whitespace-nowrap">
                                    {{ $row['country'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $sevClass }}">
                                        {{ $sev }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-right font-semibold text-[#221D1B] mp-tabular whitespace-nowrap">
                                    {{ $currency->format((float) ($row['financial_impact_usd'] ?? 0)) }}
                                </td>
                                <td class="px-5 py-3.5 text-slate-700 whitespace-nowrap">
                                    {{ $row['owner'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap mp-tabular {{ $overdue && $status !== 'Closed' ? 'text-rose-700 font-semibold' : 'text-slate-600' }}">
                                    {{ $row['due_date'] ?? '' }}
                                    @if ($overdue && $status !== 'Closed')
                                        <span class="ml-1 text-[10px] uppercase font-bold text-rose-600">Overdue</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $statusClass }}">
                                        {{ $status }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No audit findings match the selected filters.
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

            const payload = @json($findings['chart_payload']);
            const rate = {{ (float) $currencyMeta['rate'] }};
            const symbol = @json($currencyMeta['symbol']);

            const domainCtx = document.getElementById('findingsDomainChart');
            if (domainCtx && payload.domainLabels.length > 0) {
                new window.Chart(domainCtx, {
                    type: 'bar',
                    data: {
                        labels: payload.domainLabels,
                        datasets: [{
                            label: 'Financial Impact',
                            data: payload.domainImpacts.map(v => Number((v * rate).toFixed(2))),
                            backgroundColor: '#B92622',
                            borderRadius: 6,
                            maxBarThickness: 38,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => `${symbol}${Number(ctx.raw).toLocaleString()}`,
                                },
                            },
                        },
                        scales: {
                            y: {
                                grid: { color: '#F1F5F9' },
                                ticks: {
                                    callback: (val) => `${symbol}${Number(val).toLocaleString()}`,
                                    font: { size: 11 },
                                },
                            },
                            x: {
                                grid: { display: false },
                                ticks: { font: { size: 11 } },
                            },
                        },
                    },
                });
            }

            const sevCtx = document.getElementById('findingsSeverityChart');
            if (sevCtx) {
                new window.Chart(sevCtx, {
                    type: 'doughnut',
                    data: {
                        labels: payload.severityLabels,
                        datasets: [{
                            data: payload.severityCounts,
                            backgroundColor: ['#E11D48', '#D97706', '#B92622'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '66%',
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { boxWidth: 10, padding: 14, font: { size: 12 } },
                            },
                        },
                    },
                });
            }
        });
    </script>
@endpush
