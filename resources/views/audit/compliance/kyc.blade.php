@extends('layouts.app')

@section('title', 'KYC & AML Exceptions')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
        $fxRate = (float) $currencyMeta['rate'];
        $symbol = $currencyMeta['symbol'];
        $canEdit = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6" x-data="{ search: '', docStatus: 'all', country: 'all', tier: 'all' }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                KYC &amp; AML Exceptions
            </h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Consolidates customer due diligence breaches across Tier 1 limit overruns, expired IDs, and missing verification files for regulatory compliance oversight.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('compliance.gl-doa') }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    GL &amp; DOA &rarr;
                </a>
                <a href="{{ route('compliance.kyc.export') }}" class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Hero KPI Row --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Tier 1 &gt; $1,000</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white/10 text-[#F9E8E4] mp-tabular">{{ $kpis['open_breaches'] }} open</span>
                </div>
                <div class="mt-3 text-3xl font-bold mp-tabular">{{ number_format($kpis['tier1_over_1000']) }}</div>
                <div class="mt-1 text-xs text-slate-300 mp-tabular">{{ $currency->format($kpis['total_exposure_usd'], null, true) }} total flow</div>
            </div>

            <div class="rounded-2xl bg-rose-50/70 p-5 shadow-sm border border-rose-200">
                <div class="text-xs font-semibold uppercase tracking-wider text-rose-700">Missing_ID</div>
                <div class="mt-3 text-3xl font-bold text-rose-900 mp-tabular">{{ number_format($kpis['missing_id_count']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-amber-700">Expired_Doc</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['expired_doc_count']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Breaches</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['total_breaches']) }}</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Exceptions by Document Status</h2>
                <div class="relative h-64">
                    <canvas id="chart-kyc-doc"></canvas>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Breach Exposure by Country ({{ $currencyMeta['code'] }})</h2>
                <div class="relative h-64">
                    <canvas id="chart-kyc-country"></canvas>
                </div>
            </div>
        </section>

        {{-- Evidence Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">KYC Breach Register</h2>

                <div class="flex flex-wrap items-center gap-2.5">
                    <input type="text" x-model="search" placeholder="Search breach ID, customer, country..." class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs focus:border-[#B92622] focus:outline-none">
                    <select x-model="docStatus" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Doc Statuses</option>
                        @foreach ($data['filters']['doc_statuses'] as $doc)
                            <option value="{{ $doc }}">{{ $doc }}</option>
                        @endforeach
                    </select>
                    <select x-model="tier" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Tiers</option>
                        <option value="Tier 1">Tier 1</option>
                        <option value="Tier 2">Tier 2</option>
                    </select>
                    <select x-model="country" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Countries</option>
                        @foreach ($data['filters']['countries'] as $ctry)
                            <option value="{{ $ctry }}">{{ $ctry }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Breach ID / Date</th>
                            <th class="px-5 py-3.5">Customer (PII Safe)</th>
                            <th class="px-5 py-3.5">Tier &amp; Doc Status</th>
                            <th class="px-5 py-3.5 text-right">Txn Amount</th>
                            <th class="px-5 py-3.5 text-right">Tier Limit</th>
                            <th class="px-5 py-3.5">Status</th>
                            @if ($canEdit)
                                <th class="px-5 py-3.5 text-right">Action</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach (array_slice($data['rows'], 0, 80) as $row)
                            @php
                                $id = (string) ($row['breach_id'] ?? '');
                                $maskedId = $pii->maskIdentifier((string) ($row['customer_id'] ?? ''));
                                $maskedEmail = $pii->maskEmail((string) ($row['customer_email'] ?? ''));
                                $doc = (string) ($row['doc_status'] ?? '');
                                $st = (string) ($row['status'] ?? 'Open');
                                $searchKey = strtolower($id.' '.$maskedId.' '.$maskedEmail.' '.($row['country'] ?? '').' '.$doc);
                            @endphp
                            <tr x-show="(docStatus === 'all' || docStatus === @js($doc)) && (tier === 'all' || tier === @js($row['kyc_tier'] ?? '')) && (country === 'all' || country === @js($row['country'] ?? '')) && (@js($searchKey).includes(search.toLowerCase()))"
                                data-inspect-type="kyc"
                                data-inspect-id="{{ $id }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-mono text-xs font-semibold text-[#221D1B]">{{ $id }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $row['breach_date'] ?? '' }} / {{ $row['country'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-mono text-xs text-slate-800">{{ $maskedId }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $maskedEmail }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="text-xs font-semibold text-[#221D1B]">{{ $row['kyc_tier'] ?? '' }}</div>
                                    <span class="inline-flex mt-0.5 px-2 py-0.5 rounded text-[11px] font-semibold {{ in_array($doc, ['Missing_ID', 'Sanctions_Review'], true) ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                        {{ str_replace('_', ' ', $doc) }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold text-rose-700">
                                    {{ $currency->format($row['txn_amount_usd'] ?? 0) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right text-slate-600">
                                    {{ $currency->format($row['tier_limit_usd'] ?? 0) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $st === 'Remediated' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : ($st === 'Account Restricted' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-slate-100 text-slate-700 border border-slate-200') }}">
                                        {{ $st }}
                                    </span>
                                </td>
                                @if ($canEdit)
                                    <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                        <div class="inline-flex items-center gap-1">
                                            <form method="POST" action="{{ route('compliance.kyc.status', $id) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="Account Restricted">
                                                <button type="submit" class="px-2 py-1 rounded-md text-[11px] font-semibold bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 transition-colors cursor-pointer">
                                                    Restrict
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('compliance.kyc.status', $id) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="Remediated">
                                                <button type="submit" class="px-2 py-1 rounded-md text-[11px] font-semibold bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border border-emerald-200 transition-colors cursor-pointer">
                                                    Remediate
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

            const docCtx = document.getElementById('chart-kyc-doc');
            if (docCtx) {
                new window.Chart(docCtx, {
                    type: 'doughnut',
                    data: {
                        labels: @json($data['charts']['doc_labels']),
                        datasets: [{
                            data: @json($data['charts']['doc_counts']),
                            backgroundColor: ['#DC2626', '#F59E0B', '#B92622', '#2B1919'],
                            borderWidth: 2,
                            borderColor: '#FFFFFF',
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '60%',
                        plugins: { legend: { position: 'bottom', labels: { font: { size: 11, weight: '600' } } } },
                    },
                });
            }

            const ctryCtx = document.getElementById('chart-kyc-country');
            if (ctryCtx) {
                const formatVal = (v) => `${symbol}${Number(v) >= 1e6 ? (Number(v) / 1e6).toFixed(2) + 'M' : (Number(v) / 1e3).toFixed(1) + 'K'}`;
                new window.Chart(ctryCtx, {
                    type: 'bar',
                    data: {
                        labels: @json($data['charts']['country_labels']),
                        datasets: [{
                            label: 'Breached Flow',
                            data: @json($data['charts']['country_usd']).map((v) => Number((v * fxRate).toFixed(2))),
                            backgroundColor: '#B92622',
                            borderRadius: 6,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { display: false }, ticks: { font: { size: 11, weight: '600' } } },
                            y: { grid: { color: '#F1F5F9' }, ticks: { callback: formatVal } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
