@extends('layouts.app')

@section('title', 'Tamper-Evident Audit Trail')

@section('content')
    <div class="space-y-6" x-data="{ search: '', category: 'all', expandedId: null }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                Tamper-Evident Audit Trail
            </h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Maintains a cryptographically hash-chained record of every login, export, PII toggle, remediation update, and AI query for full auditability and Chronicle export.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center px-3 py-1.5 rounded-xl text-xs font-semibold border {{ $integrity['valid'] ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200' }}">
                    {{ $integrity['valid'] ? "SHA-256 Chain Verified ({$integrity['checked_count']})" : "Integrity Mismatch #{$integrity['broken_event_id']}" }}
                </span>
                <a href="{{ route('audit.trail.export') }}"
                   class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export Chronicle NDJSON
                </a>
            </div>
        </div>

        @include('audit.remediation.partials.tabs')

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Total Logged Events</div>
                <div class="mt-2 text-2xl font-bold mp-tabular">{{ number_format($counts['total']) }}</div>
            </div>
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Auth / Logins</div>
                <div class="mt-2 text-2xl font-bold text-[#221D1B] mp-tabular">{{ number_format($counts['login']) }}</div>
            </div>
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Data Exports</div>
                <div class="mt-2 text-2xl font-bold text-[#221D1B] mp-tabular">{{ number_format($counts['export']) }}</div>
            </div>
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Gemini AI Queries</div>
                <div class="mt-2 text-2xl font-bold text-[#B92622] mp-tabular">{{ number_format($counts['ai_query']) }}</div>
            </div>
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Remediation / RBAC</div>
                <div class="mt-2 text-2xl font-bold text-[#221D1B] mp-tabular">{{ number_format($counts['remediation']) }}</div>
            </div>
        </section>

        {{-- Searchable Trail Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-1.5 bg-slate-100 p-1 rounded-xl">
                    @foreach (['all' => 'All Events', 'LOGIN' => 'Logins', 'EXPORT' => 'Exports', 'AI_QUERY' => 'AI SQL', 'REMEDIATION' => 'Remediation', 'GOVERNANCE' => 'Governance'] as $key => $label)
                        <button type="button"
                                @click="category = '{{ $key }}'"
                                :class="category === '{{ $key }}' ? 'bg-white text-[#221D1B] shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                class="px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>

                <input type="text"
                       x-model="search"
                       placeholder="Search user, action, IP, SQL, or hash..."
                       class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3.5 py-1.5 text-xs text-slate-900 focus:border-[#B92622] focus:outline-none w-full xl:w-80">
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Timestamp (UTC)</th>
                            <th class="px-5 py-3.5">User &amp; Role</th>
                            <th class="px-5 py-3.5">Category</th>
                            <th class="px-5 py-3.5">Action / Target</th>
                            <th class="px-5 py-3.5">IP Address</th>
                            <th class="px-5 py-3.5">Hash Prefix</th>
                            <th class="px-5 py-3.5 text-right">Chronicle JSON</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($events as $event)
                            @php
                                $maskedEmail = $pii->maskEmail((string) ($event->user_email ?? ''));
                                $searchKey = strtolower(($event->user_name ?? '').' '.$maskedEmail.' '.$event->category.' '.$event->action.' '.($event->target_resource ?? '').' '.($event->ip_address ?? '').' '.($event->sql_query ?? '').' '.$event->event_hash);
                            @endphp
                            <tr x-show="(category === 'all' || category === @js($event->category)) && (@js($searchKey).includes(search.toLowerCase()))"
                                data-inspect-type="audit_trail"
                                data-inspect-id="{{ $event->id }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap font-mono text-xs text-slate-600 mp-tabular">
                                    {{ $event->occurred_at?->format('Y-m-d H:i:s') }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-semibold text-[#221D1B] text-xs">{{ $event->user_name }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $maskedEmail }} ({{ strtoupper((string) $event->user_role) }})</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $event->category === 'AI_QUERY' ? 'bg-[#FFF2F1] text-[#B92622] border border-[#F3D5D2]' : ($event->category === 'EXPORT' ? 'bg-amber-50 text-amber-800 border border-amber-200' : ($event->category === 'REMEDIATION' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-700')) }}">
                                        {{ $event->category }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <div class="font-semibold text-slate-800 text-xs">{{ $event->action }}</div>
                                    <div class="text-[11px] text-slate-500 font-mono truncate max-w-xs">{{ $event->target_resource }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap font-mono text-xs text-slate-600">
                                    {{ $event->ip_address }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap font-mono text-[11px] text-slate-500">
                                    {{ substr($event->event_hash, 0, 12) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                    <button type="button"
                                            @click="expandedId = expandedId === {{ $event->id }} ? null : {{ $event->id }}"
                                            class="px-2.5 py-1 rounded-lg bg-[#F7F7F7] hover:bg-[#B92622] text-[#B92622] hover:text-white text-xs font-semibold transition-colors cursor-pointer">
                                        <span x-text="expandedId === {{ $event->id }} ? 'Hide' : 'Inspect'"></span>
                                    </button>
                                </td>
                            </tr>
                            <tr x-show="expandedId === {{ $event->id }}" x-cloak class="bg-[#221D1B] text-slate-100">
                                <td colspan="7" class="px-6 py-4 space-y-3">
                                    @if ($event->sql_query)
                                        <div>
                                            <div class="text-[10px] font-semibold uppercase tracking-wider text-[#F4DFD9] mb-1">Executed SQL</div>
                                            <pre class="font-mono text-xs text-[#F9E8E4] overflow-x-auto bg-[#1E1312] p-3 rounded-lg">{{ $event->sql_query }}</pre>
                                        </div>
                                    @endif
                                    <div>
                                        <div class="text-[10px] font-semibold uppercase tracking-wider text-[#F4DFD9] mb-1">Chronicle UDM JSON Payload (SHA-256: {{ $event->event_hash }})</div>
                                        <pre class="font-mono text-[11px] text-slate-200 overflow-x-auto bg-[#1E1312] p-3 rounded-lg">{{ json_encode($event->chronicle_payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-10 text-center text-sm text-slate-500">
                                    No audit trail events recorded yet. Sign in, export a CSV, or run an Audit AI query to generate immutable Chronicle entries.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
