@extends('layouts.app')

@section('title', 'Incomplete Verification')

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
                    Incomplete Verification
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    {{-- Hidden for demo: <a href="{{ route('compliance.expired-documents') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Expired Docs</a> --}}
                    <a href="{{ route('compliance.incomplete-verification') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Incomplete KYC</a>
                    <a href="{{ route('compliance.gl-doa') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Policy Violations</a>
                    <a href="{{ route('compliance.card-expiration') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Card Expiration</a>
                    <a href="{{ route('compliance.card-usage') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Card Usage</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Identifies customers transacting with missing or incomplete KYC documentation and tier limit breaches so compliance teams can restrict or remediate accounts.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('compliance.kyc.export') }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Summarize Missing_ID and Tier 1 > $1,000 verification breaches in kyc_limit_breaches by country.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Incomplete KYC Exposure</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_exposure_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['total_cases']) }} breaches flagged</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Missing ID Cases</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ number_format($kpis['missing_id_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Unverified identity records</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Tier 1 &gt; $1,000 Breaches</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['tier1_over_1000']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Exceeded unverified wallet cap</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Open Queue</div>
                <div class="mt-3 text-3xl font-bold text-[#B92622] mp-tabular">{{ number_format($kpis['open_cases']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Top country: {{ $kpis['top_country'] }}</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Incomplete KYC Exposure by Country ({{ $currencyMeta['code'] }})</h2>
                    <span class="text-xs text-slate-400">KYC Compliance Register</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="incompleteCountryChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Breaches by KYC Tier</h2>
                    <span class="text-xs text-slate-500 mp-tabular">{{ number_format($kpis['total_cases']) }} cases</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="incompleteTierChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('compliance.incomplete-verification') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search ID, customer, flag..."
                       class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

                <select name="country" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Countries</option>
                    @foreach ($options['countries'] as $c)
                        <option value="{{ $c }}" @selected($filters['country'] === $c)>{{ $c }}</option>
                    @endforeach
                </select>

                <select name="kyc_tier" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Tiers</option>
                    @foreach ($options['tiers'] as $t)
                        <option value="{{ $t }}" @selected($filters['kyc_tier'] === $t)>{{ $t }}</option>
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
                    <a href="{{ route('compliance.incomplete-verification') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Breach ID</th>
                            <th class="px-5 py-3.5">Date</th>
                            <th class="px-5 py-3.5">Customer</th>
                            <th class="px-5 py-3.5">Country</th>
                            <th class="px-5 py-3.5">Tier / Doc</th>
                            <th class="px-5 py-3.5">Compliance Flag</th>
                            <th class="px-5 py-3.5 text-right">Amount</th>
                            <th class="px-5 py-3.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse (array_slice($rows, 0, 150) as $row)
                            @php
                                $status = (string) ($row['status'] ?? 'Open');
                                $badgeClass = match ($status) {
                                    'Remediated' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Account Restricted' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'Customer Contacted' => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                    default => 'bg-amber-50 text-amber-800 border-amber-200',
                                };
                            @endphp
                            <tr data-inspect-type="kyc"
                                data-inspect-id="{{ $row['breach_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['breach_id'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['breach_date'] ?? '' }}</td>
                                <td class="px-5 py-3 font-mono text-slate-700 whitespace-nowrap">{{ $pii->maskIdentifier((string) ($row['customer_id'] ?? '')) }}</td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap">{{ $row['country'] ?? '' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="font-medium text-[#B92622]">{{ $row['kyc_tier'] ?? '' }}</span>
                                    <span class="text-slate-400"> / </span>
                                    <span class="text-rose-700 font-semibold">{{ str_replace('_', ' ', (string) ($row['doc_status'] ?? '')) }}</span>
                                </td>
                                <td class="px-5 py-3 text-slate-700">{{ $row['breach_type'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format((float) ($row['txn_amount_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    @if ($canEdit && ! empty($row['breach_id']))
                                        <form method="POST" action="{{ route('compliance.kyc.status', $row['breach_id']) }}">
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
                                <td colspan="8" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No incomplete verification breaches match the selected filters.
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

            const cCtx = document.getElementById('incompleteCountryChart');
            if (cCtx && charts.country_labels.length > 0) {
                new window.Chart(cCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.country_labels,
                        datasets: [{
                            label: 'Exposure',
                            data: charts.country_usd.map(v => Number((v * rate).toFixed(2))),
                            backgroundColor: '#E11D48',
                            borderRadius: 6,
                            maxBarThickness: 36,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: {
                                grid: { color: '#F1F5F9' },
                                ticks: { callback: (v) => `${symbol}${Number(v).toLocaleString()}`, font: { size: 10 } },
                            },
                            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }

            const tCtx = document.getElementById('incompleteTierChart');
            if (tCtx && charts.tier_labels.length > 0) {
                new window.Chart(tCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.tier_labels,
                        datasets: [{
                            data: charts.tier_counts,
                            backgroundColor: ['#E11D48', '#B92622', '#D97757'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '66%',
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 14, font: { size: 11 } } } },
                    },
                });
            }
        });
    </script>
@endpush
