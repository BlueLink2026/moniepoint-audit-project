<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'plan_id',
    'business_unit',
    'region',
    'audit_cycle',
    'inherent_risk_score',
    'control_effectiveness_score',
    'residual_risk_score',
    'risk_rating',
    'assigned_auditor',
    'cycle_status',
    'open_findings',
    'remediation_deadline',
    'last_audited_at',
    'scope_notes',
])]
class RiskAuditPlan extends Model
{
    protected $table = 'bq_risk_audit_plans';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'inherent_risk_score' => 'integer',
            'control_effectiveness_score' => 'integer',
            'residual_risk_score' => 'integer',
            'open_findings' => 'integer',
        ];
    }

    public static function computeResidualScore(int $inherent, int $controlEffectiveness): int
    {
        return (int) round(max(10, min(99, $inherent * (1 - ($controlEffectiveness / 160)))));
    }

    public static function deriveRiskRating(int $residualScore): string
    {
        return match (true) {
            $residualScore >= 52 => 'High',
            $residualScore >= 38 => 'Medium',
            default => 'Low',
        };
    }
}
