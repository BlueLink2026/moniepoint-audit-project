@extends('layouts.app')

@section('title', 'Real-Time Compliance')

@section('content')
    @php
        $kyc = $data['kyc']['kpis'];
        $gl = $data['gl']['kpis'];
    @endphp

    <div class="space-y-6">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                Real-Time Compliance Surveillance
            </h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Provides a live overview of active compliance control monitors across KYC documentation, ledger approval limits, and card governance policies.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('compliance.kyc') }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    KYC/AML &rarr;
                </a>
                <a href="{{ route('compliance.gl-doa') }}" class="px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold transition-colors">
                    GL &amp; DOA &rarr;
                </a>
            </div>
        </div>

        {{-- Top Scorecards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Control Health</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">{{ number_format($data['compliance_score_pct'], 1) }}%</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Open KYC Breaches</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-50 text-rose-700 border border-rose-200 mp-tabular">{{ $kyc['tier1_over_1000'] }} Tier 1</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kyc['open_breaches']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">GL Self-Approvals</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 mp-tabular">{{ $gl['limit_exceeded_count'] }} Over Limit</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($gl['self_approved_count']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Ratio Breaches</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ $data['active_ratio_breaches'] }}</div>
            </div>
        </section>

        {{-- Regulatory Jurisdiction Compliance Matrix --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex items-center justify-between">
                <h2 class="text-sm font-bold text-[#221D1B]">Latest Multi-Jurisdiction Regulatory Thresholds</h2>
                <a href="{{ route('overview.ratios') }}" class="text-xs font-semibold text-[#B92622] hover:text-[#971E18]">24M history &rarr;</a>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Entity / Regulator</th>
                            <th class="px-5 py-3.5">Period</th>
                            <th class="px-5 py-3.5 text-right">CAR (%)</th>
                            <th class="px-5 py-3.5 text-right">Liquidity (%)</th>
                            <th class="px-5 py-3.5 text-right">NPL (%)</th>
                            <th class="px-5 py-3.5 text-right">Cost-to-Income (%)</th>
                            <th class="px-5 py-3.5 text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach ($data['latest_ratios'] as $row)
                            @php $breach = (bool) ($row['any_breach'] ?? false); @endphp
                            <tr class="{{ $breach ? 'bg-rose-50/40' : 'hover:bg-slate-50/80' }}">
                                <td class="px-5 py-3.5 font-semibold text-[#221D1B]">{{ $row['entity_region'] }}</td>
                                <td class="px-5 py-3.5 font-mono text-xs text-slate-500">{{ $row['period_month'] }}</td>
                                <td class="px-5 py-3.5 text-right font-semibold {{ ! empty($row['car_breach']) ? 'text-rose-700' : 'text-slate-800' }}">{{ number_format((float) $row['car_pct'], 2) }}%</td>
                                <td class="px-5 py-3.5 text-right font-semibold {{ ! empty($row['liquidity_breach']) ? 'text-rose-700' : 'text-slate-800' }}">{{ number_format((float) $row['liquidity_ratio_pct'], 2) }}%</td>
                                <td class="px-5 py-3.5 text-right font-semibold {{ ! empty($row['npl_breach']) ? 'text-rose-700' : 'text-slate-800' }}">{{ number_format((float) $row['npl_ratio_pct'], 2) }}%</td>
                                <td class="px-5 py-3.5 text-right font-semibold {{ ! empty($row['cti_breach']) ? 'text-rose-700' : 'text-slate-800' }}">{{ number_format((float) $row['cost_to_income_pct'], 2) }}%</td>
                                <td class="px-5 py-3.5 text-right">
                                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $breach ? 'bg-rose-100 text-rose-800 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200' }}">
                                        {{ $breach ? 'Breach' : 'Compliant' }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
