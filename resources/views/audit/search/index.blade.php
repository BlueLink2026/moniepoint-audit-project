@extends('layouts.app')

@section('title', 'Global Audit Search')

@section('content')
    @php
        $filters = $data['filters'];
        $options = $data['options'];
        $scope = $data['scope'];
        $rows = $data['rows'];
        $quick = $data['quick_matches'];
        $currencyMeta = $auditContext['currency'];

        $aiSummaryPrompt = 'Summarize audit records matching: '
            .($filters['q'] !== '' ? "keyword '{$filters['q']}', " : '')
            ."scope {$data['scope_label']}, "
            .($filters['country'] !== 'all' ? "country {$filters['country']}, " : '')
            .($filters['channel'] !== 'all' ? "payment method {$filters['channel']}, " : '')
            .($filters['status'] !== 'all' ? "status {$filters['status']}, " : '')
            .($filters['min_amount'] !== null ? "minimum amount \${$filters['min_amount']}, " : '')
            .'and highlight key exceptions.';
    @endphp

    <div class="space-y-6">
        {{-- Page Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Global Audit Search
                </h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">
                    Query live transactions, customer profiles, audit findings, and control exceptions across the entire warehouse using exact IDs, multi-parameter filters, or inline search tokens.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <a href="{{ route('audit.search.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-[#F6F1ED] border border-[#E9E3DE] text-xs font-semibold text-[#221D1B] shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer(@js($aiSummaryPrompt))"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- Multi-Parameter Query Builder --}}
        <section class="rounded-2xl bg-white p-5 shadow-xs border border-[#E9E3DE]">
            <form method="GET" action="{{ route('audit.search') }}" class="space-y-4">
                {{-- Primary Search Input + Scope --}}
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-3">
                    <div class="lg:col-span-7">
                        <label for="search-q" class="block text-[11px] font-semibold uppercase tracking-wider text-stone-500 mb-1">
                            Keyword, ID, or Inline Parameters
                        </label>
                        <input id="search-q"
                               name="q"
                               type="search"
                               value="{{ $filters['q'] }}"
                               placeholder="e.g. TXN-004490, CUST-3388, FND-2026-001, Ogun, or country:Nigeria min:5000 status:Failed"
                               class="w-full rounded-xl border border-[#E2DBD5] bg-[#F8F6F3] focus:bg-white px-3.5 py-2.5 text-sm text-[#221D1B] placeholder:text-stone-400 focus:border-[#B92622] focus:ring-2 focus:ring-[#B92622]/15 focus:outline-none">
                    </div>

                    <div class="lg:col-span-3">
                        <label for="search-scope" class="block text-[11px] font-semibold uppercase tracking-wider text-stone-500 mb-1">
                            Audit Scope
                        </label>
                        <select id="search-scope"
                                name="scope"
                                class="w-full rounded-xl border border-[#E2DBD5] bg-[#F8F6F3] focus:bg-white px-3.5 py-2.5 text-sm text-[#221D1B] focus:border-[#B92622] focus:outline-none">
                            @foreach ($options['scopes'] as $key => $label)
                                <option value="{{ $key }}" @selected($filters['scope'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="lg:col-span-2 flex items-end gap-2">
                        <button type="submit"
                                class="flex-1 py-2.5 px-4 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-sm font-semibold transition-colors cursor-pointer">
                            Search
                        </button>
                        <a href="{{ route('audit.search') }}"
                           class="py-2.5 px-3 rounded-xl border border-[#E9E3DE] bg-[#F6F1ED] hover:bg-[#EEE5DE] text-xs font-semibold text-[#221D1B] transition-colors">
                            Reset
                        </a>
                    </div>
                </div>

                {{-- Structured Parameter Filters --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7 gap-3 pt-2 border-t border-[#F2ECE7]">
                    <div>
                        <label for="search-country" class="block text-[11px] font-semibold text-stone-500 mb-1">Country</label>
                        <select id="search-country"
                                name="country"
                                class="w-full rounded-xl border border-[#E9E3DE] bg-white px-3 py-2 text-xs text-[#221D1B] focus:border-[#B92622] focus:outline-none">
                            <option value="all">All Markets</option>
                            @foreach ($options['countries'] as $country)
                                <option value="{{ $country }}" @selected($filters['country'] === $country)>{{ $country }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="search-channel" class="block text-[11px] font-semibold text-stone-500 mb-1">Payment Method</label>
                        <select id="search-channel"
                                name="channel"
                                class="w-full rounded-xl border border-[#E9E3DE] bg-white px-3 py-2 text-xs text-[#221D1B] focus:border-[#B92622] focus:outline-none">
                            <option value="all">All Payment Methods</option>
                            @foreach ($options['channels'] as $ch)
                                <option value="{{ $ch }}" @selected($filters['channel'] === $ch)>{{ $ch }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="search-status" class="block text-[11px] font-semibold text-stone-500 mb-1">Status / Risk Flag</label>
                        <select id="search-status"
                                name="status"
                                class="w-full rounded-xl border border-[#E9E3DE] bg-white px-3 py-2 text-xs text-[#221D1B] focus:border-[#B92622] focus:outline-none">
                            @foreach ($options['statuses'] as $val => $label)
                                <option value="{{ $val }}" @selected($filters['status'] === $val)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="search-currency" class="block text-[11px] font-semibold text-stone-500 mb-1">Currency</label>
                        <select id="search-currency"
                                name="currency"
                                class="w-full rounded-xl border border-[#E9E3DE] bg-white px-3 py-2 text-xs text-[#221D1B] focus:border-[#B92622] focus:outline-none">
                            <option value="all">All Currencies</option>
                            @foreach ($options['currencies'] as $cur)
                                <option value="{{ $cur }}" @selected($filters['currency'] === $cur)>{{ $cur }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="search-min" class="block text-[11px] font-semibold text-stone-500 mb-1">Min Amount (USD)</label>
                        <input id="search-min"
                               name="min_amount"
                               type="number"
                               step="0.01"
                               min="0"
                               value="{{ $filters['min_amount'] }}"
                               placeholder="0.00"
                               class="w-full rounded-xl border border-[#E9E3DE] bg-white px-3 py-2 text-xs text-[#221D1B] mp-tabular focus:border-[#B92622] focus:outline-none">
                    </div>

                    <div>
                        <label for="search-max" class="block text-[11px] font-semibold text-stone-500 mb-1">Max Amount (USD)</label>
                        <input id="search-max"
                               name="max_amount"
                               type="number"
                               step="0.01"
                               min="0"
                               value="{{ $filters['max_amount'] }}"
                               placeholder="Any"
                               class="w-full rounded-xl border border-[#E9E3DE] bg-white px-3 py-2 text-xs text-[#221D1B] mp-tabular focus:border-[#B92622] focus:outline-none">
                    </div>

                    <div class="grid grid-cols-2 gap-1.5">
                        <div>
                            <label for="search-from" class="block text-[11px] font-semibold text-stone-500 mb-1">From</label>
                            <input id="search-from"
                                   name="date_from"
                                   type="date"
                                   value="{{ $filters['date_from'] }}"
                                   class="w-full rounded-xl border border-[#E9E3DE] bg-white px-2 py-2 text-[11px] text-[#221D1B] focus:border-[#B92622] focus:outline-none">
                        </div>
                        <div>
                            <label for="search-to" class="block text-[11px] font-semibold text-stone-500 mb-1">To</label>
                            <input id="search-to"
                                   name="date_to"
                                   type="date"
                                   value="{{ $filters['date_to'] }}"
                                   class="w-full rounded-xl border border-[#E9E3DE] bg-white px-2 py-2 text-[11px] text-[#221D1B] focus:border-[#B92622] focus:outline-none">
                        </div>
                    </div>
                </div>

                {{-- One-Click Analyst Preset Chips --}}
                <div class="flex flex-wrap items-center gap-2 pt-1 text-[11px]">
                    <span class="font-semibold text-stone-400 uppercase tracking-wider">Quick Presets:</span>
                    <a href="{{ route('audit.search', ['status' => 'fraud', 'min_amount' => 5000]) }}"
                       class="px-2.5 py-1 rounded-full bg-[#F6F1ED] hover:bg-[#FFF2F1] text-[#221D1B] hover:text-[#B92622] font-medium transition-colors">
                        High-Value Fraud (&gt;= $5k)
                    </a>
                    <a href="{{ route('audit.search', ['status' => 'unreconciled', 'min_amount' => 10000]) }}"
                       class="px-2.5 py-1 rounded-full bg-[#F6F1ED] hover:bg-[#FFF2F1] text-[#221D1B] hover:text-[#B92622] font-medium transition-colors">
                        Large Unreconciled (&gt;= $10k)
                    </a>
                    <a href="{{ route('audit.search', ['status' => 'undercharged']) }}"
                       class="px-2.5 py-1 rounded-full bg-[#F6F1ED] hover:bg-[#FFF2F1] text-[#221D1B] hover:text-[#B92622] font-medium transition-colors">
                        Fee Undercharged
                    </a>
                    <a href="{{ route('audit.search', ['channel' => 'Online Card', 'status' => 'Failed']) }}"
                       class="px-2.5 py-1 rounded-full bg-[#F6F1ED] hover:bg-[#FFF2F1] text-[#221D1B] hover:text-[#B92622] font-medium transition-colors">
                        Failed Online Card
                    </a>
                    <a href="{{ route('audit.search', ['scope' => 'findings']) }}"
                       class="px-2.5 py-1 rounded-full bg-[#F6F1ED] hover:bg-[#FFF2F1] text-[#221D1B] hover:text-[#B92622] font-medium transition-colors">
                        All Audit Findings
                    </a>
                </div>
            </form>
        </section>

        {{-- KPI Summary Row --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @foreach ($data['kpis'] as $idx => $kpi)
                @if ($idx === 0)
                    <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-xs border border-[#492322]">
                        <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">{{ $kpi['label'] }}</div>
                        <div class="mt-2.5 text-3xl font-bold mp-tabular">{{ $kpi['value'] }}</div>
                        <div class="mt-1.5 text-xs text-[#E8DBD5]">{{ $kpi['sub'] }}</div>
                    </div>
                @else
                    <div class="rounded-2xl bg-white p-5 shadow-xs border border-[#E9E3DE]">
                        <div class="text-xs font-semibold uppercase tracking-wider text-stone-500">{{ $kpi['label'] }}</div>
                        <div class="mt-2.5 text-2xl font-bold text-[#221D1B] mp-tabular">{{ $kpi['value'] }}</div>
                        <div class="mt-1.5 text-xs text-stone-500">{{ $kpi['sub'] }}</div>
                    </div>
                @endif
            @endforeach
        </section>

        {{-- Cross-Domain Quick Matches (Customers & Findings when Scope = All) --}}
        @if ($scope === 'all' && ($quick['customers'] !== [] || $quick['findings'] !== []))
            <section class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                @if ($quick['customers'] !== [])
                    <div class="rounded-2xl bg-white p-5 shadow-xs border border-[#E9E3DE]">
                        <div class="flex items-center justify-between pb-3 border-b border-[#F2ECE7]">
                            <h2 class="text-sm font-bold text-[#221D1B]">Matching Customers</h2>
                            <a href="{{ route('audit.search', array_merge(request()->query(), ['scope' => 'customers'])) }}"
                               class="text-xs font-semibold text-[#B92622] hover:text-[#971E18]">
                                View all customers &rarr;
                            </a>
                        </div>
                        <div class="mt-3 space-y-2">
                            @foreach ($quick['customers'] as $c)
                                <div @if ($c['_inspect_type'] !== '') data-inspect-type="{{ $c['_inspect_type'] }}" data-inspect-id="{{ $c['_inspect_id'] }}" @endif
                                     class="rounded-xl bg-[#FAF7F5] hover:bg-[#FFF2F1] border border-[#E9E3DE] px-3.5 py-2.5 flex items-center justify-between gap-3 transition-colors {{ $c['_inspect_type'] !== '' ? 'cursor-pointer' : '' }}">
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-[#221D1B] font-mono">{{ $c['customer_id'] }}</div>
                                        <div class="text-[11px] text-stone-500 truncate">{{ $c['customer_segment'] }} | {{ $c['country'] }} | {{ $c['primary_channel'] }}</div>
                                    </div>
                                    <div class="text-right mp-tabular shrink-0">
                                        <div class="text-xs font-bold text-[#B92622]">{{ $currency->format($c['total_volume_usd'], null, true) }}</div>
                                        <div class="text-[11px] text-stone-500">{{ $c['txn_count'] }} txns</div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($quick['findings'] !== [])
                    <div class="rounded-2xl bg-white p-5 shadow-xs border border-[#E9E3DE]">
                        <div class="flex items-center justify-between pb-3 border-b border-[#F2ECE7]">
                            <h2 class="text-sm font-bold text-[#221D1B]">Matching Audit Findings</h2>
                            <a href="{{ route('audit.search', array_merge(request()->query(), ['scope' => 'findings'])) }}"
                               class="text-xs font-semibold text-[#B92622] hover:text-[#971E18]">
                                View all findings &rarr;
                            </a>
                        </div>
                        <div class="mt-3 space-y-2">
                            @foreach ($quick['findings'] as $f)
                                <div data-inspect-type="{{ $f['_inspect_type'] }}"
                                     data-inspect-id="{{ $f['_inspect_id'] }}"
                                     class="rounded-xl bg-[#FAF7F5] hover:bg-[#FFF2F1] border border-[#E9E3DE] px-3.5 py-2.5 flex items-center justify-between gap-3 transition-colors cursor-pointer">
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-[#221D1B]">{{ $f['finding_id'] }} | {{ $f['title'] }}</div>
                                        <div class="text-[11px] text-stone-500 truncate">{{ $f['domain'] }} | {{ $f['owner'] }} | {{ $f['status'] }}</div>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-[#FFF2F1] text-[#B92622] border border-[#F3D5D2] shrink-0">
                                        {{ $f['severity'] }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </section>
        @endif

        {{-- 1-Click Scope Pivot Tabs --}}
        <div class="flex flex-wrap items-center gap-1.5">
            @foreach ($options['scopes'] as $scopeKey => $scopeLabel)
                <a href="{{ route('audit.search', array_merge(request()->query(), ['scope' => $scopeKey, 'page' => 1])) }}"
                   class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition-colors {{ $scope === $scopeKey ? 'bg-[#B92622] text-white shadow-2xs' : 'bg-white border border-[#E9E3DE] text-stone-600 hover:bg-[#FFF2F1] hover:text-[#B92622]' }}">
                    {{ $scopeLabel }}
                </a>
            @endforeach
        </div>

        {{-- Primary Results Table --}}
        <section class="rounded-2xl bg-white shadow-xs border border-[#E9E3DE] overflow-hidden">
            <div class="px-5 py-4 border-b border-[#F2ECE7] flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-[#221D1B]">
                        {{ $data['scope_label'] }} Results
                    </h2>
                    <p class="text-xs text-stone-500 mt-0.5">
                        Click any row to inspect complete live details from the audit warehouse.
                    </p>
                </div>
                <span class="text-xs font-medium text-stone-500 mp-tabular">
                    Page {{ $data['page'] }} of {{ $data['total_pages'] }} ({{ number_format($data['total']) }} matching records)
                </span>
            </div>

            @if ($rows === [])
                <x-empty-state
                    title="No matching audit records found"
                    description="Try broadening your keyword, clearing an amount/date filter, or switching the Audit Scope dropdown above."
                />
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-[#F2ECE7] text-xs sm:text-sm">
                        <thead class="bg-[#FAF7F5] text-left text-[11px] font-semibold uppercase tracking-wider text-stone-500">
                            <tr>
                                @foreach ($data['columns'] as $col)
                                    <th class="px-4 py-3 whitespace-nowrap">{{ $col }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#F2ECE7] bg-white mp-tabular">
                            @foreach ($rows as $row)
                                <tr @if (! empty($row['_inspect_type']))
                                        data-inspect-type="{{ $row['_inspect_type'] }}"
                                        data-inspect-id="{{ $row['_inspect_id'] }}"
                                        class="hover:bg-[#FFF2F1]/70 cursor-pointer transition-colors"
                                    @else
                                        class="hover:bg-[#FAF7F5]"
                                    @endif>
                                    @if ($scope === 'customers')
                                        <td class="px-4 py-3 font-mono font-semibold text-[#B92622] whitespace-nowrap">{{ $row['customer_id'] }}</td>
                                        <td class="px-4 py-3 text-[#221D1B] font-medium whitespace-nowrap">{{ $row['customer_segment'] }}</td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ $row['country'] }}{{ $row['state'] ? ' / '.$row['state'] : '' }}</td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ $row['primary_channel'] }}</td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ number_format($row['txn_count']) }}</td>
                                        <td class="px-4 py-3 font-bold text-[#221D1B] whitespace-nowrap">{{ $currency->format($row['total_volume_usd'], null, false) }}</td>
                                        <td class="px-4 py-3 font-semibold whitespace-nowrap {{ $row['failure_rate_pct'] >= 15 ? 'text-rose-700' : 'text-stone-700' }}">{{ number_format($row['failure_rate_pct'], 1) }}%</td>
                                        <td class="px-4 py-3 font-semibold whitespace-nowrap {{ $row['fraud_flags'] > 0 ? 'text-rose-700' : 'text-stone-500' }}">{{ $row['fraud_flags'] }}</td>
                                    @elseif ($scope === 'findings')
                                        <td class="px-4 py-3 font-mono font-semibold text-[#B92622] whitespace-nowrap">{{ $row['finding_id'] }}</td>
                                        <td class="px-4 py-3 text-[#221D1B] font-medium max-w-sm truncate">{{ $row['title'] }}</td>
                                        <td class="px-4 py-3 text-stone-600 whitespace-nowrap">{{ $row['domain'] }}</td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold {{ in_array($row['severity'], ['Critical', 'High'], true) ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                                {{ $row['severity'] }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ $row['country'] }}</td>
                                        <td class="px-4 py-3 font-bold text-[#221D1B] whitespace-nowrap">{{ $currency->format($row['financial_impact_usd'], null, false) }}</td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ $row['owner'] }}</td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ $row['status'] }}</td>
                                    @elseif (in_array($scope, ['leakage', 'fraud', 'reconciliation', 'kyc'], true))
                                        <td class="px-4 py-3 font-mono font-semibold text-[#B92622] whitespace-nowrap">{{ $row['transaction_id'] }}</td>
                                        <td class="px-4 py-3 text-stone-600 whitespace-nowrap">{{ $row['transaction_date'] }}</td>
                                        <td class="px-4 py-3 font-mono text-[#221D1B] whitespace-nowrap">{{ $row['customer_id'] }}</td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ $row['country'] }}</td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ $row['channel'] }}</td>
                                        <td class="px-4 py-3 text-[#221D1B] max-w-xs truncate">{{ $row['rule'] }}</td>
                                        <td class="px-4 py-3 font-bold text-[#221D1B] whitespace-nowrap">{{ $currency->format($row['amount_usd'], null, false) }}</td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ $row['status'] }}</td>
                                    @else
                                        <td class="px-4 py-3 font-mono font-semibold text-[#B92622] whitespace-nowrap">{{ $row['transaction_id'] }}</td>
                                        <td class="px-4 py-3 text-stone-600 whitespace-nowrap">{{ $row['transaction_date'] }}</td>
                                        <td class="px-4 py-3 font-mono text-[#221D1B] whitespace-nowrap">{{ $row['customer_id'] }}</td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ $row['country'] }}{{ $row['state'] ? ' / '.$row['state'] : '' }}</td>
                                        <td class="px-4 py-3 text-stone-700 whitespace-nowrap">{{ $row['channel'] }}</td>
                                        <td class="px-4 py-3 font-bold text-[#221D1B] whitespace-nowrap">{{ $currency->format($row['amount_usd'], null, false) }}</td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $row['status'] === 'Failed' ? 'bg-rose-50 text-rose-700 border border-rose-200' : ($row['status'] === 'Success' || $row['status'] === 'Completed' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200') }}">
                                                {{ $row['status'] }}
                                            </span>
                                            @if ($row['is_fraud_flagged'])
                                                <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-100 text-rose-800">Fraud</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-stone-600 whitespace-nowrap">{{ $row['settlement_status'] }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Server-Side Pagination Bar --}}
                @if ($data['total_pages'] > 1)
                    <div class="px-5 py-3.5 bg-[#FAF7F5] border-t border-[#E9E3DE] flex items-center justify-between gap-3 text-xs">
                        <span class="text-stone-600 mp-tabular">
                            Showing {{ (($data['page'] - 1) * $data['per_page']) + 1 }} to {{ min($data['total'], $data['page'] * $data['per_page']) }} of {{ number_format($data['total']) }} records
                        </span>
                        <div class="flex items-center gap-2">
                            @if ($data['page'] > 1)
                                <a href="{{ route('audit.search', array_merge(request()->query(), ['page' => $data['page'] - 1])) }}"
                                   class="px-3 py-1.5 rounded-lg border border-[#E9E3DE] bg-white hover:bg-[#FFF2F1] font-semibold text-[#221D1B]">
                                    &larr; Previous
                                </a>
                            @endif
                            @if ($data['page'] < $data['total_pages'])
                                <a href="{{ route('audit.search', array_merge(request()->query(), ['page' => $data['page'] + 1])) }}"
                                   class="px-3 py-1.5 rounded-lg bg-[#B92622] hover:bg-[#971E18] font-semibold text-white">
                                    Next &rarr;
                                </a>
                            @endif
                        </div>
                    </div>
                @endif
            @endif
        </section>
    </div>
@endsection
