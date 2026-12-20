@extends('layouts.app')

@section('title', 'Data Governance')

@section('content')
    @php
        $kpis = $data['kpis'];
        $filters = $data['filters'];
        $options = $data['options'];
        $rows = $data['rows'];
        $canEdit = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">Data Governance</h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Catalogs governed audit data assets, business owners, classification tiers, retention standards, and quality scores supporting regulatory assurance.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('audit.data-governance.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Audit PII classification, retention policies, and pending attestations in data_governance_catalog.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        @include('audit.remediation.partials.tabs')

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Governed Data Sources</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">{{ number_format($kpis['total_assets']) }}</div>
                <div class="mt-2 text-xs text-slate-300">Audit Warehouse Inventory</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">PII &amp; Restricted Assets</div>
                <div class="mt-3 text-3xl font-bold text-[#B92622] mp-tabular">{{ number_format($kpis['pii_restricted_assets']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Protected by RBAC &amp; masking</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Masking Coverage</div>
                <div class="mt-3 text-3xl font-bold text-emerald-700 mp-tabular">{{ number_format($kpis['masking_coverage_pct'], 1) }}%</div>
                <div class="mt-2 text-xs text-slate-500 mp-tabular">{{ number_format($kpis['masked_assets']) }} assets with PII masking</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Attestation Review Due</div>
                <div class="mt-3 text-3xl font-bold {{ $kpis['review_due_count'] > 0 ? 'text-amber-700' : 'text-emerald-700' }} mp-tabular">
                    {{ number_format($kpis['review_due_count']) }}
                </div>
                <div class="mt-2 text-xs text-slate-500">Assets requiring owner sign-off</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">PII Classification Mix</h2>
                    <span class="text-xs text-slate-400">Data Governance Register</span>
                </div>
                <div class="mt-4 h-60 flex items-center justify-center">
                    <canvas id="govClassChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Cataloged Assets by Domain</h2>
                    <span class="text-xs text-slate-500">Ownership inventory</span>
                </div>
                <div class="mt-4 h-60">
                    <canvas id="govDomainChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('audit.data-governance') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Search table, owner..." class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <select name="domain" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Domains</option>
                    @foreach ($options['domains'] as $d)
                        <option value="{{ $d }}" @selected($filters['domain'] === $d)>{{ $d }}</option>
                    @endforeach
                </select>
                <select name="pii_classification" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Classifications</option>
                    @foreach ($options['classifications'] as $cls)
                        <option value="{{ $cls }}" @selected($filters['pii_classification'] === $cls)>{{ $cls }}</option>
                    @endforeach
                </select>
                <select name="compliance_status" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Statuses</option>
                    @foreach ($options['statuses'] as $st)
                        <option value="{{ $st }}" @selected($filters['compliance_status'] === $st)>{{ $st }}</option>
                    @endforeach
                </select>
                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold cursor-pointer">Apply</button>
                    <a href="{{ route('audit.data-governance') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Asset</th>
                            <th class="px-5 py-3.5">Domain &amp; Owner</th>
                            <th class="px-5 py-3.5">Classification</th>
                            <th class="px-5 py-3.5 text-right">Retention</th>
                            <th class="px-5 py-3.5">PII Masking</th>
                            <th class="px-5 py-3.5">Last Attested</th>
                            <th class="px-5 py-3.5">Status / Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $status = (string) ($row['compliance_status'] ?? 'Compliant');
                                $masked = filter_var($row['masking_enforced'] ?? false, FILTER_VALIDATE_BOOL);
                            @endphp
                            <tr data-inspect-type="governance"
                                data-inspect-id="{{ $row['asset_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <div class="font-semibold text-[#221D1B]">{{ ucwords(str_replace('_', ' ', (string) ($row['table_name'] ?? ''))) }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $row['asset_id'] ?? '' }} | {{ ($row['asset_type'] ?? '') === 'VIEW' ? 'Live Report' : 'Ledger' }}</div>
                                </td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <div class="font-medium text-[#B92622]">{{ $row['domain'] ?? '' }}</div>
                                    <div class="text-[11px] text-slate-600">{{ $row['data_owner'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-700">{{ $row['pii_classification'] ?? '' }}</span>
                                </td>
                                <td class="px-5 py-3 text-right text-slate-700 mp-tabular whitespace-nowrap">{{ number_format((int) ($row['retention_days'] ?? 0)) }} days</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-semibold {{ $masked ? 'bg-[#FFF2F1] text-[#B92622]' : 'bg-slate-100 text-slate-500' }}">
                                        {{ $masked ? 'Enforced' : 'Not Required' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['last_attested_at'] ?? '' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    @if ($status === 'Compliant')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold border bg-emerald-50 text-emerald-700 border-emerald-200">
                                            Compliant
                                        </span>
                                    @elseif ($canEdit && ! empty($row['asset_id']))
                                        <form method="POST" action="{{ route('audit.data-governance.attest', $row['asset_id']) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="px-3 py-1 rounded-lg bg-[#B92622] hover:bg-[#971E18] text-white text-[11px] font-semibold cursor-pointer">
                                                Attest Now
                                            </button>
                                        </form>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold border bg-amber-50 text-amber-800 border-amber-200">
                                            {{ $status }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">No data governance catalog records match the selected filters.</td>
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

            const cCtx = document.getElementById('govClassChart');
            if (cCtx && charts.class_labels.length > 0) {
                new window.Chart(cCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.class_labels,
                        datasets: [{ data: charts.class_counts, backgroundColor: ['#E11D48', '#B92622', '#B92622', '#64748B'], borderWidth: 0 }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '65%',
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 12, font: { size: 11 } } } },
                    },
                });
            }

            const dCtx = document.getElementById('govDomainChart');
            if (dCtx && charts.domain_labels.length > 0) {
                new window.Chart(dCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.domain_labels,
                        datasets: [{ label: 'Assets', data: charts.domain_counts, backgroundColor: '#2B1919', borderRadius: 6, maxBarThickness: 36 }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { grid: { color: '#F1F5F9' }, ticks: { font: { size: 11 } } },
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } },
                        },
                    },
                });
            }
        });
    </script>
@endpush
