@extends('layouts.app')

@section('title', 'Control Health')

@section('content')
    @php
        $kpis = $health['kpis'];
        $filters = $health['filters'];
        $options = $health['options'];
        $rows = $health['rows'];
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Control Health
                </h1>
                <div class="inline-flex items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('overview.exposure') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Exposure</a>
                    <a href="{{ route('overview.critical-findings') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Critical Findings</a>
                    <a href="{{ route('overview.control-health') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Control Health</a>
                    <a href="{{ route('overview.trends') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Trends</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Tracks overall internal control effectiveness across every audit domain, displaying pass rates, active exception volumes, and areas requiring urgent strengthening.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('overview.control-health.export', request()->query()) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    <span>Export CSV</span>
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Analyze failing continuous audit controls in audit_control_scripts and prioritize remediation by exception volume.')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    <span>AI Brief</span>
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Active Automated Controls</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ number_format($kpis['active_controls']) }} / {{ number_format($kpis['total_controls']) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">
                    {{ number_format($kpis['fail_count']) }} fail | {{ number_format($kpis['warning_count']) }} warning | {{ number_format($kpis['pass_count']) }} pass
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Exceptions Detected</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">Live Rules</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['total_exceptions']) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Flagged across active audit controls</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Avg Channel Uptime</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-[#FFF2F1] text-[#B92622] border border-[#F3D5D2]">99.90% Target</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['avg_uptime_pct'], 2) }}%
                </div>
                <div class="mt-2 text-xs text-slate-500">Across monitored payment channels</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Statutory Compliance</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">24 Months</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['ratio_compliance_pct'], 1) }}%
                </div>
                <div class="mt-2 text-xs text-slate-500">Months within CAR, Liquidity &amp; NPL limits</div>
            </div>
        </section>

        {{-- Charts Row --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-8 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Exceptions Flagged by Domain</h2>
                    <span class="text-xs text-slate-400">Automated Control Library</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="controlDomainChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-4 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Execution Cadence</h2>
                    <span class="text-xs text-slate-500">Automated schedule</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="controlCadenceChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter Bar + Automated Controls Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('overview.control-health') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search control ID, name, owner..."
                       class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

                <select name="domain" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Domains</option>
                    @foreach ($options['domains'] as $dom)
                        <option value="{{ $dom }}" @selected($filters['domain'] === $dom)>{{ $dom }}</option>
                    @endforeach
                </select>

                <select name="status" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Outcomes</option>
                    @foreach ($options['statuses'] as $st)
                        <option value="{{ $st }}" @selected($filters['status'] === $st)>{{ $st }}</option>
                    @endforeach
                </select>

                <select name="cadence" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Schedules</option>
                    @foreach ($options['cadences'] as $cad)
                        <option value="{{ $cad }}" @selected($filters['cadence'] === $cad)>{{ $cad }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                        Apply
                    </button>
                    <a href="{{ route('overview.control-health') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Control ID</th>
                            <th class="px-5 py-3.5">Control Rule</th>
                            <th class="px-5 py-3.5">Domain</th>
                            <th class="px-5 py-3.5">Cadence</th>
                            <th class="px-5 py-3.5">Severity</th>
                            <th class="px-5 py-3.5 text-right">Exceptions</th>
                            <th class="px-5 py-3.5">Outcome</th>
                            <th class="px-5 py-3.5">Owner</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $status = (string) ($row['last_status'] ?? 'Fail');
                                $sev = (string) ($row['severity'] ?? 'High');
                                $statusClass = match ($status) {
                                    'Pass' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Warning' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-rose-50 text-rose-700 border-rose-200',
                                };
                                $sevClass = match ($sev) {
                                    'Critical' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'High' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                };
                            @endphp
                            <tr data-inspect-type="control_script"
                                data-inspect-id="{{ $row['script_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 font-mono font-semibold text-[#221D1B] whitespace-nowrap">
                                    {{ $row['script_id'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="font-semibold text-[#221D1B]">{{ $row['name'] ?? '' }}</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">{{ $row['threshold_description'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 font-medium text-[#B92622] whitespace-nowrap">
                                    {{ $row['domain'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 text-slate-600 whitespace-nowrap">
                                    {{ $row['schedule_cadence'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $sevClass }}">
                                        {{ $sev }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-right font-bold text-[#221D1B] mp-tabular whitespace-nowrap">
                                    {{ number_format((int) ($row['last_exception_count'] ?? 0)) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $statusClass }}">
                                        {{ $status }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 text-slate-700 whitespace-nowrap">
                                    {{ $row['owner'] ?? '' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No automated controls match the selected filters.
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

            const payload = @json($health['chart_payload']);

            const domCtx = document.getElementById('controlDomainChart');
            if (domCtx && payload.domainLabels.length > 0) {
                new window.Chart(domCtx, {
                    type: 'bar',
                    data: {
                        labels: payload.domainLabels,
                        datasets: [{
                            label: 'Flagged Exceptions',
                            data: payload.domainExceptions,
                            backgroundColor: '#B92622',
                            borderRadius: 6,
                            maxBarThickness: 40,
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

            const cadCtx = document.getElementById('controlCadenceChart');
            if (cadCtx && payload.cadenceLabels.length > 0) {
                new window.Chart(cadCtx, {
                    type: 'doughnut',
                    data: {
                        labels: payload.cadenceLabels,
                        datasets: [{
                            data: payload.cadenceCounts,
                            backgroundColor: ['#2B1919', '#B92622', '#B92622', '#E58A84'],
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
