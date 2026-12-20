@extends('layouts.app')

@section('title', 'Open Findings')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
        $currencyMeta = $auditContext['currency'];
        $canEdit = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">Open Findings</h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Central register of active internal audit findings across all domains, displaying severity, financial impact, responsible owners, and live remediation progress.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('audit.findings.export', ['mode' => 'open'] + request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Summarize open audit findings by domain and owner from audit_findings_register and flag top financial risks.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        @include('audit.remediation.partials.tabs')

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Open Financial Exposure</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_impact_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['total_count']) }} active findings</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Critical Open</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ number_format($kpis['critical_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Executive priority items</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pending Verification</div>
                <div class="mt-3 text-3xl font-bold text-[#B92622] mp-tabular">{{ number_format($kpis['pending_verification']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Evidence submitted for sign-off</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Top Remediation Owner</div>
                <div class="mt-3 text-xl font-bold text-[#221D1B] truncate">{{ $kpis['top_owner'] }}</div>
                <div class="mt-2 text-xs text-slate-500">Highest open caseload</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Open Findings by Domain</h2>
                    <span class="text-xs text-slate-400">Audit Findings Register</span>
                </div>
                <div class="mt-4 h-60">
                    <canvas id="openFindingsDomainChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Workflow Stage Mix</h2>
                    <span class="text-xs text-slate-500 mp-tabular">{{ number_format($kpis['total_count']) }} open</span>
                </div>
                <div class="mt-4 h-60 flex items-center justify-center">
                    <canvas id="openFindingsStatusChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('audit.open-findings') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search ID, title, owner..."
                       class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

                <select name="domain" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Domains</option>
                    @foreach ($options['domains'] as $d)
                        <option value="{{ $d }}" @selected($filters['domain'] === $d)>{{ $d }}</option>
                    @endforeach
                </select>

                <select name="severity" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Severities</option>
                    @foreach ($options['severities'] as $s)
                        <option value="{{ $s }}" @selected($filters['severity'] === $s)>{{ $s }}</option>
                    @endforeach
                </select>

                <select name="owner" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Owners</option>
                    @foreach ($options['owners'] as $o)
                        <option value="{{ $o }}" @selected($filters['owner'] === $o)>{{ $o }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">Apply</button>
                    <a href="{{ route('audit.open-findings') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Finding ID</th>
                            <th class="px-5 py-3.5">Domain</th>
                            <th class="px-5 py-3.5">Finding</th>
                            <th class="px-5 py-3.5">Severity</th>
                            <th class="px-5 py-3.5 text-right">Impact</th>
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
                                $sevClass = match ($sev) {
                                    'Critical' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'High' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                };
                                $statusClass = match ($status) {
                                    'Pending Verification' => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                    'In Remediation' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-slate-100 text-slate-700 border-slate-200',
                                };
                            @endphp
                            <tr data-inspect-type="finding"
                                data-inspect-id="{{ $row['finding_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['finding_id'] ?? '' }}</td>
                                <td class="px-5 py-3 font-medium text-[#B92622] whitespace-nowrap">{{ $row['domain'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-800 font-medium max-w-sm">{{ $row['title'] ?? '' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $sevClass }}">{{ $sev }}</span>
                                </td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format((float) ($row['financial_impact_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap">{{ $row['owner'] ?? '' }}</td>
                                <td class="px-5 py-3 mp-tabular whitespace-nowrap {{ ((int) ($row['days_overdue'] ?? 0)) > 0 ? 'text-rose-700 font-semibold' : 'text-slate-600' }}">
                                    {{ $row['due_date'] ?? '' }}
                                </td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    @if ($canEdit && ! empty($row['finding_id']))
                                        <form method="POST" action="{{ route('audit.findings.status', $row['finding_id']) }}">
                                            @csrf
                                            @method('PATCH')
                                            <select name="status" onchange="this.form.submit()" class="rounded-lg border px-2 py-1 text-[11px] font-semibold focus:outline-none cursor-pointer {{ $statusClass }}">
                                                @foreach ($options['statuses'] as $st)
                                                    <option value="{{ $st }}" @selected($status === $st)>{{ $st }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $statusClass }}">{{ $status }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-sm text-slate-500">No open findings match the selected filters.</td>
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

            const dCtx = document.getElementById('openFindingsDomainChart');
            if (dCtx && charts.domain_labels.length > 0) {
                new window.Chart(dCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.domain_labels,
                        datasets: [{ label: 'Open Findings', data: charts.domain_counts, backgroundColor: '#B92622', borderRadius: 6, maxBarThickness: 38 }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { grid: { color: '#F1F5F9' }, ticks: { font: { size: 11 } } },
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } },
                        },
                    },
                });
            }

            const sCtx = document.getElementById('openFindingsStatusChart');
            if (sCtx && charts.status_labels.length > 0) {
                new window.Chart(sCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.status_labels,
                        datasets: [{ data: charts.status_counts, backgroundColor: ['#64748B', '#D97706', '#B92622'], borderWidth: 0 }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '65%',
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 12, font: { size: 11 } } } },
                    },
                });
            }
        });
    </script>
@endpush
