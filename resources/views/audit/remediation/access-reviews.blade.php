@extends('layouts.app')

@section('title', 'Access Reviews')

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
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">Access Reviews</h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Tracks periodic user access recertifications across critical financial systems, flagging orphaned accounts, excessive privileges, and overdue manager approvals.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('audit.access-reviews.export', request()->query()) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs transition-colors">
                    Export CSV
                </a>
                <button type="button"
                        @click="$store.auditShell.openAiDrawer('Summarize pending privileged access reviews in access_reviews by system and department.')"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                    AI Brief
                </button>
            </div>
        </div>

        @include('audit.remediation.partials.tabs')

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Total Access Reviews</div>
                <div class="mt-3 text-3xl font-bold tracking-tight mp-tabular">{{ number_format($kpis['total_reviews']) }}</div>
                <div class="mt-2 text-xs text-slate-300 mp-tabular">{{ number_format($kpis['privileged_count']) }} privileged accounts</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Pending Attestation</div>
                <div class="mt-3 text-3xl font-bold text-amber-700 mp-tabular">{{ number_format($kpis['pending_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Awaiting manager review</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Certified</div>
                <div class="mt-3 text-3xl font-bold text-emerald-700 mp-tabular">{{ number_format($kpis['certified_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Least-privilege verified</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Revoked / Downgraded</div>
                <div class="mt-3 text-3xl font-bold text-rose-700 mp-tabular">{{ number_format($kpis['revoked_downgraded_count']) }}</div>
                <div class="mt-2 text-xs text-slate-500">Access removed or reduced</div>
            </div>
        </section>

        {{-- Charts --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <div class="lg:col-span-5 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Certification Outcomes</h2>
                    <span class="text-xs text-slate-400">Access Certification Log</span>
                </div>
                <div class="mt-4 h-60 flex items-center justify-center">
                    <canvas id="accessDecisionChart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-7 rounded-2xl bg-white p-6 shadow-sm border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h2 class="text-sm font-bold text-[#221D1B]">Reviewed Accounts by System</h2>
                    <span class="text-xs text-slate-500">Quarterly campaign</span>
                </div>
                <div class="mt-4 h-60">
                    <canvas id="accessSystemChart"></canvas>
                </div>
            </div>
        </section>

        {{-- Filter & Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <form method="GET" action="{{ route('audit.access-reviews') }}" class="p-5 border-b border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Search user, role, system..." class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3.5 py-2 text-xs text-slate-800 focus:border-[#B92622] focus:bg-white focus:outline-none">
                <select name="system_name" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Systems</option>
                    @foreach ($options['systems'] as $sys)
                        <option value="{{ $sys }}" @selected($filters['system_name'] === $sys)>{{ $sys }}</option>
                    @endforeach
                </select>
                <select name="decision" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Decisions</option>
                    @foreach ($options['decisions'] as $dec)
                        <option value="{{ $dec }}" @selected($filters['decision'] === $dec)>{{ $dec }}</option>
                    @endforeach
                </select>
                <select name="campaign_quarter" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Quarters</option>
                    @foreach ($options['quarters'] as $q)
                        <option value="{{ $q }}" @selected($filters['campaign_quarter'] === $q)>{{ $q }}</option>
                    @endforeach
                </select>
                <select name="privileged" class="rounded-xl border border-slate-200 bg-[#F7F7F7] px-3 py-2 text-xs text-slate-700 focus:border-[#B92622] focus:bg-white focus:outline-none">
                    <option value="all">All Access Levels</option>
                    <option value="1" @selected($filters['privileged'] === '1')>Privileged Only</option>
                </select>
                <div class="flex items-center gap-2">
                    <button type="submit" class="flex-1 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white px-3.5 py-2 text-xs font-semibold cursor-pointer">Apply</button>
                    <a href="{{ route('audit.access-reviews') }}" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-[#F7F7F7] text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Review ID</th>
                            <th class="px-5 py-3.5">Quarter</th>
                            <th class="px-5 py-3.5">User</th>
                            <th class="px-5 py-3.5">Department</th>
                            <th class="px-5 py-3.5">System &amp; Role</th>
                            <th class="px-5 py-3.5">Privilege</th>
                            <th class="px-5 py-3.5">Due Date</th>
                            <th class="px-5 py-3.5">Decision</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            @php
                                $decision = (string) ($row['decision'] ?? 'Pending');
                                $priv = filter_var($row['privileged_access'] ?? false, FILTER_VALIDATE_BOOL);
                                $badgeClass = match ($decision) {
                                    'Certified' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Revoked' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    'Role Downgraded' => 'bg-[#FFF2F1] text-[#B92622] border-[#F3D5D2]',
                                    default => 'bg-amber-50 text-amber-800 border-amber-200',
                                };
                            @endphp
                            <tr data-inspect-type="access_review"
                                data-inspect-id="{{ $row['review_id'] ?? '' }}"
                                class="cursor-pointer hover:bg-[#FFF2F1]/45 transition-colors">
                                <td class="px-5 py-3 font-mono font-semibold text-[#221D1B] whitespace-nowrap">{{ $row['review_id'] ?? '' }}</td>
                                <td class="px-5 py-3 font-mono text-slate-600 whitespace-nowrap">{{ $row['campaign_quarter'] ?? '' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <div class="font-semibold text-slate-800">{{ $pii->maskName((string) ($row['user_name'] ?? '')) }}</div>
                                    <div class="text-[11px] text-slate-500">{{ $pii->maskEmail((string) ($row['user_email'] ?? '')) }}</div>
                                </td>
                                <td class="px-5 py-3 text-slate-700 whitespace-nowrap">{{ $row['department'] ?? '' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <div class="font-medium text-[#B92622]">{{ $row['system_name'] ?? '' }}</div>
                                    <div class="text-[11px] text-slate-600">{{ $row['system_role'] ?? '' }}</div>
                                </td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-semibold {{ $priv ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $priv ? 'Privileged' : 'Standard' }}
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-slate-600 mp-tabular whitespace-nowrap">{{ $row['due_date'] ?? '' }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">
                                    @if ($canEdit && ! empty($row['review_id']))
                                        <form method="POST" action="{{ route('audit.access-reviews.decision', $row['review_id']) }}">
                                            @csrf
                                            @method('PATCH')
                                            <select name="decision" onchange="this.form.submit()" class="rounded-lg border px-2 py-1 text-[11px] font-semibold focus:outline-none cursor-pointer {{ $badgeClass }}">
                                                @foreach ($options['decisions'] as $dec)
                                                    <option value="{{ $dec }}" @selected($decision === $dec)>{{ $dec }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $badgeClass }}">{{ $decision }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-sm text-slate-500">No access review records match the selected filters.</td>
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

            const dCtx = document.getElementById('accessDecisionChart');
            if (dCtx) {
                new window.Chart(dCtx, {
                    type: 'doughnut',
                    data: {
                        labels: charts.decision_labels,
                        datasets: [{ data: charts.decision_counts, backgroundColor: ['#10B981', '#D97706', '#B92622', '#E11D48'], borderWidth: 0 }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '65%',
                        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 12, font: { size: 11 } } } },
                    },
                });
            }

            const sCtx = document.getElementById('accessSystemChart');
            if (sCtx && charts.system_labels.length > 0) {
                new window.Chart(sCtx, {
                    type: 'bar',
                    data: {
                        labels: charts.system_labels,
                        datasets: [{ label: 'Accounts', data: charts.system_counts, backgroundColor: '#B92622', borderRadius: 6, maxBarThickness: 38 }],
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
