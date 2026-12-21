@extends('layouts.app')

@section('title', 'GL & Delegation of Authority (DOA)')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
        $fxRate = (float) $currencyMeta['rate'];
        $symbol = $currencyMeta['symbol'];
        $canEdit = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6" x-data="{ search: '', exceptionType: 'all', selfOnly: false }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                    GL &amp; Delegation of Authority (DOA)
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    {{-- Hidden for demo: <a href="{{ route('compliance.expired-documents') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Expired Docs</a> --}}
                    <a href="{{ route('compliance.incomplete-verification') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Incomplete KYC</a>
                    <a href="{{ route('compliance.gl-doa') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Policy Violations</a>
                    <a href="{{ route('compliance.card-expiration') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Card Expiration</a>
                    <a href="{{ route('compliance.card-usage') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Card Usage</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Audits core ledger journal entries against Delegation of Authority limits, flagging unauthorized approvals exceeding manager thresholds and self-approved postings.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('compliance.kyc') }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    &larr; KYC/AML
                </a>
                <a href="{{ route('compliance.gl-doa.export') }}" class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        {{-- Hero KPI Row --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Excess Over DOA</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white/10 text-[#F9E8E4] mp-tabular">{{ $kpis['total_exceptions'] }} journals</span>
                </div>
                <div class="mt-3 text-3xl font-bold mp-tabular">{{ $currency->format($kpis['total_excess_usd'], null, true) }}</div>
            </div>

            <div class="rounded-2xl bg-rose-50/70 p-5 shadow-sm border border-rose-200">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-rose-700">Self-Approved GLs</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-600 text-white">SoD</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-rose-900 mp-tabular">{{ number_format($kpis['self_approved_count']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Over Limit</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['limit_exceeded_count']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Critical</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['critical_count']) }}</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Exceptions by Violation Type</h2>
                <div class="relative h-64">
                    <canvas id="chart-gl-types"></canvas>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Excess Value by Approver Level ({{ $currencyMeta['code'] }})</h2>
                <div class="relative h-64">
                    <canvas id="chart-gl-levels"></canvas>
                </div>
            </div>
        </section>

        {{-- Evidence Ledger --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Flagged GL Journals</h2>

                <div class="flex flex-wrap items-center gap-3">
                    <input type="text" x-model="search" placeholder="Search journal, GL account, staff..." class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs focus:border-[#B92622] focus:outline-none">
                    <select x-model="exceptionType" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Violation Types</option>
                        @foreach ($data['filters']['types'] as $t)
                            <option value="{{ $t }}">{{ $t }}</option>
                        @endforeach
                    </select>
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-rose-700 cursor-pointer select-none">
                        <input type="checkbox" x-model="selfOnly" class="rounded border-rose-300 text-rose-600 focus:ring-rose-500">
                        <span>Self-approvals only</span>
                    </label>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Journal / Date</th>
                            <th class="px-5 py-3.5">GL Account</th>
                            <th class="px-5 py-3.5">Preparer &rarr; Approver</th>
                            <th class="px-5 py-3.5">Violation</th>
                            <th class="px-5 py-3.5 text-right">Amount / Limit</th>
                            <th class="px-5 py-3.5 text-right">Excess</th>
                            <th class="px-5 py-3.5">Status</th>
                            @if ($canEdit)
                                <th class="px-5 py-3.5 text-right">Action</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach (array_slice($data['rows'], 0, 80) as $row)
                            @php
                                $id = (string) ($row['exception_id'] ?? '');
                                $isSelf = (bool) ($row['is_self_approved'] ?? false);
                                $prepName = $pii->maskName((string) ($row['preparer_name'] ?? ''));
                                $appName = $pii->maskName((string) ($row['approver_name'] ?? ''));
                                $type = (string) ($row['exception_type'] ?? '');
                                $st = (string) ($row['status'] ?? 'Open');
                                $searchKey = strtolower($id.' '.($row['journal_ref'] ?? '').' '.($row['gl_account'] ?? '').' '.$prepName.' '.$appName.' '.($row['country'] ?? ''));
                            @endphp
                            <tr x-show="(!selfOnly || {{ $isSelf ? 'true' : 'false' }}) && (exceptionType === 'all' || exceptionType === @js($type)) && (@js($searchKey).includes(search.toLowerCase()))"
                                data-inspect-type="gl_doa"
                                data-inspect-id="{{ $id }}"
                                class="cursor-pointer {{ $isSelf ? 'bg-rose-50/50 hover:bg-rose-50/85' : 'hover:bg-[#FFF2F1]/45' }} transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-mono text-xs font-semibold text-[#221D1B]">{{ $row['journal_ref'] ?? '' }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $row['posting_date'] ?? '' }} / {{ $row['country'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 text-xs font-medium text-slate-800 max-w-xs truncate">
                                    {{ $row['gl_account'] ?? '' }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-xs">
                                    <div class="font-semibold text-slate-800">{{ $prepName }} &rarr; {{ $appName }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $row['approver_level'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $isSelf ? 'bg-rose-600 text-white' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                        {{ $type }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                    <div class="font-bold text-[#221D1B]">{{ $currency->format($row['amount_usd'] ?? 0, null, true) }}</div>
                                    <div class="text-[11px] text-slate-400">Limit {{ $currency->format($row['doa_limit_usd'] ?? 0, null, true) }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold {{ ((float) ($row['excess_amount_usd'] ?? 0)) > 0 ? 'text-rose-700' : 'text-slate-400' }}">
                                    {{ $currency->format($row['excess_amount_usd'] ?? 0, null, true) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $st === 'Remediated' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : ($st === 'Escalated' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-slate-100 text-slate-700') }}">
                                        {{ $st }}
                                    </span>
                                </td>
                                @if ($canEdit)
                                    <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                        <div class="inline-flex items-center gap-1">
                                            <form method="POST" action="{{ route('compliance.gl-doa.status', $id) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="Escalated">
                                                <button type="submit" class="px-2 py-1 rounded-md text-[11px] font-semibold bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 cursor-pointer">Escalate</button>
                                            </form>
                                            <form method="POST" action="{{ route('compliance.gl-doa.status', $id) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="status" value="Remediated">
                                                <button type="submit" class="px-2 py-1 rounded-md text-[11px] font-semibold bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border border-emerald-200 cursor-pointer">Close</button>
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

            const typeCtx = document.getElementById('chart-gl-types');
            if (typeCtx) {
                new window.Chart(typeCtx, {
                    type: 'bar',
                    data: {
                        labels: @json($data['charts']['type_labels']),
                        datasets: [{
                            label: 'Exceptions',
                            data: @json($data['charts']['type_counts']),
                            backgroundColor: ['#DC2626', '#B92622', '#2B1919', '#64748B'],
                            borderRadius: 6,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { display: false }, ticks: { font: { size: 11, weight: '600' } } },
                            y: { grid: { color: '#F1F5F9' } },
                        },
                    },
                });
            }

            const levelCtx = document.getElementById('chart-gl-levels');
            if (levelCtx) {
                const formatVal = (v) => `${symbol}${Number(v) >= 1e6 ? (Number(v) / 1e6).toFixed(2) + 'M' : (Number(v) / 1e3).toFixed(1) + 'K'}`;
                new window.Chart(levelCtx, {
                    type: 'bar',
                    data: {
                        labels: @json($data['charts']['level_labels']),
                        datasets: [{
                            label: 'Excess Over Limit',
                            data: @json($data['charts']['level_excess_usd']).map((v) => Number((v * fxRate).toFixed(2))),
                            backgroundColor: '#2B1919',
                            borderRadius: 6,
                        }],
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { color: '#F1F5F9' }, ticks: { callback: formatVal } },
                            y: { grid: { display: false }, ticks: { font: { size: 11, weight: '600' } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
