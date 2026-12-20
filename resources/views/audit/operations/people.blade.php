@extends('layouts.app')

@section('title', 'People & Reward Review')

@section('content')
    @php
        $kpis = $data['kpis'];
        $currencyMeta = $auditContext['currency'];
    @endphp

    <div class="space-y-6" x-data="{ search: '', category: 'all', department: 'all', anomaliesOnly: true }">
        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                People &amp; Reward Review
            </h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Audits payroll records and staff governance controls to flag ghost worker indicators, unauthorized salary spikes, and overdue mandatory compliance training.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('operations.uptime') }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    &larr; Channel Uptime
                </a>
                <a href="{{ route('operations.people.export') }}" class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors">
                    Export CSV
                </a>
            </div>
        </div>

        @include('audit.remediation.partials.tabs')

        {{-- Hero KPI Row --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Flagged Payroll</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-white/10 text-[#F9E8E4] mp-tabular">{{ $kpis['total_reviewed'] }} staff</span>
                </div>
                <div class="mt-3 text-3xl font-bold mp-tabular">{{ $currency->format($kpis['flagged_payroll_usd'], null, true) }}</div>
            </div>

            <div class="rounded-2xl bg-rose-50/70 p-5 shadow-sm border border-rose-200">
                <div class="text-xs font-semibold uppercase tracking-wider text-rose-700">Ghost Worker / Bank Flags</div>
                <div class="mt-3 text-3xl font-bold text-rose-900 mp-tabular">{{ number_format($kpis['ghost_workers']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-amber-700">Unauthorized Salary Spikes</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['salary_spikes']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Training Completion</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200 mp-tabular">{{ $kpis['overdue_training'] }} overdue</span>
                </div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['avg_training_pct'], 1) }}%</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Training Completion by Department (%)</h2>
                <div class="relative h-64">
                    <canvas id="chart-hr-training"></canvas>
                </div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <h2 class="text-sm font-bold text-[#221D1B] mb-3">Findings Breakdown</h2>
                <div class="relative h-64">
                    <canvas id="chart-hr-categories"></canvas>
                </div>
            </div>
        </section>

        {{-- Payroll Audit Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Payroll Audit Ledger</h2>

                <div class="flex flex-wrap items-center gap-3">
                    <input type="text" x-model="search" placeholder="Search employee, dept, country..." class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs focus:border-[#B92622] focus:outline-none">
                    <select x-model="category" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Categories</option>
                        @foreach ($data['filters']['categories'] as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                    <select x-model="department" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Departments</option>
                        @foreach ($data['filters']['departments'] as $dept)
                            <option value="{{ $dept }}">{{ $dept }}</option>
                        @endforeach
                    </select>
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-rose-700 cursor-pointer select-none">
                        <input type="checkbox" x-model="anomaliesOnly" class="rounded border-rose-300 text-rose-600">
                        <span>Anomalies only</span>
                    </label>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Employee (PII Safe)</th>
                            <th class="px-5 py-3.5">Department / Country</th>
                            <th class="px-5 py-3.5">Audit Category</th>
                            <th class="px-5 py-3.5 text-right">Salary ({{ $currencyMeta['code'] }})</th>
                            <th class="px-5 py-3.5 text-right">Variance</th>
                            <th class="px-5 py-3.5 text-right">Training %</th>
                            <th class="px-5 py-3.5 text-right">Severity</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach (array_slice($data['rows'], 0, 90) as $row)
                            @php
                                $cat = (string) ($row['exception_category'] ?? 'Compliant');
                                $isAnomaly = $cat !== 'Compliant';
                                $sev = (string) ($row['severity'] ?? 'Low');
                                $maskedEmpId = $pii->maskIdentifier((string) ($row['employee_id'] ?? ''));
                                $maskedName = $pii->maskName((string) ($row['employee_name'] ?? ''));
                                $searchKey = strtolower($maskedEmpId.' '.$maskedName.' '.($row['department'] ?? '').' '.($row['country'] ?? '').' '.$cat);
                            @endphp
                            <tr x-show="(!anomaliesOnly || {{ $isAnomaly ? 'true' : 'false' }}) && (category === 'all' || category === @js($cat)) && (department === 'all' || department === @js($row['department'] ?? '')) && (@js($searchKey).includes(search.toLowerCase()))"
                                data-inspect-type="payroll"
                                data-inspect-id="{{ $row['review_id'] ?? '' }}"
                                class="cursor-pointer {{ $sev === 'Critical' ? 'bg-rose-50/45 hover:bg-rose-50/80' : 'hover:bg-[#FFF2F1]/45' }} transition-colors">
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-semibold text-[#221D1B]">{{ $maskedName }}</div>
                                    <div class="font-mono text-[11px] text-slate-400">{{ $maskedEmpId }} / {{ $row['review_month'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="font-medium text-slate-800">{{ $row['department'] ?? '' }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $row['country'] ?? '' }} ({{ $row['job_grade'] ?? '' }})</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $sev === 'Critical' ? 'bg-rose-600 text-white' : ($isAnomaly ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200') }}">
                                        {{ $cat }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-semibold text-[#221D1B]">
                                    {{ $currency->format($row['base_salary_usd'] ?? 0) }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-bold {{ ((float) ($row['salary_variance_pct'] ?? 0)) >= 20 ? 'text-rose-700' : 'text-slate-600' }}">
                                    {{ ((float) ($row['salary_variance_pct'] ?? 0)) >= 0 ? '+' : '' }}{{ number_format((float) ($row['salary_variance_pct'] ?? 0), 1) }}%
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right font-semibold {{ ((float) ($row['training_completion_pct'] ?? 100)) < 80 ? 'text-rose-700' : 'text-emerald-700' }}">
                                    {{ number_format((float) ($row['training_completion_pct'] ?? 100), 0) }}%
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $sev === 'Critical' ? 'bg-rose-100 text-rose-800' : ($sev === 'High' ? 'bg-amber-100 text-amber-900' : 'bg-slate-100 text-slate-700') }}">
                                        {{ $sev }}
                                    </span>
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

            const trainCtx = document.getElementById('chart-hr-training');
            if (trainCtx) {
                const values = @json($data['charts']['dept_completion_pct']);
                new window.Chart(trainCtx, {
                    type: 'bar',
                    data: {
                        labels: @json($data['charts']['dept_labels']),
                        datasets: [{
                            label: 'Completion %',
                            data: values,
                            backgroundColor: values.map((v) => (v < 80 ? '#DC2626' : '#B92622')),
                            borderRadius: 6,
                        }],
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { max: 100, grid: { color: '#F1F5F9' }, ticks: { callback: (v) => `${v}%` } },
                            y: { grid: { display: false }, ticks: { font: { size: 11, weight: '600' } } },
                        },
                    },
                });
            }

            const catCtx = document.getElementById('chart-hr-categories');
            if (catCtx) {
                new window.Chart(catCtx, {
                    type: 'doughnut',
                    data: {
                        labels: @json($data['charts']['category_labels']),
                        datasets: [{
                            data: @json($data['charts']['category_counts']),
                            backgroundColor: ['#B92622', '#F59E0B', '#DC2626', '#2B1919', '#EF4444', '#10B981'],
                            borderWidth: 2,
                            borderColor: '#FFFFFF',
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '58%',
                        plugins: { legend: { position: 'bottom', labels: { font: { size: 11, weight: '600' } } } },
                    },
                });
            }
        });
    </script>
@endpush
