@extends('layouts.app')

@section('title', 'Control Priorities')

@section('content')
    @php
        $priorities = $overview['priorities'];
        $summary = $priorities['summary'];
    @endphp

    <div class="space-y-6" x-data="{ category: 'all', search: '' }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                Control Priorities &amp; Assurance Register
            </h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Consolidates prioritized audit control checks, completed assurance reviews, and overdue remediation actions into a single executive action queue.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('overview.exposure') }}"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    &larr; Overview
                </a>
                <a href="{{ route('overview.priorities.export') }}"
                   class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Summary Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Critical Findings</div>
                <div class="mt-2 text-3xl font-bold mp-tabular">{{ number_format($summary['critical_findings']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-amber-700">Overdue Actions</div>
                <div class="mt-2 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($summary['overdue_actions']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-emerald-700">Completed Checks</div>
                <div class="mt-2 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($summary['completed_checks']) }}</div>
            </div>
        </div>

        {{-- Interactive Priorities Table --}}
        <div class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="relative w-full sm:max-w-xs">
                    <input type="text"
                           x-model="search"
                           placeholder="Filter by control, domain, or ID..."
                           class="w-full rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3.5 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-[#B92622] focus:outline-none">
                </div>

                <div class="flex flex-wrap items-center gap-1.5 bg-slate-100 p-1 rounded-xl">
                    @foreach (['all' => 'All', 'critical' => 'Critical', 'overdue' => 'Overdue', 'completed' => 'Completed'] as $key => $label)
                        <button type="button"
                                @click="category = '{{ $key }}'"
                                :class="category === '{{ $key }}' ? 'bg-white text-[#221D1B] shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                                class="px-3 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3.5">ID</th>
                            <th class="px-6 py-3.5">Category</th>
                            <th class="px-6 py-3.5">Domain</th>
                            <th class="px-6 py-3.5">Control Finding / Check</th>
                            <th class="px-6 py-3.5 text-right">Volume</th>
                            <th class="px-6 py-3.5 text-right">Impact ({{ $auditContext['currency']['code'] }})</th>
                            <th class="px-6 py-3.5 text-right">Drill-Down</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @foreach ($priorities['items'] as $item)
                            @php
                                $searchKey = strtolower($item['id'].' '.$item['domain'].' '.$item['title'].' '.$item['detail']);
                            @endphp
                            <tr x-show="(category === 'all' || category === '{{ $item['category'] }}') && ('{{ addslashes($searchKey) }}'.includes(search.toLowerCase()))"
                                class="hover:bg-slate-50/80 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap font-mono text-xs font-semibold text-slate-600">
                                    {{ $item['id'] }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold {{ $item['category'] === 'critical' ? 'bg-rose-50 text-rose-700 border border-rose-200' : ($item['category'] === 'overdue' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200') }}">
                                        {{ $item['category_label'] }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-xs font-semibold text-slate-700">
                                    {{ $item['domain'] }}
                                </td>
                                <td class="px-6 py-4">
                                    <div class="font-semibold text-[#221D1B]">{{ $item['title'] }}</div>
                                    <div class="text-xs text-slate-500 mt-0.5">{{ $item['detail'] }}</div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right font-bold text-[#221D1B] mp-tabular">
                                    {{ number_format($item['count']) }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right font-semibold text-slate-800 mp-tabular">
                                    {{ $item['impact_usd'] !== null ? $currency->format($item['impact_usd'], null, true) : 'N/A' }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right">
                                    <a href="{{ route($item['route']) }}"
                                       class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-[#F7F7F7] hover:bg-[#B92622] text-[#B92622] hover:text-white text-xs font-semibold transition-colors">
                                        <span>{{ $item['cta'] }}</span>
                                        <span aria-hidden="true">&rarr;</span>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
