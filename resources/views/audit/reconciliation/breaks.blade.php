@extends('layouts.app')

@section('title', 'Partner Settlement Breaks')

@section('content')
    @php
        $currencyMeta = $auditContext['currency'];
        $fxRate = (float) $currencyMeta['rate'];
        $symbol = $currencyMeta['symbol'];
    @endphp

    <div class="space-y-6" x-data="{ selectedPartner: @js($initialPartner) }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    Partner Settlement Breaks
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    <a href="{{ route('reconciliation.aging') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Aging</a>
                    <a href="{{ route('reconciliation.breaks') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Unmatched</a>
                    <a href="{{ route('reconciliation.differences') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Differences</a>
                    <a href="{{ route('reconciliation.fee-recon') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Fee Recon</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Lists individual unsettled and unmatched payment transactions alongside clearing partners, amounts, and days outstanding for operational follow-up and clearance.</p>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('reconciliation.aging') }}"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    &larr; Aging
                </a>
                <a href="{{ route('reconciliation.aging.export') }}"
                   class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Partner Scorecard Grid --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            @foreach ($data['partners'] as $partner)
                <button type="button"
                        @click="selectedPartner = selectedPartner === @js($partner['partner']) ? 'all' : @js($partner['partner'])"
                        :class="selectedPartner === @js($partner['partner']) ? 'ring-2 ring-[#B92622] border-[#B92622]' : 'border-slate-100 hover:border-[#B92622]/40'"
                        class="text-left rounded-2xl bg-white p-5 shadow-sm border transition-all cursor-pointer">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-bold text-[#221D1B]">{{ $partner['partner'] }}</span>
                        <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-700 mp-tabular">
                            {{ number_format($partner['share_pct'], 1) }}%
                        </span>
                    </div>
                    <div class="mt-3 text-2xl font-bold text-[#221D1B] mp-tabular">
                        {{ $currency->format($partner['total_usd'], null, true) }}
                    </div>
                    <div class="mt-2 flex items-center justify-between text-xs">
                        <span class="text-slate-500 mp-tabular">{{ number_format($partner['total_count']) }} breaks</span>
                        <span class="font-semibold text-rose-700 mp-tabular">{{ $partner['aged_14_plus_count'] }} aged 14+d</span>
                    </div>
                </button>
            @endforeach
        </section>

        {{-- Break Reason Attribution Chart --}}
        <section class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
            <h2 class="text-sm font-bold text-[#221D1B] mb-3">Break Exposure by Root Cause ({{ $currencyMeta['code'] }})</h2>
            <div class="relative h-64">
                <canvas id="chart-break-reasons"></canvas>
            </div>
        </section>

        {{-- Filtered Partner Breaks Ledger --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Partner Break Ledger</h2>
                <button type="button"
                        x-show="selectedPartner !== 'all'"
                        @click="selectedPartner = 'all'"
                        class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold text-slate-700 cursor-pointer">
                    Clear Partner Filter (<span x-text="selectedPartner"></span>)
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Recon ID</th>
                            <th class="px-5 py-3.5">Partner</th>
                            <th class="px-5 py-3.5">Customer ID</th>
                            <th class="px-5 py-3.5">Root Cause</th>
                            <th class="px-5 py-3.5 text-center">Aging Bucket</th>
                            <th class="px-5 py-3.5 text-right">Amount ({{ $currencyMeta['code'] }})</th>
                            <th class="px-5 py-3.5 text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach (array_slice($data['rows'], 0, 75) as $row)
                            <tr x-show="selectedPartner === 'all' || selectedPartner === @js($row['settlement_partner'] ?? '')"
                                data-inspect-type="recon"
                                data-inspect-id="{{ $row['recon_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap font-mono text-xs font-semibold text-[#221D1B]">
                                    {{ $row['recon_id'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap font-semibold text-slate-800">
                                    {{ $row['settlement_partner'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap font-mono text-xs text-slate-700">
                                    {{ $pii->maskIdentifier((string) ($row['customer_id'] ?? '')) }}
                                </td>
                                <td class="px-5 py-3.5 text-xs text-slate-700 font-medium">
                                    {{ $row['break_reason'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-center">
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold {{ ($row['aging_bucket'] ?? '') === '14+ Days' ? 'bg-rose-600 text-white' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $row['aging_bucket'] ?? '' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold text-[#221D1B]">
                                    {{ $currency->format($row['amount_usd'] ?? 0) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right text-xs font-semibold text-slate-700">
                                    {{ $row['status'] ?? '' }}
                                </td>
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
            const labels = @json($data['charts']['reason_labels']);
            const values = @json($data['charts']['reason_usd']).map((v) => Number((v * fxRate).toFixed(2)));

            const formatVal = (v) => {
                const n = Number(v);
                if (Math.abs(n) >= 1e9) return `${symbol}${(n / 1e9).toFixed(2)}B`;
                if (Math.abs(n) >= 1e6) return `${symbol}${(n / 1e6).toFixed(2)}M`;
                if (Math.abs(n) >= 1e3) return `${symbol}${(n / 1e3).toFixed(1)}K`;
                return `${symbol}${n.toFixed(0)}`;
            };

            const ctx = document.getElementById('chart-break-reasons');
            if (!ctx) return;

            new window.Chart(ctx, {
                type: 'bar',
                data: {
                    labels,
                    datasets: [{
                        label: 'Exposure',
                        data: values,
                        backgroundColor: '#B92622',
                        borderRadius: 6,
                    }],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#221D1B',
                            callbacks: { label: (c) => `Exposure: ${formatVal(c.parsed.x)}` },
                        },
                    },
                    scales: {
                        x: { grid: { color: '#F1F5F9' }, ticks: { color: '#64748B', callback: formatVal } },
                        y: { grid: { display: false }, ticks: { color: '#0F172A', font: { size: 11, weight: '600' } } },
                    },
                },
            });
        });
    </script>
@endpush
