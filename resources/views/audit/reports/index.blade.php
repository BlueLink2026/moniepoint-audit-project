@extends('layouts.app')

@section('title', 'Scheduled Reports')

@section('content')
    @php
        $canManage = auth()->user()?->role?->canEditRemediation() ?? false;
        $activeCount = $reports->where('is_active', true)->count();
        $totalRecipients = $reports->sum(fn ($r) => count((array) $r->recipients));
    @endphp

    <div class="space-y-6" x-data="{ showCreateModal: false, frequency: 'daily' }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                BigQuery Scheduled Reports
            </h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Configures automated daily or weekly audit extracts delivered by email as CSV attachments with configurable currency formatting and PII masking.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="px-3 py-1.5 rounded-xl bg-white border border-slate-200 text-xs font-semibold text-slate-700">
                    Mailer: {{ strtoupper($mailerDriver) }}
                </span>
                @if ($canManage)
                    <button type="button"
                            @click="showCreateModal = true"
                            class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                        + New Schedule
                    </button>
                @endif
            </div>
        </div>

        {{-- Summary KPIs --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Active Schedules</div>
                <div class="mt-3 text-3xl font-bold mp-tabular">{{ $activeCount }} / {{ $reports->count() }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Recipients</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ $totalRecipients }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">PII Masked</div>
                <div class="mt-3 text-3xl font-bold text-emerald-700 mp-tabular">{{ $reports->where('mask_pii', true)->count() }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">CLI Command</div>
                <div class="mt-3 font-mono text-xs font-semibold text-[#B92622] bg-[#F7F7F7] rounded-lg px-2.5 py-1.5 border border-slate-200/80">
                    audit:run-scheduled-reports
                </div>
            </div>
        </section>

        {{-- Scheduled Reports Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B]">Report Schedules</h2>
            </div>

            @if ($reports->isEmpty())
                <x-empty-state
                    title="No scheduled reports configured"
                    description="Create a Daily or Weekly BigQuery audit digest to automate evidence delivery to stakeholders."
                />
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                        <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="px-5 py-3.5">Report Name &amp; Source View</th>
                                <th class="px-5 py-3.5">Cadence</th>
                                <th class="px-5 py-3.5">Recipients</th>
                                <th class="px-5 py-3.5">Format &amp; Privacy</th>
                                <th class="px-5 py-3.5">Last Run</th>
                                <th class="px-5 py-3.5">Status</th>
                                @if ($canManage)
                                    <th class="px-5 py-3.5 text-right">Actions</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @foreach ($reports as $report)
                                <tr class="hover:bg-slate-50/80 transition-colors">
                                    <td class="px-5 py-4">
                                        <div class="font-semibold text-[#221D1B]">{{ $report->name }}</div>
                                        <div class="font-mono text-[11px] text-[#B92622] mt-0.5">{{ $report->target_view }}</div>
                                    </td>
                                    <td class="px-5 py-4 whitespace-nowrap text-xs text-slate-700 font-medium">
                                        {{ $report->scheduleSummary() }}
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex flex-wrap gap-1 max-w-xs">
                                            @foreach ((array) $report->recipients as $email)
                                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[11px] font-medium">
                                                    {{ $email }}
                                                </span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 whitespace-nowrap">
                                        <div class="text-xs font-semibold text-slate-800">{{ $report->currency }} CSV</div>
                                        <div class="text-[11px] {{ $report->mask_pii ? 'text-emerald-700' : 'text-amber-700' }} font-medium">
                                            {{ $report->mask_pii ? 'PII Masked' : 'PII Unmasked' }}
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 whitespace-nowrap text-xs text-slate-600 mp-tabular">
                                        @if ($report->last_run_at)
                                            <div class="font-medium text-slate-800">{{ $report->last_run_status }}</div>
                                            <div class="text-[11px] text-slate-400">{{ $report->last_run_at->diffForHumans() }} ({{ $report->last_row_count }} rows)</div>
                                        @else
                                            <span class="text-slate-400">Not run yet</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 whitespace-nowrap">
                                        <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $report->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                                            {{ $report->is_active ? 'Active' : 'Paused' }}
                                        </span>
                                    </td>
                                    @if ($canManage)
                                        <td class="px-5 py-4 whitespace-nowrap text-right">
                                            <div class="inline-flex items-center gap-1.5">
                                                <form method="POST" action="{{ route('audit.reports.run-now', $report) }}">
                                                    @csrf
                                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-[#B92622] hover:bg-[#971E18] text-white text-[11px] font-semibold transition-colors cursor-pointer">
                                                        Run &amp; Send Now
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('audit.reports.toggle', $report) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold transition-colors cursor-pointer">
                                                        {{ $report->is_active ? 'Pause' : 'Resume' }}
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('audit.reports.destroy', $report) }}" onsubmit="return confirm('Delete this scheduled report?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 text-[11px] font-semibold transition-colors cursor-pointer">
                                                        Delete
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Create Schedule Modal --}}
        @if ($canManage)
            <div x-show="showCreateModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#221D1B]/45 backdrop-blur-[1px]">
                <div @click.outside="showCreateModal = false" class="w-full max-w-lg rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden">
                    <div class="bg-[#221D1B] text-white px-6 py-4 flex items-center justify-between">
                        <h2 class="text-base font-bold">New Scheduled Audit Report</h2>
                        <button type="button" @click="showCreateModal = false" class="text-slate-300 hover:text-white cursor-pointer">&times;</button>
                    </div>
                    <form method="POST" action="{{ route('audit.reports.store') }}" class="p-6 space-y-4">
                        @csrf
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Report Title</label>
                            <input type="text" name="name" required placeholder="e.g. Daily Fraud & Structuring Executive Brief" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm focus:border-[#B92622] focus:outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Target BigQuery Table / View</label>
                            <select name="target_view" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                @foreach ($schemaCatalog as $table => $meta)
                                    <option value="{{ $table }}">{{ $table }} ({{ $meta['prd'] }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Frequency</label>
                                <select name="frequency" x-model="frequency" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                    <option value="daily">Daily</option>
                                    <option value="weekly">Weekly</option>
                                </select>
                            </div>
                            <div x-show="frequency === 'weekly'">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Day of Week</label>
                                <select name="day_of_week" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                    @foreach ($daysOfWeek as $day)
                                        <option value="{{ $day }}">{{ $day }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Time (UTC)</label>
                                <input type="time" name="schedule_time" value="08:00" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Recipient Emails (comma or newline separated)</label>
                            <textarea name="recipients_raw" rows="2" required placeholder="audit.committee@RedHotDealz.audit, treasury@RedHotDealz.audit" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm focus:border-[#B92622] focus:outline-none"></textarea>
                        </div>

                        <div class="grid grid-cols-2 gap-3 items-center">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Display Currency</label>
                                <select name="currency" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                    @foreach ($currencies as $cur)
                                        <option value="{{ $cur }}">{{ $cur }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 mt-5 cursor-pointer">
                                <input type="checkbox" name="mask_pii" value="1" checked class="rounded border-slate-300 text-[#B92622]">
                                <span>Enforce PII Masking in CSV</span>
                            </label>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="showCreateModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 cursor-pointer">Cancel</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold cursor-pointer">Save Schedule</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection
