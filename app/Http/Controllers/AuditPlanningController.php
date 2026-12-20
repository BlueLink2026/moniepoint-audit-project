<?php

namespace App\Http\Controllers;

use App\Models\RiskAuditPlan;
use App\Services\AuditTrailService;
use App\Services\BigQueryService;
use App\Support\EcommerceChannelMapper;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditPlanningController extends Controller
{
    public const CYCLE_STATUSES = ['Planned', 'In Fieldwork', 'Draft Report', 'Remediation', 'Completed'];

    public const REGIONS = ['Global Consolidated', 'United States', 'Nigeria', 'United Kingdom', 'India', 'Ghana', 'Germany', 'Canada', 'France'];

    public function __construct(
        private readonly AuditTrailService $auditTrail,
        private readonly BigQueryService $bigQuery,
    ) {}

    public function index(): View
    {
        // Strictly validate BigQuery connectivity for risk_audit_plans when live BigQuery mode is enforced
        if (! $this->bigQuery->allowLocalFallback()) {
            $this->bigQuery->fetchTable('risk_audit_plans', [], 100);
        }

        $plans = RiskAuditPlan::query()
            ->orderByDesc('residual_risk_score')
            ->orderBy('remediation_deadline')
            ->get()
            ->each(function (RiskAuditPlan $plan): void {
                $plan->business_unit = EcommerceChannelMapper::normalizeText($plan->business_unit);
                $plan->scope_notes = EcommerceChannelMapper::normalizeText($plan->scope_notes);
            });

        $today = CarbonImmutable::now()->format('Y-m-d');
        $highRiskCount = $plans->where('risk_rating', 'High')->count();
        $mediumRiskCount = $plans->where('risk_rating', 'Medium')->count();
        $lowRiskCount = $plans->where('risk_rating', 'Low')->count();
        $overdueCount = $plans->filter(fn (RiskAuditPlan $p): bool => $p->cycle_status !== 'Completed' && (string) $p->remediation_deadline < $today)->count();
        $openFindings = (int) $plans->sum('open_findings');

        $scatterPoints = $plans->map(fn (RiskAuditPlan $p): array => [
            'x' => $p->inherent_risk_score,
            'y' => $p->control_effectiveness_score,
            'residual' => $p->residual_risk_score,
            'rating' => $p->risk_rating,
            'unit' => $p->business_unit,
            'auditor' => $p->assigned_auditor,
        ])->values()->all();

        return view('audit.planning.index', [
            'plans' => $plans,
            'kpis' => [
                'total_units' => $plans->count(),
                'high_risk' => $highRiskCount,
                'medium_risk' => $mediumRiskCount,
                'low_risk' => $lowRiskCount,
                'overdue' => $overdueCount,
                'open_findings' => $openFindings,
            ],
            'scatterPoints' => $scatterPoints,
            'statuses' => self::CYCLE_STATUSES,
            'regions' => self::REGIONS,
            'today' => $today,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'business_unit' => ['required', 'string', 'max:120'],
            'region' => ['required', 'string', 'max:64'],
            'audit_cycle' => ['required', 'string', 'max:24'],
            'inherent_risk_score' => ['required', 'integer', 'min:1', 'max:100'],
            'control_effectiveness_score' => ['required', 'integer', 'min:1', 'max:100'],
            'risk_rating' => ['nullable', 'string', Rule::in(['High', 'Medium', 'Low'])],
            'assigned_auditor' => ['required', 'string', 'max:120'],
            'cycle_status' => ['required', 'string', Rule::in(self::CYCLE_STATUSES)],
            'open_findings' => ['required', 'integer', 'min:0', 'max:500'],
            'remediation_deadline' => ['required', 'date'],
            'scope_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $residual = RiskAuditPlan::computeResidualScore(
            (int) $validated['inherent_risk_score'],
            (int) $validated['control_effectiveness_score'],
        );
        $rating = ($validated['risk_rating'] ?? null) ?: RiskAuditPlan::deriveRiskRating($residual);

        $nextSeq = (int) RiskAuditPlan::query()->max('id') + 1;
        $planId = sprintf('AUD-%s-%03d', now()->format('Y'), $nextSeq);

        $plan = RiskAuditPlan::create([
            'plan_id' => $planId,
            'business_unit' => $validated['business_unit'],
            'region' => $validated['region'],
            'audit_cycle' => $validated['audit_cycle'],
            'inherent_risk_score' => (int) $validated['inherent_risk_score'],
            'control_effectiveness_score' => (int) $validated['control_effectiveness_score'],
            'residual_risk_score' => $residual,
            'risk_rating' => $rating,
            'assigned_auditor' => $validated['assigned_auditor'],
            'cycle_status' => $validated['cycle_status'],
            'open_findings' => (int) $validated['open_findings'],
            'remediation_deadline' => $validated['remediation_deadline'],
            'last_audited_at' => now()->format('Y-m-d'),
            'scope_notes' => $validated['scope_notes'] ?? '',
        ]);

        $this->auditTrail->record('REMEDIATION', 'Audit Plan Created', $plan->plan_id, null, [
            'summary' => "Created risk-based audit plan {$plan->plan_id} for {$plan->business_unit} ({$plan->risk_rating} risk)",
            'business_unit' => $plan->business_unit,
            'risk_rating' => $plan->risk_rating,
        ], $request->user(), $request);

        return redirect()->route('audit.planning')->with('status', "Audit plan {$plan->plan_id} ({$plan->business_unit}) created.");
    }

    public function update(Request $request, RiskAuditPlan $plan): RedirectResponse
    {
        $validated = $request->validate([
            'business_unit' => ['required', 'string', 'max:120'],
            'region' => ['required', 'string', 'max:64'],
            'audit_cycle' => ['required', 'string', 'max:24'],
            'inherent_risk_score' => ['required', 'integer', 'min:1', 'max:100'],
            'control_effectiveness_score' => ['required', 'integer', 'min:1', 'max:100'],
            'risk_rating' => ['nullable', 'string', Rule::in(['High', 'Medium', 'Low'])],
            'assigned_auditor' => ['required', 'string', 'max:120'],
            'cycle_status' => ['required', 'string', Rule::in(self::CYCLE_STATUSES)],
            'open_findings' => ['required', 'integer', 'min:0', 'max:500'],
            'remediation_deadline' => ['required', 'date'],
            'scope_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $residual = RiskAuditPlan::computeResidualScore(
            (int) $validated['inherent_risk_score'],
            (int) $validated['control_effectiveness_score'],
        );
        $rating = ($validated['risk_rating'] ?? null) ?: RiskAuditPlan::deriveRiskRating($residual);

        $plan->update([
            'business_unit' => $validated['business_unit'],
            'region' => $validated['region'],
            'audit_cycle' => $validated['audit_cycle'],
            'inherent_risk_score' => (int) $validated['inherent_risk_score'],
            'control_effectiveness_score' => (int) $validated['control_effectiveness_score'],
            'residual_risk_score' => $residual,
            'risk_rating' => $rating,
            'assigned_auditor' => $validated['assigned_auditor'],
            'cycle_status' => $validated['cycle_status'],
            'open_findings' => (int) $validated['open_findings'],
            'remediation_deadline' => $validated['remediation_deadline'],
            'scope_notes' => $validated['scope_notes'] ?? $plan->scope_notes,
        ]);

        $this->auditTrail->record('REMEDIATION', 'Audit Plan Updated', $plan->plan_id, null, [
            'summary' => "Updated {$plan->plan_id} ({$plan->business_unit}): {$plan->risk_rating} risk, status {$plan->cycle_status}",
            'cycle_status' => $plan->cycle_status,
            'risk_rating' => $plan->risk_rating,
        ], $request->user(), $request);

        return redirect()->route('audit.planning')->with('status', "Updated audit plan {$plan->plan_id}.");
    }

    public function destroy(Request $request, RiskAuditPlan $plan): RedirectResponse
    {
        $planId = $plan->plan_id;
        $unit = $plan->business_unit;
        $plan->delete();

        $this->auditTrail->record('REMEDIATION', 'Audit Plan Deleted', $planId, null, [
            'summary' => "Removed audit plan {$planId} ({$unit})",
            'severity' => 'MEDIUM',
        ], $request->user(), $request);

        return redirect()->route('audit.planning')->with('status', "Removed audit plan {$planId}.");
    }

    public function export(): StreamedResponse
    {
        $plans = RiskAuditPlan::query()->orderByDesc('residual_risk_score')->get();
        $filename = 'redhotdealz_risk_audit_plans_'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($plans): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [
                'Plan ID',
                'Business Unit',
                'Region',
                'Audit Cycle',
                'Inherent Risk',
                'Control Effectiveness',
                'Residual Risk',
                'Risk Rating',
                'Assigned Auditor',
                'Cycle Status',
                'Open Findings',
                'Remediation Deadline',
                'Scope Notes',
            ]);

            foreach ($plans as $plan) {
                fputcsv($handle, [
                    $plan->plan_id,
                    EcommerceChannelMapper::normalizeText($plan->business_unit),
                    $plan->region,
                    $plan->audit_cycle,
                    $plan->inherent_risk_score,
                    $plan->control_effectiveness_score,
                    $plan->residual_risk_score,
                    $plan->risk_rating,
                    $plan->assigned_auditor,
                    $plan->cycle_status,
                    $plan->open_findings,
                    $plan->remediation_deadline,
                    EcommerceChannelMapper::normalizeText($plan->scope_notes),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
