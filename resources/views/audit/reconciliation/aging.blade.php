@extends('layouts.app')

@section('title', 'Reconciliation Aging 3/7/14+ Days')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
        $fxRate = (float) $currencyMeta['rate'];
        $symbol = $currencyMeta['symbol'];
        $canEdit = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6" x-data="{ search: '', bucket: @js($initialBucket), partner: 'all', status: 'all' }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Reconciliation Aging (3 / 7 / 14+ Days)
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('reconciliation.aging') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Aging</a>
                    <a href="{{ route('reconciliation.breaks') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Unmatched</a>
                    <a href="{{ route('reconciliation.differences') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Differences</a>
                    <a href="{{ route('reconciliation.fee-recon') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Fee Recon</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Breaks down unreconciled payment exposure across 0 to 2, 3 to 6, 7 to 13, and 14+ day aging buckets by clearing partner to drive timely escalation.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('reconciliation.breaks') }}"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    Partner Breaks &rarr;
                </a>
                <a href="{{ route('reconciliation.aging.export') }}"
                   class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Hero KPI Row --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Total Unreconciled</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white/10 text-[#F9E8E4] mp-tabular">
                        {{ number_format($kpis['total_items']) }} items
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_exposure_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-rose-50/70 p-5 shadow-sm border border-rose-200">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-rose-700">14+ Days Critical</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-600 text-white mp-tabular">
                        {{ number_format($kpis['aged_14_plus_count']) }}
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold text-rose-900 mp-tabular">
                    {{ $currency->format($kpis['aged_14_plus_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">7 to 13 Days</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 mp-tabular">
                        {{ number_format($kpis['aged_7_13_count']) }}
                    </span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ $currency->format($kpis['aged_7_13_usd'], null, true) }}
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Avg Age</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">
                    {{ number_format($kpis['avg_days_unmatched'], 1) }} days
                </div>
            </div>
        </section>

        {{-- Stacked Bar Chart by Settlement Partner --}}
        <section class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Aging by Settlement Partner ({{ $currencyMeta['code'] }})</h2>
                <div class="flex flex-wrap items-center gap-1.5">
                    @foreach (['all' => 'All', '0-2 Days' => '0-2d', '3-6 Days' => '3-6d', '7-13 Days' => '7-13d', '14+ Days' => '14+d'] as $bVal => $bLabel)
                        <button type="button"
                                @click="bucket = '{{ $bVal }}'"
                                :class="bucket === '{{ $bVal }}' ? 'bg-[#B92622] text-white' : 'bg-[#F7F7F7] text-slate-700 hover:bg-slate-200/80'"
                                class="px-2.5 py-1 rounded-lg text-xs font-semibold transition-colors cursor-pointer">
                            {{ $bLabel }}
                        </button>
                    @endforeach
                </div>
            </div>
            <div class="relative h-80">
                <canvas id="chart-recon-stacked"></canvas>
            </div>
        </section>

        {{-- Escalation Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Escalation Queue</h2>

                <div class="flex flex-wrap items-center gap-2.5">
                    <input type="text"
                           x-model="search"
                           placeholder="Search recon ID, customer, reason..."
                           class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-[#B92622] focus:outline-none">

                    <select x-model="partner" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Partners</option>
                        @foreach ($data['filters']['partners'] as $partnerName)
                            <option value="{{ $partnerName }}">{{ $partnerName }}</option>
                        @endforeach
                    </select>

                    <select x-model="status" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Statuses</option>
                        @foreach ($data['filters']['statuses'] as $st)
                            <option value="{{ $st }}">{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Recon ID / Value Date</th>
                            <th class="px-5 py-3.5">Partner &amp; Rail</th>
                            <th class="px-5 py-3.5">Customer ID</th>
                            <th class="px-5 py-3.5">Break Reason</th>
                            <th class="px-5 py-3.5 text-center">Age</th>
                            <th class="px-5 py-3.5 text-right">Exposure ({{ $currencyMeta['code'] }})</th>
                            <th class="px-5 py-3.5">Status</th>
                            @if ($canEdit)
                                <th class="px-5 py-3.5 text-right">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach (array_slice($data['rows'], 0, 90) as $row)
                            @php
                                $reconId = (string) ($row['recon_id'] ?? '');
                                $masked = $pii->maskIdentifier((string) ($row['customer_id'] ?? ''));
                                $rowBucket = (string) ($row['aging_bucket'] ?? '0-2 Days');
                                $rowPartner = (string) ($row['settlement_partner'] ?? '');
                                $st = (string) ($row['status'] ?? 'Pending Match');
                                $searchKey = strtolower($reconId.' '.$rowPartner.' '.$masked.' '.($row['break_reason'] ?? '').' '.($row['country'] ?? ''));
                            @endphp
                            <tr x-show="(bucket === 'all' || bucket === @js($rowBucket)) && (partner === 'all' || partner === @js($rowPartner)) && (status === 'all' || status === @js($st)) && (@js($searchKey).includes(search.toLowerCase()))"
                                data-inspect-type="recon"
                                data-inspect-id="{{ $reconId }}"
                                class="cursor-pointer {{ $rowBucket === '14+ Days' ? 'bg-rose-50/40 hover:bg-rose-50/80' : 'hover:bg-[#FFF2F1]/45' }} transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-mono text-xs font-semibold text-[#221D1B]">{{ $reconId }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $row['value_date'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-semibold text-[#221D1B]">{{ $rowPartner }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $row['country'] ?? '' }} / {{ $row['channel'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap font-mono text-xs text-slate-700">
                                    {{ $masked }}
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-700 font-medium">
                                    {{ $row['break_reason'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-center">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-bold {{ $rowBucket === '14+ Days' ? 'bg-rose-600 text-white' : ($rowBucket === '7-13 Days' ? 'bg-amber-100 text-amber-900' : 'bg-[#FFF2F1] text-[#B92622]') }}">
                                        {{ (int) ($row['days_unmatched'] ?? 0) }}d
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold text-[#221D1B]">
                                    {{ $currency->format($row['amount_usd'] ?? 0) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $st === 'Resolved' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : (str_contains($st, 'Critical') || $st === 'Escalated' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-slate-100 text-slate-700 border border-slate-200') }}">
                                        {{ $st }}
                                    </span>
                                </td>
                                @if ($canEdit)
                                    <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                        <div class="inline-flex items-center gap-1">
                                            <form method="POST" action="{{ route('reconciliation.aging.status', $reconId) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="Critical Escalation">
                                                <button type="submit" class="px-2 py-1 rounded-md text-[11px] font-semibold bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 transition-colors cursor-pointer">
                                                    Escalate
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('reconciliation.aging.status', $reconId) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="Resolved">
                                                <button type="submit" class="px-2 py-1 rounded-md text-[11px] font-semibold bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border border-emerald-200 transition-colors cursor-pointer">
                                                    Resolve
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
        </section>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (!window.Chart) return;

            const fxRate = @json($fxRate);
            const symbol = @json($symbol);
            const labels = @json($data['charts']['partner_labels']);
            const stacked = @json($data['charts']['stacked_usd']);

            const scale = (arr) => (arr || []).map((v) => Number((v * fxRate).toFixed(2)));
            const formatVal = (v) => {
                const n = Number(v);
                if (Math.abs(n) >= 1e9) return `${symbol}${(n / 1e9).toFixed(2)}B`;
                if (Math.abs(n) >= 1e6) return `${symbol}${(n / 1e6).toFixed(2)}M`;
                if (Math.abs(n) >= 1e3) return `${symbol}${(n / 1e3).toFixed(1)}K`;
                return `${symbol}${n.toFixed(0)}`;
            };

            const ctx = document.getElementById('chart-recon-stacked');
            if (!ctx) return;

            new window.Chart(ctx, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [
                        { label: '0-2 Days', data: scale(stacked['0-2 Days']), backgroundColor: '#7DD3FC', borderRadius: 3 },
                        { label: '3-6 Days', data: scale(stacked['3-6 Days']), backgroundColor: '#B92622', borderRadius: 3 },
                        { label: '7-13 Days', data: scale(stacked['7-13 Days']), backgroundColor: '#B92622', borderRadius: 3 },
                        { label: '14+ Days', data: scale(stacked['14+ Days']), backgroundColor: '#2B1919', borderRadius: 4 },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { position: 'bottom', labels: { font: { size: 11, weight: '600' }, color: '#334155' } },
                        tooltip: {
                            backgroundColor: '#221D1B',
                            callbacks: { label: (c) => `${c.dataset.label}: ${formatVal(c.parsed.y)}` },
                        },
                    },
                    scales: {
                        x: { stacked: true, grid: { display: false }, ticks: { color: '#0F172A', font: { size: 11, weight: '600' } } },
                        y: { stacked: true, grid: { color: '#F1F5F9' }, ticks: { color: '#64748B', callback: formatVal } },
                    },
                },
            });
        });
    </script>
@endpush
