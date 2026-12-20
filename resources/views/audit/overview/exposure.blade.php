@extends('layouts.app')

@section('title', 'Executive Overview')

@section('content')
    @php
        $hero = $overview['hero'];
        $aging = $overview['aging_breakdown'];
        $partners = $overview['top_partners'];
        $priorities = $overview['priorities'];
        $latestRatio = $overview['latest_ratio'];
        $currencyCode = $auditContext['currency']['code'];
    @endphp

    <div class="space-y-6">
        {{-- Page Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Financial Exposure
                </h1>
                <div class="inline-flex items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('overview.exposure') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Exposure</a>
                    <a href="{{ route('overview.critical-findings') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Critical Findings</a>
                    <a href="{{ route('overview.control-health') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Control Health</a>
                    <a href="{{ route('overview.trends') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Trends</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Monitors total enterprise financial exposure across unreconciled settlements, fee undercharging, and flagged fraud alerts so leadership can prioritize immediate control interventions.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('overview.priorities.export') }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    <span>Export CSV</span>
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Summarize top unreconciled breaks, fee leakage, and fraud alerts.')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    <span>AI Brief</span>
                </button>
            </div>
        </div>

        {{-- TOP HERO ROW: Dark Navy Unreconciled + White Fee Leakage + White Fraud Alerts --}}
        <section class="grid grid-cols-1 lg:grid-cols-3 gap-6" aria-label="Primary financial exposure KPIs">
            {{-- 1. Dark Navy Unreconciled Hero KPI Card --}}
            <div class="rounded-2xl bg-[#2B1919] text-white p-6 shadow-sm border border-[#492322] flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">
                            Unreconciled
                        </span>
                        <span class="px-2.5 py-0.5 rounded-lg text-[11px] font-semibold bg-white/10 text-[#F9E8E4] border border-white/15 mp-tabular">
                            {{ number_format($hero['unreconciled_count']) }} items
                        </span>
                    </div>

                    <div class="mt-4 text-3xl sm:text-4xl font-bold tracking-tight text-white mp-tabular">
                        {{ $currency->format($hero['unreconciled_usd'], null, true) }}
                    </div>

                    <p class="mt-2 text-xs text-slate-300 mp-tabular">
                        {{ number_format($hero['aged_14_plus_count']) }} aged 14+ days ({{ $currency->format($hero['aged_14_plus_usd'], null, true) }})
                    </p>
                </div>

                <div class="mt-6 pt-4 border-t border-white/10 flex items-center justify-between gap-3">
                    <a href="{{ route('reconciliation.aging') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-sm font-semibold shadow-sm transition-colors">
                        <span>Review aging</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <span class="text-[11px] font-medium text-slate-300 uppercase tracking-wide">
                        {{ $overview['sources']['reconciliation'] === 'bigquery' ? 'BigQuery Live' : 'Audit Ledger' }}
                    </span>
                </div>
            </div>

            {{-- 2. White Potential Fee Leakage Card --}}
            <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Potential Fee Leakage
                        </span>
                        <span class="px-2.5 py-0.5 rounded-lg text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 mp-tabular">
                            {{ number_format($hero['open_leakage_count']) }} open
                        </span>
                    </div>

                    <div class="mt-4 text-3xl sm:text-4xl font-bold tracking-tight text-[#221D1B] mp-tabular">
                        {{ $currency->format($hero['fee_leakage_usd'], null, true) }}
                    </div>

                    <p class="mt-2 text-xs text-slate-500 mp-tabular">
                        {{ number_format($hero['fee_leakage_count']) }} exceptions | Top: {{ $hero['top_leakage_channel'] }}
                    </p>
                </div>

                <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                    <a href="{{ route('revenue.fee-leakage') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#F7F7F7] hover:bg-[#B92622] text-[#B92622] hover:text-white border border-slate-200 hover:border-[#B92622] text-sm font-semibold transition-colors">
                        <span>Inspect shortfalls</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="{{ route('revenue.cost-to-serve') }}" class="text-xs font-medium text-slate-500 hover:text-[#B92622]">
                        Cost-to-Serve
                    </a>
                </div>
            </div>

            {{-- 3. White Fraud Alerts Card --}}
            <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">
                            Fraud Alerts
                        </span>
                        <span class="px-2.5 py-0.5 rounded-lg text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200 mp-tabular">
                            {{ number_format($hero['fraud_high_risk_count']) }} high risk
                        </span>
                    </div>

                    <div class="mt-4 flex items-baseline gap-3">
                        <span class="text-3xl sm:text-4xl font-bold tracking-tight text-[#221D1B] mp-tabular">
                            {{ number_format($hero['fraud_alerts_count']) }}
                        </span>
                        <span class="text-sm font-semibold text-slate-500 mp-tabular">
                            {{ $currency->format($hero['fraud_exposure_usd'], null, true) }} volume
                        </span>
                    </div>

                    <p class="mt-2 text-xs text-slate-500 mp-tabular">
                        {{ number_format($hero['fraud_open_count']) }} active | {{ $hero['top_fraud_pattern'] }}
                    </p>
                </div>

                <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                    <a href="{{ route('fraud.alerts') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#F7F7F7] hover:bg-[#B92622] text-[#B92622] hover:text-white border border-slate-200 hover:border-[#B92622] text-sm font-semibold transition-colors">
                        <span>Triage alerts</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="{{ route('fraud.velocity') }}" class="text-xs font-medium text-slate-500 hover:text-[#B92622]">
                        Structuring
                    </a>
                </div>
            </div>
        </section>

        {{-- MIDDLE ROW: Unmatched Payments by Age (Left) + Control Priorities Checklist (Right) --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            {{-- Unmatched Payments by Age (Animated Horizontal Progress Bars) --}}
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col justify-between"
                 x-data="{ animateBars: false }"
                 x-init="setTimeout(() => animateBars = true, 80)">
                <div>
                    <div class="flex items-center justify-between gap-2 pb-4 border-b border-slate-100">
                        <h2 class="text-base font-bold text-[#221D1B] tracking-tight">
                            Unmatched payments by age
                        </h2>
                        <a href="{{ route('reconciliation.aging') }}" class="text-xs font-semibold text-[#B92622] hover:text-[#971E18] whitespace-nowrap">
                            Full ledger &rarr;
                        </a>
                    </div>

                    <div class="mt-5 space-y-5">
                        @foreach ($aging as $bucket)
                            <a href="{{ route('reconciliation.aging', ['bucket' => $bucket['key']]) }}"
                               class="block group rounded-xl p-2 -mx-2 hover:bg-slate-50 transition-colors">
                                <div class="flex items-center justify-between gap-3 mb-2">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <span class="text-sm font-semibold text-[#221D1B] group-hover:text-[#B92622] transition-colors">
                                            {{ $bucket['label'] }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-md text-[11px] font-medium {{ $bucket['key'] === '14+ Days' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $bucket['status'] }}
                                        </span>
                                    </div>
                                    <div class="flex items-baseline gap-3 shrink-0 mp-tabular">
                                        <span class="text-xs text-slate-500">{{ number_format($bucket['count']) }} txns</span>
                                        <span class="text-sm font-bold text-[#221D1B]">{{ $currency->format($bucket['amount_usd'], null, true) }}</span>
                                        <span class="text-xs font-semibold text-slate-500 w-11 text-right">{{ number_format($bucket['share_pct'], 1) }}%</span>
                                    </div>
                                </div>

                                <div class="w-full h-3 rounded-full bg-slate-100 overflow-hidden">
                                    <div class="h-full rounded-full {{ $bucket['bar_class'] }} transition-all duration-700 ease-out"
                                         :style="animateBars ? 'width: {{ max(3, min(100, $bucket['share_pct'])) }}%' : 'width: 0%'"></div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>

                {{-- Top Settlement Partners Breakdown --}}
                <div class="mt-6 pt-5 border-t border-slate-100">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">
                            Top Clearing Partners by Unmatched Value
                        </span>
                        <a href="{{ route('reconciliation.breaks') }}" class="text-xs font-semibold text-[#B92622] hover:text-[#971E18]">
                            Partner breaks &rarr;
                        </a>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        @foreach ($partners as $partner)
                            <div class="rounded-xl bg-[#F7F7F7] border border-slate-200/70 px-3.5 py-2.5">
                                <div class="text-xs font-semibold text-slate-700 truncate">{{ $partner['partner'] }}</div>
                                <div class="mt-1 text-sm font-bold text-[#221D1B] mp-tabular">
                                    {{ $currency->format($partner['amount_usd'], null, true) }}
                                </div>
                                <div class="text-[11px] text-slate-500 mp-tabular">{{ number_format($partner['share_pct'], 1) }}% share</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Control Priorities Checklist Card --}}
            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100 flex flex-col justify-between"
                 x-data="{ activeTab: 'critical' }">
                <div>
                    <div class="flex items-center justify-between gap-2 pb-4 border-b border-slate-100">
                        <h2 class="text-base font-bold text-[#221D1B] tracking-tight">
                            Control priorities
                        </h2>
                        <a href="{{ route('overview.critical-findings') }}" class="text-xs font-semibold text-[#B92622] hover:text-[#971E18] whitespace-nowrap">
                            Critical findings &rarr;
                        </a>
                    </div>

                    {{-- 3 Interactive Summary Counters --}}
                    <div class="mt-4 grid grid-cols-3 gap-2.5">
                        <button type="button"
                                @click="activeTab = 'critical'"
                                :class="activeTab === 'critical' ? 'bg-rose-50 border-rose-300 ring-1 ring-rose-200' : 'bg-[#F7F7F7] border-slate-200/80 hover:bg-slate-100'"
                                class="rounded-xl border p-3 text-left transition-all cursor-pointer">
                            <div class="text-[11px] font-semibold text-rose-700">Critical findings</div>
                            <div class="mt-1 text-xl font-bold text-[#221D1B] mp-tabular">
                                {{ number_format($priorities['summary']['critical_findings']) }}
                            </div>
                        </button>

                        <button type="button"
                                @click="activeTab = 'completed'"
                                :class="activeTab === 'completed' ? 'bg-emerald-50 border-emerald-300 ring-1 ring-emerald-200' : 'bg-[#F7F7F7] border-slate-200/80 hover:bg-slate-100'"
                                class="rounded-xl border p-3 text-left transition-all cursor-pointer">
                            <div class="text-[11px] font-semibold text-emerald-700">Completed checks</div>
                            <div class="mt-1 text-xl font-bold text-[#221D1B] mp-tabular">
                                {{ number_format($priorities['summary']['completed_checks']) }}
                            </div>
                        </button>

                        <button type="button"
                                @click="activeTab = 'overdue'"
                                :class="activeTab === 'overdue' ? 'bg-amber-50 border-amber-300 ring-1 ring-amber-200' : 'bg-[#F7F7F7] border-slate-200/80 hover:bg-slate-100'"
                                class="rounded-xl border p-3 text-left transition-all cursor-pointer">
                            <div class="text-[11px] font-semibold text-amber-700">Overdue actions</div>
                            <div class="mt-1 text-xl font-bold text-[#221D1B] mp-tabular">
                                {{ number_format($priorities['summary']['overdue_actions']) }}
                            </div>
                        </button>
                    </div>

                    {{-- Checklist Drill-Down Rows --}}
                    <div class="mt-4 space-y-2.5">
                        @foreach (['critical' => $priorities['critical'], 'completed' => $priorities['completed'], 'overdue' => $priorities['overdue']] as $tabKey => $tabItems)
                            <div x-show="activeTab === '{{ $tabKey }}'" class="space-y-2.5">
                                @foreach ($tabItems as $item)
                                    <a href="{{ route($item['route']) }}"
                                       class="flex items-start justify-between gap-3 rounded-xl border border-slate-200/80 hover:border-[#B92622]/45 hover:bg-[#FFF2F1]/35 p-3.5 transition-all group">
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-semibold text-[#B92622]">{{ $item['domain'] }}</span>
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold {{ $tabKey === 'critical' ? 'bg-rose-50 text-rose-700' : ($tabKey === 'overdue' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700') }}">
                                                    {{ $item['severity'] }}
                                                </span>
                                            </div>
                                            <div class="mt-1 text-sm font-semibold text-[#221D1B] group-hover:text-[#B92622] transition-colors">
                                                {{ $item['title'] }}
                                            </div>
                                            <p class="mt-0.5 text-xs text-slate-500">
                                                {{ $item['detail'] }}
                                            </p>
                                        </div>

                                        <div class="text-right shrink-0">
                                            <div class="text-sm font-bold text-[#221D1B] mp-tabular">
                                                {{ number_format($item['count']) }}
                                            </div>
                                            @if ($item['impact_usd'] !== null)
                                                <div class="text-[11px] font-medium text-slate-500 mp-tabular">
                                                    {{ $currency->format($item['impact_usd'], null, true) }}
                                                </div>
                                            @endif
                                            <div class="mt-1 text-[11px] font-semibold text-[#B92622]">
                                                {{ $item['cta'] }} &rarr;
                                            </div>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- BOTTOM SNAPSHOT: Regulatory Ratios Teaser linking to PRD 12 --}}
        @if ($latestRatio)
            <section class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2 pb-4 border-b border-slate-100">
                    <h2 class="text-base font-bold text-[#221D1B]">
                        Global Consolidated Regulatory Ratios ({{ $latestRatio['period_month'] }})
                    </h2>
                    <a href="{{ route('overview.trends') }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#F7F7F7] hover:bg-[#B92622] text-[#B92622] hover:text-white border border-slate-200 hover:border-[#B92622] text-xs font-semibold transition-colors">
                        <span>View trends</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>

                <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    @php
                        $ratioCards = [
                            ['label' => 'Capital Adequacy (CAR)', 'value' => $latestRatio['car_pct'], 'limit' => 'Min '.number_format((float) $latestRatio['car_threshold_pct'], 1).'%', 'breach' => (bool) $latestRatio['car_breach']],
                            ['label' => 'Liquidity Ratio', 'value' => $latestRatio['liquidity_ratio_pct'], 'limit' => 'Min '.number_format((float) $latestRatio['liquidity_threshold_pct'], 1).'%', 'breach' => (bool) $latestRatio['liquidity_breach']],
                            ['label' => 'Non-Performing Loans (NPL)', 'value' => $latestRatio['npl_ratio_pct'], 'limit' => 'Max '.number_format((float) $latestRatio['npl_threshold_pct'], 1).'%', 'breach' => (bool) $latestRatio['npl_breach']],
                            ['label' => 'Cost-to-Income Ratio', 'value' => $latestRatio['cost_to_income_pct'], 'limit' => 'Max '.number_format((float) $latestRatio['cti_threshold_pct'], 1).'%', 'breach' => (bool) $latestRatio['cti_breach']],
                        ];
                    @endphp

                    @foreach ($ratioCards as $rc)
                        <div class="rounded-xl p-4 border {{ $rc['breach'] ? 'bg-rose-50/60 border-rose-200' : 'bg-[#F7F7F7] border-slate-200/70' }}">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-slate-600">{{ $rc['label'] }}</span>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold uppercase tracking-wide {{ $rc['breach'] ? 'bg-rose-600 text-white' : 'bg-emerald-100 text-emerald-800' }}">
                                    {{ $rc['breach'] ? 'Breach' : 'Within Limit' }}
                                </span>
                            </div>
                            <div class="mt-2 flex items-baseline justify-between">
                                <span class="text-2xl font-bold text-[#221D1B] mp-tabular">{{ number_format((float) $rc['value'], 2) }}%</span>
                                <span class="text-xs font-medium text-slate-500 mp-tabular">{{ $rc['limit'] }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
