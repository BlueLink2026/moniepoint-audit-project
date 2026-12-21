@extends('layouts.app')

@section('title', 'Card Usage Exceptions')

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
                    Card Usage Exceptions
                </h1>
                <div class="inline-flex flex-wrap items-center rounded-xl bg-white border border-slate-200 p-0.5 text-xs font-semibold">
                    {{-- Hidden for demo: <a href="{{ route('compliance.expired-documents') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Expired Docs</a> --}}
                    <a href="{{ route('compliance.incomplete-verification') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Incomplete KYC</a>
                    <a href="{{ route('compliance.gl-doa') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Policy Violations</a>
                    <a href="{{ route('compliance.card-expiration') }}" class="px-3 py-1.5 rounded-lg text-slate-600 hover:text-[#221D1B]">Card Expiration</a>
                    <a href="{{ route('compliance.card-usage') }}" class="px-3 py-1.5 rounded-lg bg-[#B92622] text-white">Card Usage</a>
                </div>
            </div>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Captures policy breaches involving card transactions attempted on expired, blocked, or velocity-violating cards, displaying exception severity and case disposition.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('compliance.card-usage.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Summarize Critical card usage exceptions in card_usage_exceptions focusing on expired card authorizations and PIN retry bursts.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Flagged Card Volume</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">
                    {{ $currency->format($kpis['total_exposure_usd'], null, true) }}
                </div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['total_exceptions']) }} exceptions | {{ number_format($kpis['total_attempts']) }} attempts</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Critical &amp; High</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ number_format($kpis['critical_high_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Immediate card controls review</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Open / Escalated</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['open_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Pending card ops disposition</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Leading Exception Type</div>
                <div class="mt-3 text-lg font-bold text-[#221D1B] leading-snug">{{ $kpis['top_exception_type'] }}</div>
                <div class="mt-2 text-xs text-slate-500">Highest incident frequency</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Exceptions by Rule Category</h2>
                    <span class="text-xs text-slate-400">Card Monitoring Log</span>
                </div>
                <div class="mt-4 h-64">
                    <canvas id="cardUsageTypeChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Severity Breakdown</h2>
                    <span class="text-xs text-slate-500 mp-tabular">{{ number_format($kpis['total_exceptions']) }} events</span>
                </div>
                <div class="mt-4 h-64 flex items-center justify-center">
                    <canvas id="cardUsageSeverityChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('compliance.card-usage') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                <input type="text"
                       name="search"
                       value="{{ $filters['search'] }}"
                       placeholder="Search ID, token, customer..."
                       class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">

                <select name="exception_type" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Exception Types</option>
                    @foreach ($options['types'] as $t)
                        <option value="{{ $t }}" @selected($filters['exception_type'] === $t)>{{ $t }}</option>
                    @endforeach
                </select>

                <select name="severity" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Severities</option>
                    @foreach ($options['severities'] as $s)
                        <option value="{{ $s }}" @selected($filters['severity'] === $s)>{{ $s }}</option>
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
                    <a href="{{ route('compliance.card-usage') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">
                        Reset
                    </a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Exception ID</th>
                            <th class="px-5 py-3.5">Date</th>
                            <th class="px-5 py-3.5">Customer / Card</th>
                            <th class="px-5 py-3.5">Country</th>
                            <th class="px-5 py-3.5">Exception Type</th>
                            <th class="px-5 py-3.5 text-right">Amount</th>
                            <th class="px-5 py-3.5 text-right">Attempts</th>
                            <th class="px-5 py-3.5">Severity</th>
                            <th class="px-5 py-3.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $sev = (string) ($row['severity'] ?? 'Medium');
                                $status = (string) ($row['status'] ?? 'Open');
                                $sevClass = match ($sev) {
                                    'Critical' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'High' => 'bg-amber-50 text-amber-800 border-amber-200',
                                    default => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                };
                                $statusClass = match ($status) {
                                    'Customer Verified' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Card Blocked' => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                    'Escalated' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    default => 'bg-amber-50 text-amber-800 border-amber-200',
                                };
                            @endphp
                            <tr data-inspect-type="card_exception"
                                data-inspect-id="{{ $row['exception_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['exception_id'] ?? '' }}</td>
                                <td class="px-5 py-3 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['event_date'] ?? '' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <div class="font-mono text-slate-700">{{ $pii->maskIdentifier((string) ($row['customer_id'] ?? '')) }}</div>
                                    <div class="font-mono text-[11px] text-slate-400">{{ $row['masked_pan'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap">{{ $row['country'] ?? '' }}</td>
                                <td class="px-5 py-3 font-medium text-[#B92622]">{{ $row['exception_type'] ?? '' }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-[#221D1B] mp-tabular">{{ $currency->format((float) ($row['amount_usd'] ?? 0)) }}</td>
                                <td class="px-5 py-3 text-right font-semibold text-slate-700 mp-tabular">{{ (int) ($row['attempt_count'] ?? 1) }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $sevClass }}">
                                        {{ $sev }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    @if ($canEdit && ! empty($row['exception_id']))
                                        <form method="POST" action="{{ route('compliance.card-usage.status', $row['exception_id']) }}">
                                            @csrf
                                            @method('PATCH')
                                            <select name="status"
                                                    onchange="this.form.submit()"
                                                    class="rounded-lg border px-2 py-1 text-[11px] font-semibold focus:outline-none cursor-pointer {{ $statusClass }}">
                                                @foreach ($options['statuses'] as $st)
                                                    <option value="{{ $st }}" @selected($status === $st)>{{ $st }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $statusClass }}">
                                            {{ $status }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">
                                    No card usage exceptions match the selected filters.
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

            const tCtx = document.getElementById('cardUsageTypeChart');
            if (tCtx && charts.type_labels.length > 0) {
                new window.Chart(tCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.type_labels,
                        datasets: [{
                            label: 'Events',
                            data: charts.type_counts,
                            backgroundColor: '#B92622',
                            borderRadius: 6,
                            maxBarThickness: 34,
                        }],
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { color: '#F1F5F9' }, ticks: { font: { size: 10 } } },
                            y: { grid: { display: false }, ticks: { font: { size: 11 } } },
                        },
                    },
                });
            }

            const sCtx = document.getElementById('cardUsageSeverityChart');
            if (sCtx) {
                new window.Chart(sCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.severity_labels,
                        datasets: [{
                            data: charts.severity_counts,
                            backgroundColor: ['#E11D48', '#D97706', '#B92622'],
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
