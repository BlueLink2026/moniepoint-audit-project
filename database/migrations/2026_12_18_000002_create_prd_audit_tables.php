<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. PRD 6: Channel Uptime & Incidents
        Schema::create('bq_channel_uptime_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('incident_id', 40)->unique();
            $table->date('incident_date')->index();
            $table->string('month_key', 7)->index();
            $table->string('country', 64)->index();
            $table->string('channel', 64)->index();
            $table->decimal('uptime_pct', 6, 3);
            $table->unsignedInteger('downtime_minutes');
            $table->unsignedInteger('mttr_minutes');
            $table->decimal('sla_target_pct', 6, 3)->default(99.900);
            $table->boolean('sla_breached')->default(false)->index();
            $table->string('severity', 24)->index();
            $table->unsignedInteger('affected_transactions')->default(0);
            $table->decimal('revenue_impact_usd', 14, 2)->default(0);
            $table->string('root_cause', 160);
            $table->string('status', 32)->index();
        });

        // 2. PRD 11: GL & Delegation of Authority (DOA) Exceptions
        Schema::create('bq_gl_doa_exceptions', function (Blueprint $table) {
            $table->id();
            $table->string('exception_id', 40)->unique();
            $table->date('posting_date')->index();
            $table->string('journal_ref', 40)->index();
            $table->string('gl_account', 120);
            $table->string('country', 64)->index();
            $table->string('currency', 8)->index();
            $table->decimal('amount_usd', 15, 2);
            $table->decimal('doa_limit_usd', 15, 2);
            $table->decimal('excess_amount_usd', 15, 2);
            $table->string('preparer_id', 32);
            $table->string('preparer_name', 120);
            $table->string('approver_id', 32);
            $table->string('approver_name', 120);
            $table->string('approver_level', 48);
            $table->string('exception_type', 64)->index();
            $table->boolean('is_self_approved')->default(false)->index();
            $table->string('severity', 24)->index();
            $table->string('status', 32)->index();
        });

        // 3. PRD 12: Financial & Regulatory Ratios (24-month series)
        Schema::create('bq_financial_regulatory_ratios', function (Blueprint $table) {
            $table->id();
            $table->string('ratio_id', 64)->unique();
            $table->string('period_month', 7)->index();
            $table->date('period_date')->index();
            $table->string('entity_region', 64)->index();
            $table->decimal('car_pct', 6, 2);
            $table->decimal('car_threshold_pct', 6, 2);
            $table->boolean('car_breach')->default(false)->index();
            $table->decimal('liquidity_ratio_pct', 6, 2);
            $table->decimal('liquidity_threshold_pct', 6, 2);
            $table->boolean('liquidity_breach')->default(false)->index();
            $table->decimal('npl_ratio_pct', 6, 2);
            $table->decimal('npl_threshold_pct', 6, 2);
            $table->boolean('npl_breach')->default(false)->index();
            $table->decimal('cost_to_income_pct', 6, 2);
            $table->decimal('cti_threshold_pct', 6, 2);
            $table->boolean('cti_breach')->default(false)->index();
            $table->decimal('total_assets_usd', 18, 2);
            $table->decimal('regulatory_capital_usd', 18, 2);
            $table->boolean('any_breach')->default(false)->index();
        });

        // 4. PRD 10: Risk-Based Audit Plans
        Schema::create('bq_risk_audit_plans', function (Blueprint $table) {
            $table->id();
            $table->string('plan_id', 40)->unique();
            $table->string('business_unit', 120)->index();
            $table->string('region', 64)->index();
            $table->string('audit_cycle', 24)->index();
            $table->unsignedTinyInteger('inherent_risk_score');
            $table->unsignedTinyInteger('control_effectiveness_score');
            $table->unsignedTinyInteger('residual_risk_score');
            $table->string('risk_rating', 16)->index();
            $table->string('assigned_auditor', 120);
            $table->string('cycle_status', 32)->index();
            $table->unsignedInteger('open_findings')->default(0);
            $table->date('remediation_deadline')->index();
            $table->date('last_audited_at')->nullable();
            $table->text('scope_notes')->nullable();
        });

        // 5. PRD 14: HR & Payroll Review
        Schema::create('bq_hr_payroll_review', function (Blueprint $table) {
            $table->id();
            $table->string('review_id', 40)->unique();
            $table->string('review_month', 7)->index();
            $table->string('employee_id', 32)->index();
            $table->string('employee_name', 120);
            $table->string('employee_email', 160);
            $table->string('country', 64)->index();
            $table->string('department', 80)->index();
            $table->string('job_grade', 32);
            $table->decimal('base_salary_usd', 12, 2);
            $table->decimal('prev_salary_usd', 12, 2);
            $table->decimal('salary_variance_pct', 6, 2);
            $table->string('exception_category', 64)->index();
            $table->boolean('ghost_worker_flag')->default(false)->index();
            $table->boolean('unauthorized_spike_flag')->default(false)->index();
            $table->boolean('training_overdue_flag')->default(false)->index();
            $table->decimal('training_completion_pct', 5, 2);
            $table->unsignedInteger('days_overdue')->default(0);
            $table->string('severity', 24)->index();
            $table->string('status', 32)->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bq_hr_payroll_review');
        Schema::dropIfExists('bq_risk_audit_plans');
        Schema::dropIfExists('bq_financial_regulatory_ratios');
        Schema::dropIfExists('bq_gl_doa_exceptions');
        Schema::dropIfExists('bq_channel_uptime_incidents');
    }
};
