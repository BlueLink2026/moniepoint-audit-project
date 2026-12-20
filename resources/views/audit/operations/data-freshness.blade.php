@extends('layouts.app')

@section('title', 'Data Freshness')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $rows = $data['rows'];
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Data Freshness
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('operations.uptime') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Uptime</a>
                    <a href="{{ route('operations.failure-rates') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Failure Rates</a>
                    <a href="{{ route('operations.processing-delays') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Delays</a>
                    <a href="{{ route('operations.cost-to-serve') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Cost to Serve</a>
                    <a href="{{ route('operations.ratios') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Ratios</a>
                    <a href="{{ route('operations.data-freshness') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Data Freshness</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Verifies the timeliness and sync health of every continuous audit dataset, showing last refresh timestamps, record counts, and any stale pipeline alerts.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ request()->fullUrlWithQuery(['refresh' => '1']) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-[#B92622] shadow-2xs transition-colors">
                    Refresh Data
                </a>
                <a href="{{ route('operations.data-freshness.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Monitored Data Sources</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">{{ number_format($kpis['total_assets']) }}</div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['table_count']) }} ledgers | {{ number_format($kpis['view_count']) }} live reports</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Current (Within 24 Hours)</div>
                <div class="mt-3 text-3xl font-bold text-emerald-700 mp-tabular">{{ number_format($kpis['fresh_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Within audit currency target</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Delayed / Stale (Over 24 Hours)</div>
                <div class="mt-3 text-3xl font-bold {{ ($kpis['watch_count'] + $kpis['stale_count']) > 0 ? 'text-amber-700' : 'text-[#221D1B]' }} mp-tabular">
                    {{ number_format($kpis['watch_count'] + $kpis['stale_count']) }}
                </div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">{{ number_format($kpis['watch_count']) }} watch | {{ number_format($kpis['stale_count']) }} stale</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Warehouse Volume</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['total_rows']) }}</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">{{ number_format($kpis['total_size_mb'], 2) }} MB stored</div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('operations.data-freshness') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-4 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search table or view name..."
                       class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

                <select name="table_type" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Asset Types</option>
                    <option value="TABLE" @selected($filters['table_type'] === 'TABLE')>TABLE</option>
                    <option value="VIEW" @selected($filters['table_type'] === 'VIEW')>VIEW</option>
                </select>

                <select name="freshness_status" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Freshness States</option>
                    <option value="Fresh" @selected($filters['freshness_status'] === 'Fresh')>Fresh</option>
                    <option value="Watch" @selected($filters['freshness_status'] === 'Watch')>Watch</option>
                    <option value="Stale" @selected($filters['freshness_status'] === 'Stale')>Stale</option>
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                        Apply
                    </button>
                    <a href="{{ route('operations.data-freshness') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Data Source</th>
                            <th class="px-5 py-3.5">Type</th>
                            <th class="px-5 py-3.5 text-right">Records</th>
                            <th class="px-5 py-3.5 text-right">Size (MB)</th>
                            <th class="px-5 py-3.5">Last Refreshed</th>
                            <th class="px-5 py-3.5 text-right">Hours Ago</th>
                            <th class="px-5 py-3.5">Currency Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $status = (string) ($row['freshness_status'] ?? 'Fresh');
                                $badgeClass = match ($status) {
                                    'Fresh' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Watch' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-rose-50 text-rose-700 border-rose-200',
                                };
                            @endphp
                            <tr data-inspect-type="freshness"
                                data-inspect-id="{{ $row['table_name'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-semibold text-[#221D1B]">{{ ucwords(str_replace('_', ' ', (string) ($row['table_name'] ?? ''))) }}</td>
                                <td class="px-5 py-3">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase {{ ($row['table_type'] ?? '') === 'VIEW' ? 'bg-[#FFF2F1] text-[#B92622]' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $row['table_type'] ?? '' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ number_format((int) ($row['row_count'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right text-slate-600 mp-tabular">{{ number_format((float) ($row['size_mb'] ?? 0), 3) }}</td>
                                <td class="px-5 py-3 font-mono text-slate-600 whitespace-nowrap">{{ $row['last_modified_at'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right text-slate-700 mp-tabular">{{ number_format((float) ($row['hours_since_update'] ?? 0), 1) }}h</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $badgeClass }}">
                                        {{ $status }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No BigQuery assets match the selected filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
