@extends('layouts.app')

@section('title', 'Risk-Based Audit Planning')

@section('content')
    @php
        $canEdit = auth()->user()?->role?->canEditRemediation() ?? false;
    @endphp

    <div class="space-y-6"
         x-data="{
             search: '',
             ratingFilter: 'all',
             statusFilter: 'all',
             showCreateModal: false,
             editingPlan: null,
         }">

        {{-- Header --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-1">
                <h1 class="text-2xl font-bold tracking-tight text-[#221D1B]">
                Risk-Based Audit Planning Matrix
            </h1>
                <p class="text-sm text-stone-500 max-w-3xl leading-relaxed">Scores business units by inherent risk and control effectiveness to prioritize annual audit cycles, assign lead auditors, and track remediation deadlines.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('audit.planning.export') }}" class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors">
                    Export CSV
                </a>
                @if ($canEdit)
                    <button type="button"
                            @click="showCreateModal = true"
                            class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer">
                        + Add Unit
                    </button>
                @endif
            </div>
        </div>

        {{-- KPI Cards --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="rounded-2xl bg-[#2B1919] text-white p-5 shadow-sm border border-[#492322]">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-[#F4DFD9]">Business Units</span>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-500/25 text-rose-100 border border-rose-400/30 mp-tabular">{{ $kpis['high_risk'] }} High</span>
                </div>
                <div class="mt-3 text-3xl font-bold mp-tabular">{{ $kpis['total_units'] }}</div>
            </div>

            <div class="rounded-2xl bg-rose-50/70 p-5 shadow-sm border border-rose-200">
                <div class="text-xs font-semibold uppercase tracking-wider text-rose-700">Overdue Deadlines</div>
                <div class="mt-3 text-3xl font-bold text-rose-900 mp-tabular">{{ $kpis['overdue'] }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Open Findings</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ number_format($kpis['open_findings']) }}</div>
            </div>

            <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Medium / Low Risk</div>
                <div class="mt-3 text-3xl font-bold text-[#221D1B] mp-tabular">{{ $kpis['medium_risk'] }} / {{ $kpis['low_risk'] }}</div>
            </div>
        </section>

        {{-- Risk Matrix Scatter Visualization --}}
        <section class="rounded-2xl bg-white p-5 shadow-sm border border-slate-100">
            <h2 class="text-sm font-bold text-[#221D1B] mb-3">Inherent Risk vs. Control Effectiveness</h2>
            <div class="relative h-72">
                <canvas id="chart-audit-risk-matrix"></canvas>
            </div>
        </section>

        {{-- Interactive CRUD Matrix Table --}}
        <section class="rounded-2xl bg-white shadow-sm border border-slate-100 overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-[#221D1B]">Audit Universe</h2>

                <div class="flex flex-wrap items-center gap-2.5">
                    <input type="text" x-model="search" placeholder="Search unit, auditor, region..." class="rounded-xl border border-slate-200 bg-slate-50 focus:bg-white px-3 py-1.5 text-xs focus:border-[#B92622] focus:outline-none">
                    <select x-model="ratingFilter" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Risk Ratings</option>
                        <option value="High">High Risk</option>
                        <option value="Medium">Medium Risk</option>
                        <option value="Low">Low Risk</option>
                    </select>
                    <select x-model="statusFilter" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 focus:border-[#B92622] focus:outline-none">
                        <option value="all">All Statuses</option>
                        @foreach ($statuses as $st)
                            <option value="{{ $st }}">{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-xs sm:text-sm">
                    <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Business Unit / ID</th>
                            <th class="px-5 py-3.5">Region &amp; Cycle</th>
                            <th class="px-5 py-3.5 text-center">Risk Score</th>
                            <th class="px-5 py-3.5">Lead Auditor</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5 text-center">Findings</th>
                            <th class="px-5 py-3.5">Deadline</th>
                            @if ($canEdit)
                                <th class="px-5 py-3.5 text-right">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white mp-tabular">
                        @foreach ($plans as $plan)
                            @php
                                $isOverdue = $plan->cycle_status !== 'Completed' && (string) $plan->remediation_deadline < $today;
                                $searchKey = strtolower($plan->plan_id.' '.$plan->business_unit.' '.$plan->region.' '.$plan->assigned_auditor);
                                $planPayload = [
                                    'id' => $plan->id,
                                    'plan_id' => $plan->plan_id,
                                    'business_unit' => $plan->business_unit,
                                    'region' => $plan->region,
                                    'audit_cycle' => $plan->audit_cycle,
                                    'inherent_risk_score' => $plan->inherent_risk_score,
                                    'control_effectiveness_score' => $plan->control_effectiveness_score,
                                    'risk_rating' => $plan->risk_rating,
                                    'assigned_auditor' => $plan->assigned_auditor,
                                    'cycle_status' => $plan->cycle_status,
                                    'open_findings' => $plan->open_findings,
                                    'remediation_deadline' => $plan->remediation_deadline,
                                    'scope_notes' => $plan->scope_notes,
                                    'update_url' => route('audit.planning.update', $plan),
                                ];
                            @endphp
                            <tr x-show="(ratingFilter === 'all' || ratingFilter === @js($plan->risk_rating)) && (statusFilter === 'all' || statusFilter === @js($plan->cycle_status)) && (@js($searchKey).includes(search.toLowerCase()))"
                                data-inspect-type="audit_plan"
                                data-inspect-id="{{ $plan->id }}"
                                class="cursor-pointer {{ $isOverdue ? 'bg-rose-50/35 hover:bg-rose-50/75' : 'hover:bg-[#FFF2F1]/45' }} transition-colors">
                                <td class="px-5 py-3.5">
                                    <div class="font-semibold text-[#221D1B]">{{ $plan->business_unit }}</div>
                                    <div class="font-mono text-[11px] text-slate-400">{{ $plan->plan_id }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <div class="text-xs font-medium text-slate-800">{{ $plan->region }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $plan->audit_cycle }}</div>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-center">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-[11px] font-bold {{ $plan->risk_rating === 'High' ? 'bg-rose-600 text-white' : ($plan->risk_rating === 'Medium' ? 'bg-amber-100 text-amber-900' : 'bg-emerald-50 text-emerald-700 border border-emerald-200') }}">
                                        <span>{{ $plan->risk_rating }}</span>
                                        <span class="opacity-80">({{ $plan->residual_risk_score }})</span>
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-xs font-medium text-slate-700">
                                    {{ $plan->assigned_auditor }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap">
                                    <span class="px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $plan->cycle_status === 'Completed' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : ($plan->cycle_status === 'Remediation' ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-[#FFF2F1] text-[#B92622] border border-[#F3D5D2]') }}">
                                        {{ $plan->cycle_status }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-center font-bold text-[#221D1B]">
                                    {{ $plan->open_findings }}
                                </td>
                                <td class="px-5 py-3.5 whitespace-nowrap text-xs {{ $isOverdue ? 'font-bold text-rose-700' : 'text-slate-600' }}">
                                    {{ $plan->remediation_deadline }}
                                    @if ($isOverdue)
                                        <span class="block text-[10px] uppercase tracking-wide text-rose-600">Overdue</span>
                                    @endif
                                </td>
                                @if ($canEdit)
                                    <td class="px-5 py-3.5 whitespace-nowrap text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button"
                                                    @click="editingPlan = @js($planPayload)"
                                                    class="px-2.5 py-1 rounded-md text-[11px] font-semibold bg-slate-100 hover:bg-[#B92622] text-slate-700 hover:text-white transition-colors cursor-pointer">
                                                Edit
                                            </button>
                                            <form method="POST" action="{{ route('audit.planning.destroy', $plan) }}" onsubmit="return confirm('Delete this audit plan?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="px-2.5 py-1 rounded-md text-[11px] font-semibold bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 transition-colors cursor-pointer">
                                                    Delete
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

        {{-- Create Modal --}}
        @if ($canEdit)
            <div x-show="showCreateModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#221D1B]/45 backdrop-blur-[1px]">
                <div @click.outside="showCreateModal = false" class="w-full max-w-lg rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden">
                    <div class="bg-[#221D1B] text-white px-6 py-4 flex items-center justify-between">
                        <h2 class="text-base font-bold">Add Business Unit Audit Plan</h2>
                        <button type="button" @click="showCreateModal = false" class="text-slate-300 hover:text-white cursor-pointer">&times;</button>
                    </div>
                    <form method="POST" action="{{ route('audit.planning.store') }}" class="p-6 space-y-4">
                        @csrf
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Business Unit</label>
                            <input type="text" name="business_unit" required placeholder="e.g. Stablecoin Treasury Settlement" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus:border-[#B92622] focus:outline-none">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Region</label>
                                <select name="region" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                    @foreach ($regions as $r)
                                        <option value="{{ $r }}">{{ $r }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Audit Cycle</label>
                                <input type="text" name="audit_cycle" value="2026-Q4" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Inherent Risk (1-100)</label>
                                <input type="number" name="inherent_risk_score" value="80" min="1" max="100" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Control Score (1-100)</label>
                                <input type="number" name="control_effectiveness_score" value="65" min="1" max="100" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Open Findings</label>
                                <input type="number" name="open_findings" value="2" min="0" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Assigned Auditor</label>
                                <input type="text" name="assigned_auditor" value="{{ auth()->user()->name }}" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Cycle Status</label>
                                <select name="cycle_status" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                    @foreach ($statuses as $st)
                                        <option value="{{ $st }}">{{ $st }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Remediation Deadline</label>
                            <input type="date" name="remediation_deadline" value="{{ now()->addDays(45)->format('Y-m-d') }}" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Scope Notes</label>
                            <textarea name="scope_notes" rows="2" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"></textarea>
                        </div>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="showCreateModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 cursor-pointer">Cancel</button>
                            <button type="submit" class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold cursor-pointer">Save Audit Plan</button>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Edit Modal --}}
            <div x-show="editingPlan !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#221D1B]/45 backdrop-blur-[1px]">
                <template x-if="editingPlan">
                    <div @click.outside="editingPlan = null" class="w-full max-w-lg rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden">
                        <div class="bg-[#221D1B] text-white px-6 py-4 flex items-center justify-between">
                            <h2 class="text-base font-bold" x-text="`Edit ${editingPlan.plan_id}`"></h2>
                            <button type="button" @click="editingPlan = null" class="text-slate-300 hover:text-white cursor-pointer">&times;</button>
                        </div>
                        <form method="POST" :action="editingPlan.update_url" class="p-6 space-y-4">
                            @csrf
                            @method('PATCH')
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Business Unit</label>
                                <input type="text" name="business_unit" x-model="editingPlan.business_unit" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Region</label>
                                    <select name="region" x-model="editingPlan.region" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                        @foreach ($regions as $r)
                                            <option value="{{ $r }}">{{ $r }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Audit Cycle</label>
                                    <input type="text" name="audit_cycle" x-model="editingPlan.audit_cycle" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                </div>
                            </div>
                            <div class="grid grid-cols-3 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Inherent Risk</label>
                                    <input type="number" name="inherent_risk_score" x-model="editingPlan.inherent_risk_score" min="1" max="100" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Control Score</label>
                                    <input type="number" name="control_effectiveness_score" x-model="editingPlan.control_effectiveness_score" min="1" max="100" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Open Findings</label>
                                    <input type="number" name="open_findings" x-model="editingPlan.open_findings" min="0" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Assigned Auditor</label>
                                    <input type="text" name="assigned_auditor" x-model="editingPlan.assigned_auditor" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Cycle Status</label>
                                    <select name="cycle_status" x-model="editingPlan.cycle_status" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                        @foreach ($statuses as $st)
                                            <option value="{{ $st }}">{{ $st }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Remediation Deadline</label>
                                <input type="date" name="remediation_deadline" x-model="editingPlan.remediation_deadline" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Scope Notes</label>
                                <textarea name="scope_notes" rows="2" x-model="editingPlan.scope_notes" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"></textarea>
                            </div>
                            <div class="flex justify-end gap-2 pt-2">
                                <button type="button" @click="editingPlan = null" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 cursor-pointer">Cancel</button>
                                <button type="submit" class="px-4 py-2 rounded-xl bg-[#B92622] hover:bg-[#971E18] text-white text-xs font-semibold cursor-pointer">Update Plan</button>
                            </div>
                        </form>
                    </div>
                </template>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (!window.Chart) return;
            const points = @json($scatterPoints);
            const ctx = document.getElementById('chart-audit-risk-matrix');
            if (!ctx) return;

            const byRating = (rating) => points.filter((p) => p.rating === rating);

            new window.Chart(ctx, {
                type: 'scatter',
                data: {
                    datasets: [
                        { label: 'High Risk', data: byRating('High'), backgroundColor: '#DC2626', pointRadius: 7 },
                        { label: 'Medium Risk', data: byRating('Medium'), backgroundColor: '#F59E0B', pointRadius: 6.5 },
                        { label: 'Low Risk', data: byRating('Low'), backgroundColor: '#10B981', pointRadius: 6 },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom', labels: { font: { size: 11, weight: '600' } } },
                        tooltip: {
                            backgroundColor: '#221D1B',
                            callbacks: {
                                label: (c) => `${c.raw.unit} (Inherent: ${c.raw.x}, Controls: ${c.raw.y}, Residual: ${c.raw.residual})`,
                            },
                        },
                    },
                    scales: {
                        x: { min: 50, max: 100, title: { display: true, text: 'Inherent Risk Score', font: { size: 11, weight: '600' } }, grid: { color: '#F1F5F9' } },
                        y: { min: 50, max: 100, title: { display: true, text: 'Control Effectiveness Score', font: { size: 11, weight: '600' } }, grid: { color: '#F1F5F9' } },
                    },
                },
            });
        });
    </script>
@endpush
