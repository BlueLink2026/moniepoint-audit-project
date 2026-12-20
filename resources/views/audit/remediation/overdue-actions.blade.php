@extends('layouts.app')

@section('title', 'Overdue Actions')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
        $canEdit = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">Overdue Actions</h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Isolates audit findings and corrective actions that have passed their remediation due dates so leadership can enforce accountability and escalation.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('audit.findings.export', ['mode' => 'overdue'] + request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('List all overdue audit remediation actions in audit_findings_register grouped by owner and severity.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        @include('audit.remediation.partials.tabs')

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Overdue Actions</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">{{ number_format($kpis['total_count']) }}</div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">Max aging: {{ number_format($kpis['max_days_overdue']) }} days past due</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Overdue Impact at Risk</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ $currency->format($kpis['total_impact_usd'], null, true) }}</div>
                <div class="mt-2 text-xs text-slate-500">Unresolved exposure past SLA</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Critical Overdue</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['critical_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Immediate escalation required</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Most Overdue Owner</div>
                <div class="mt-3 text-xl font-bold text-[#221D1B] truncate">{{ $kpis['top_owner'] }}</div>
                <div class="mt-2 text-xs text-slate-500">Follow-up owner</div>
            </div>
        </section>

        {{-- Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('audit.overdue-actions') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Search finding or owner..." class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">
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
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold cursor-pointer">Apply</button>
                    <a href="{{ route('audit.overdue-actions') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Finding ID</th>
                            <th class="px-5 py-3.5">Domain</th>
                            <th class="px-5 py-3.5">Action Item</th>
                            <th class="px-5 py-3.5">Owner</th>
                            <th class="px-5 py-3.5">Due Date</th>
                            <th class="px-5 py-3.5 text-right">Days Overdue</th>
                            <th class="px-5 py-3.5 text-right">Impact</th>
                            <th class="px-5 py-3.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php $status = (string) ($row['status'] ?? 'In Remediation'); @endphp
                            <tr data-inspect-type="finding"
                                data-inspect-id="{{ $row['finding_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-rose-50/50 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['finding_id'] ?? '' }}</td>
                                <td class="px-5 py-3 font-medium text-[#B92622] whitespace-nowrap">{{ $row['domain'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-800 font-medium max-w-sm">{{ $row['title'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap">{{ $row['owner'] ?? '' }}</td>
                                <td class="px-5 py-3 text-rose-700 font-semibold mp-tabular whitespace-nowrap">{{ $row['due_date'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right font-bold text-rose-700 mp-tabular">{{ (int) ($row['days_overdue'] ?? 0) }}d</td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format((float) ($row['financial_impact_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    @if ($canEdit && ! empty($row['finding_id']))
                                        <form method="POST" action="{{ route('audit.findings.status', $row['finding_id']) }}">
                                            @csrf
                                            @method('PATCH')
                                            <select name="status" onchange="this.form.submit()" class="rounded-lg border border-rose-200 bg-rose-50 text-rose-700 px-2 py-1 text-[11px] font-semibold focus:outline-none cursor-pointer">
                                                @foreach ($options['statuses'] as $st)
                                                    <option value="{{ $st }}" @selected($status === $st)>{{ $st }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border bg-rose-50 text-rose-700 border-rose-200">{{ $status }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-sm text-slate-500">No overdue remediation actions found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
