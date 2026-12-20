@extends('layouts.app')

@section('title', $pageTitle)

@section('content')
    @php
        $currency = $auditContext['currency'];
        $piiMasked = $auditContext['piiMasked'];
        $user = auth()->user();
    @endphp

    <div class="space-y-6">
        {{-- Page Header --}}
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <div class="text-xs font-semibold uppercase tracking-wider text-[#B92622]">
                    {{ $sectionLabel }}
                </div>
                <h1 class="mt-1 text-2xl sm:text-3xl font-bold tracking-tight text-[#221D1B]">
                    {{ $pageTitle }}
                </h1>
                <p class="mt-1 text-sm text-slate-600 max-w-3xl">
                    {{ $pageDescription }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <span class="inline-flex items-center px-3 py-1.5 rounded-xl bg-white border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs">
                    {{ $prdReference }}
                </span>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Summarize key audit anomalies for {{ $pageTitle }}')"
                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                    <span>Query with Audit AI</span>
                    <svg class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M3 10a.75.75 0 01.75-.75h10.638L10.23 5.29a.75.75 0 111.04-1.08l5.5 5.25a.75.75 0 010 1.08l-5.5 5.25a.75.75 0 11-1.04-1.08l4.158-3.96H3.75A.75.75 0 013 10z" clip-rule="evenodd" />
                    </svg>
                </button>
            </div>
        </div>

        {{-- Executive Shell Summary Row --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            {{-- Dark Navy Primary Context Card --}}
            <div class="rounded-2xl bg-[#2B1919] text-white p-6 shadow-sm border border-[#492322] flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Workspace Route Active</span>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-white/10 text-white border border-white/15">
                            Milestone {{ $targetMilestone }} Data
                        </span>
                    </div>
                    <h2 class="mt-3 text-xl font-bold tracking-tight text-white">
                        {{ $pageTitle }}
                    </h2>
                    <p class="mt-2 text-xs text-slate-300 leading-relaxed">
                        The navigation shell, RBAC session guard, currency context, and slide-out Audit AI drawer are active on this route. Live BigQuery metrics and charts hydrate in Milestone {{ $targetMilestone }}.
                    </p>
                </div>

                <div class="mt-6 pt-4 border-t border-white/10 flex items-center justify-between">
                    <span class="text-xs text-slate-300">Currency Display</span>
                    <span class="text-sm font-bold text-white mp-tabular">{{ $currency['code'] }} ({{ $currency['symbol'] }})</span>
                </div>
            </div>

            {{-- BigQuery Data Source Card --}}
            <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col justify-between">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Primary Data Source</div>
                    <div class="mt-2.5 font-mono text-xs text-[#221D1B] bg-slate-50 border border-slate-200/80 rounded-xl px-3.5 py-2.5 break-all">
                        {{ $datasetTable }}
                    </div>
                    <p class="mt-3 text-xs text-slate-500 leading-relaxed">
                        Data engine status is currently <strong class="text-slate-700">{{ $auditContext['dataStatusLabel'] }}</strong>. Once BigQuery tables and PRD seeders are wired in Milestone 2, all metrics automatically convert from USD base into {{ $currency['code'] }}.
                    </p>
                </div>

                <div class="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between text-xs">
                    <span class="text-slate-500">Seeded Records Ready</span>
                    <span class="font-mono font-semibold text-[#B92622] mp-tabular">
                        @if ($tableStats)
                            {{ number_format($tableStats['local_rows']) }} rows ({{ $tableStats['bigquery_exists'] ? 'BigQuery Live' : 'Local Mirror' }})
                        @else
                            App Ledger Ready
                        @endif
                    </span>
                </div>
            </div>

            {{-- Active Access & Privacy Governance Card --}}
            <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col justify-between">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wider text-slate-400">Session Governance</div>
                    <dl class="mt-3 space-y-2.5 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Signed-in Role</dt>
                            <dd>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold border {{ $user->role->badgeClasses() }}">
                                    {{ $user->role->label() }}
                                </span>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">PII Masking</dt>
                            <dd class="font-semibold {{ $piiMasked ? 'text-emerald-700' : 'text-amber-700' }}">
                                {{ $piiMasked ? 'Masked (Protected)' : 'Visible (Audit Mode)' }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-slate-500">Sample Masked ID</dt>
                            <dd class="font-mono text-xs text-slate-700">
                                {{ $piiMasked ? 'CUS-****-8941' : 'CUS-9024-8941' }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between text-xs">
                    <span class="text-slate-500">Remediation Write Access</span>
                    <span class="font-semibold text-slate-800">{{ $user->role->canEditRemediation() ? 'Enabled' : 'Read-Only' }}</span>
                </div>
            </div>
        </div>

        {{-- Scheduled Module Deliverables Card --}}
        <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-slate-100">
                <div>
                    <h3 class="text-base font-bold text-[#221D1B]">Planned Analytics &amp; Controls for This View</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Modules scheduled for full hydration after Milestone 1 shell sign-off.</p>
                </div>
                @if ($user->isAdmin())
                    <a href="{{ route('audit.users') }}" class="text-xs font-semibold text-[#B92622] hover:text-[#971E18]">
                        Manage RBAC Users &rarr;
                    </a>
                @endif
            </div>

            <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach ($capabilities as $capability)
                    <div class="rounded-xl bg-[#F7F7F7] border border-slate-200/70 p-4">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-[#B92622]">Control Module {{ $loop->iteration }}</div>
                        <p class="mt-1.5 text-sm font-medium text-slate-800 leading-relaxed">{{ $capability }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection
