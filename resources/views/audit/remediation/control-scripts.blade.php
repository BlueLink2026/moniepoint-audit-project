@extends('layouts.app')

@section('title', 'Control Scripts')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
    @endphp

    <div class="space-y-6"
         x-data="{
            runningId: null,
            result: null,
            errorMsg: null,
            expandedSql: null,
            async runScript(scriptId, url) {
                this.runningId = scriptId;
                this.errorMsg = null;
                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            'Accept': 'application/json',
                        },
                    });
                    const payload = await res.json();
                    if (!res.ok || !payload.ok) {
                        this.errorMsg = payload.message || 'BigQuery execution failed.';
                        this.result = null;
                    } else {
                        this.result = payload;
                    }
                } catch (e) {
                    this.errorMsg = 'Network error while executing control script.';
                } finally {
                    this.runningId = null;
                }
            }
         }">

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">Control Scripts (Automated Audit Tests)</h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Houses standardized read-only automated audit tests that auditors can run on demand against live warehouse data to verify control health and exception counts.</p>
            </div>
            <button type="button"
                    @click="$store.auditShell.openAiDrawer('Write a new read-only automated audit test to detect unusual cross-border settlement patterns.')"
                    class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                Draft Audit Test with AI
            </button>
        </div>

        @include('audit.remediation.partials.tabs')

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Active Audit Tests</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">{{ number_format($kpis['active_scripts']) }}</div>
                <div class="mt-2 text-xs text-slate-300">Read-only verification enforced</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Failing Rules</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ number_format($kpis['failing_scripts']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Threshold breaches active</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Warning Rules</div>
                <div class="mt-3 text-3xl font-bold text-amber-700 mp-tabular">{{ number_format($kpis['warning_scripts']) }}</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">{{ number_format($kpis['passing_scripts']) }} passing</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Exceptions</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['total_exceptions']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Latest automated run totals</div>
            </div>
        </section>

        {{-- Live Execution Result Panel --}}
        <template x-if="errorMsg">
            <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4 text-xs text-rose-800 flex items-center justify-between">
                <span class="font-semibold" x-text="errorMsg"></span>
                <button type="button" @click="errorMsg = null" class="text-rose-700 font-bold cursor-pointer">Dismiss</button>
            </div>
        </template>

        <template x-if="result">
            <section class="rounded-2xl bg-white shadow-sm border border-[#B92622]/30 overflow-hidden">
                <div class="px-6 py-4 bg-[#2B1919] text-white flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <span class="font-mono text-xs text-[#F4DFD9]" x-text="result.script_id"></span>
                        <span class="mx-2 text-white/30">|</span>
                        <span class="text-sm font-bold" x-text="result.name"></span>
                    </div>
                    <div class="flex items-center gap-3 text-xs">
                        <span class="px-2.5 py-1 rounded-lg bg-white/10 font-mono" x-text="`${result.row_count} rows (${result.elapsed_ms} ms)`"></span>
                        <span class="px-2.5 py-1 rounded-lg bg-emerald-500/20 text-emerald-200 uppercase font-semibold" x-text="result.source"></span>
                        <button type="button" @click="result = null" class="text-[#F4DFD9] hover:text-white font-semibold cursor-pointer">Close</button>
                    </div>
                </div>
                <div class="px-6 py-3 bg-slate-900 text-[#F4DFD9] font-mono text-[11px] overflow-x-auto" x-text="result.sql"></div>
                <div class="overflow-x-auto max-h-80">
                    <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                        <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <template x-for="col in result.columns" :key="col">
                                    <th class="px-4 py-2.5 whitespace-nowrap" x-text="col"></th>
                                </template>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            <template x-for="(row, rIdx) in result.rows" :key="rIdx">
                                <tr class="hover:bg-slate-50">
                                    <template x-for="col in result.columns" :key="col">
                                        <td class="px-4 py-2.5 font-mono text-slate-700 whitespace-nowrap" x-text="row[col]"></td>
                                    </template>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>

        {{-- Scripts Library --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('audit.control-scripts') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-4 gap-3">
                <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Search script ID, rule..." class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <select name="domain" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Domains</option>
                    @foreach ($options['domains'] as $d)
                        <option value="{{ $d }}" @selected($filters['domain'] === $d)>{{ $d }}</option>
                    @endforeach
                </select>
                <select name="status" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Outcomes</option>
                    @foreach ($options['statuses'] as $st)
                        <option value="{{ $st }}" @selected($filters['status'] === $st)>{{ $st }}</option>
                    @endforeach
                </select>
                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold cursor-pointer">Apply</button>
                    <a href="{{ route('audit.control-scripts') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
                </div>
            </form>

            <div class="divide-y divide-slate-100">
                @forelse ($rows as $row)
                    @php
                        $id = (string) ($row['script_id'] ?? '');
                        $status = (string) ($row['last_status'] ?? 'Fail');
                        $statusClass = match ($status) {
                            'Pass' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            'Warning' => 'bg-amber-50 text-amber-800 border-amber-200',
                            default => 'bg-rose-50 text-rose-700 border-rose-200',
                        };
                    @endphp
                    <div data-inspect-type="control_script"
                         data-inspect-id="{{ $id }}"
                         class="p-5 cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-bold text-[#221D1B]">{{ $id }}</span>
                                    <span class="text-xs font-semibold text-[#B92622]">{{ $row['domain'] ?? '' }}</span>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600">{{ $row['schedule_cadence'] ?? '' }}</span>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold border {{ $statusClass }}">{{ $status }}</span>
                                </div>
                                <div class="mt-1 text-sm font-bold text-[#221D1B]">{{ $row['name'] ?? '' }}</div>
                                <div class="mt-0.5 text-xs text-slate-500">{{ $row['threshold_description'] ?? '' }}</div>
                            </div>

                            <div class="flex flex-wrap items-center gap-3 shrink-0">
                                <div class="text-right">
                                    <div class="text-sm font-bold text-[#221D1B] mp-tabular">{{ number_format((int) ($row['last_exception_count'] ?? 0)) }} rows</div>
                                    <div class="text-[11px] text-slate-500">{{ $row['owner'] ?? '' }}</div>
                                </div>
                                <button type="button"
                                        @click="expandedSql = expandedSql === @js($id) ? null : @js($id)"
                                        class="px-3 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer">
                                    View Logic
                                </button>
                                <button type="button"
                                        :disabled="runningId === @js($id)"
                                        @click="runScript(@js($id), @js(route('audit.control-scripts.run', $id)))"
                                        class="px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] disabled:opacity-50 text-white text-xs font-semibold cursor-pointer">
                                    <span x-text="runningId === @js($id) ? 'Running...' : 'Run Audit Test'"></span>
                                </button>
                            </div>
                        </div>

                        <div x-show="expandedSql === @js($id)" x-cloak class="mt-3 rounded-xl bg-slate-900 text-[#F4DFD9] p-3.5 font-mono text-[11px] overflow-x-auto">
                            {{ $row['sql_query'] ?? '' }}
                        </div>
                    </div>
                @empty
                    <div class="p-10 text-center text-sm text-slate-500">No control scripts match the selected filters.</div>
                @endforelse
            </div>
        </section>
    </div>
@endsection
