@extends('layouts.app')

@section('title', 'Settlement Differences')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
        $currencyMeta = $auditContext['currency'];
        $canEdit = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6">
        {{-- Header & Sub-Navigation --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Settlement Differences
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('reconciliation.aging') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Aging</a>
                    <a href="{{ route('reconciliation.breaks') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Unmatched</a>
                    <a href="{{ route('reconciliation.differences') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Differences</a>
                    <a href="{{ route('reconciliation.fee-recon') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Fee Recon</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Tracks monetary variances between internal ledger expectations and external partner settlement statements, displaying variance amounts, root causes, and resolution status.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('reconciliation.differences.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Summarize the largest partner settlement short-pays and open disputes in partner_settlement_differences.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Total Short-Pays</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['short_pay_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['total_batches']) }} batches reviewed</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Over-Pays</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ $currency->format($kpis['over_pay_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Excess partner credits</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Net Settlement Variance</div>
                <div class="mt-3 text-3xl font-bold {{ $kpis['net_difference_usd'] < 0 ? 'text-rose-700' : 'text-emerald-700' }} mp-tabular">
                    {{ $currency->format($kpis['net_difference_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Partner settled minus ledger</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Open Disputes</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">{{ number_format($kpis['resolved_count']) }} resolved</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['open_disputes_count']) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Pending clearing partner action</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Short-Pay vs. Over-Pay by Partner ({{ $currencyMeta['code'] }})</h2>
                    <span class="text-xs text-slate-400">Clearing Settlement Register</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="diffPartnerChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Variance Category Breakdown</h2>
                    <span class="text-xs text-slate-500 mp-tabular">{{ number_format($kpis['total_batches']) }} batches</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="diffTypeChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('reconciliation.differences') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search diff ID, batch ref..."
                       class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

                <select name="partner" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Partners</option>
                    @foreach ($options['partners'] as $p)
                        <option value="{{ $p }}" @selected($filters['partner'] === $p)>{{ $p }}</option>
                    @endforeach
                </select>

                <select name="variance_type" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Variance Types</option>
                    @foreach ($options['types'] as $t)
                        <option value="{{ $t }}" @selected($filters['variance_type'] === $t)>{{ $t }}</option>
                    @endforeach
                </select>

                <select name="status" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Statuses</option>
                    @foreach ($options['statuses'] as $st)
                        <option value="{{ $st }}" @selected($filters['status'] === $st)>{{ $st }}</option>
                    @endforeach
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold transition-colors cursor-pointer">
                        Apply
                    </button>
                    <a href="{{ route('reconciliation.differences') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Diff ID</th>
                            <th class="px-5 py-3.5">Date</th>
                            <th class="px-5 py-3.5">Batch Ref</th>
                            <th class="px-5 py-3.5">Partner</th>
                            <th class="px-5 py-3.5 text-right">Ledger Amt</th>
                            <th class="px-5 py-3.5 text-right">Partner Settled</th>
                            <th class="px-5 py-3.5 text-right">Difference</th>
                            <th class="px-5 py-3.5">Variance Type</th>
                            <th class="px-5 py-3.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $diff = (float) ($row['difference_usd'] ?? 0);
                                $status = (string) ($row['status'] ?? 'Open');
                                $badgeClass = match ($status) {
                                    'Resolved' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Partner Acknowledged' => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                    'Dispute Raised' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-rose-50 text-rose-700 border-rose-200',
                                };
                            @endphp
                            <tr data-inspect-type="difference"
                                data-inspect-id="{{ $row['diff_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['diff_id'] ?? '' }}</td>
                                <td class="px-5 py-3.5 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['settlement_date'] ?? '' }}</td>
                                <td class="px-5 py-3.5 font-mono text-slate-600 whitespace-nowrap">{{ $row['batch_ref'] ?? '' }}</td>
                                <td class="px-5 py-3.5 font-semibold text-[#B92622] whitespace-nowrap">{{ $row['settlement_partner'] ?? '' }}</td>
                                <td class="px-5 py-3.5 text-right text-slate-700 mp-tabular">{{ $currency->format((float) ($row['ledger_amount_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3.5 text-right text-slate-700 mp-tabular">{{ $currency->format((float) ($row['partner_settled_amount_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3.5 text-right font-bold mp-tabular {{ $diff < 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                                    {{ $currency->format($diff) }}
                                </td>
                                <td class="px-5 py-3.5 text-slate-700 whitespace-nowrap">{{ $row['variance_type'] ?? '' }}</td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    @if ($canEdit && ! empty($row['diff_id']))
                                        <form method="POST" action="{{ route('reconciliation.differences.status', $row['diff_id']) }}">
                                            @csrf
                                            @method('PATCH')
                                            <select name="status"
                                                    onchange="this.form.submit()"
                                                    class="rounded-lg border px-2 py-1 text-[11px] font-semibold focus:outline-none cursor-pointer {{ $badgeClass }}">
                                                @foreach ($options['statuses'] as $st)
                                                    <option value="{{ $st }}" @selected($status === $st)>{{ $st }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $badgeClass }}">
                                            {{ $status }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No settlement differences match the selected filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (typeof window.Chart === 'undefined') return;

            const charts = @json($data['charts']);
            const rate = {{ (float) $currencyMeta['rate'] }};
            const symbol = @json($currencyMeta['symbol']);

            const pCtx = document.getElementById('diffPartnerChart');
            if (pCtx && charts.by_partner.labels.length > 0) {
                new window.Chart(pCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.by_partner.labels,
                        datasets: [
                            {
                                label: 'Short-Pay',
                                data: charts.by_partner.short_pay_usd.map(v => Number((v * rate).toFixed(2))),
                                backgroundColor: '#E11D48',
                                borderRadius: 4,
                            },
                            {
                                label: 'Over-Pay',
                                data: charts.by_partner.over_pay_usd.map(v => Number((v * rate).toFixed(2))),
                                backgroundColor: '#B92622',
                                borderRadius: 4,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } },
                        scales: {
                            y: {
                                grid: { color: '#F1F5F9' },
                                ticks: { callback: (v) => `${symbol}${Number(v).toLocaleString()}`, font: { size: 10 } },
                            },
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } },
                        },
                    },
                });
            }

            const tCtx = document.getElementById('diffTypeChart');
            if (tCtx && charts.by_type.labels.length > 0) {
                new window.Chart(tCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.by_type.labels,
                        datasets: [{
                            data: charts.by_type.counts,
                            backgroundColor: ['#2B1919', '#B92622', '#B92622', '#D97706', '#E11D48'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '64%',
                        plugins: {
                            legend: { position: 'bottom', labels: { boxWidth: 10, padding: 12, font: { size: 11 } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
