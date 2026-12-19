<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 6. Core Transactions Ledger
        Schema::create('bq_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id', 40)->unique();
            $table->date('transaction_date')->index();
            $table->string('month_key', 7)->index();
            $table->string('customer_id', 32)->index();
            $table->string('country', 64)->index();
            $table->string('state_region', 64)->index();
            $table->string('currency', 8)->index();
            $table->string('channel', 48)->index();
            $table->string('settlement_partner', 48)->index();
            $table->decimal('amount_usd', 15, 2);
            $table->decimal('fee_usd', 12, 2);
            $table->string('status', 24)->index();
        });

        // 7. PRD 3: Fee Leakage Exceptions
        Schema::create('bq_fee_leakage_exceptions', function (Blueprint $table) {
            $table->id();
            $table->string('exception_id', 40)->unique();
            $table->string('transaction_id', 40)->index();
            $table->date('exception_date')->index();
            $table->string('customer_id', 32)->index();
            $table->string('country', 64)->index();
            $table->string('currency', 8)->index();
            $table->string('channel', 48)->index();
            $table->decimal('txn_amount_usd', 15, 2);
            $table->decimal('expected_fee_usd', 12, 2);
            $table->decimal('charged_fee_usd', 12, 2);
            $table->decimal('shortfall_usd', 12, 2);
            $table->string('leakage_rule', 80)->index();
            $table->string('status', 32)->index();
        });

        // 8. PRD 7 & 8: Reconciliation Aging
        Schema::create('bq_reconciliation_aging', function (Blueprint $table) {
            $table->id();
            $table->string('recon_id', 40)->unique();
            $table->date('value_date')->index();
            $table->string('settlement_partner', 48)->index();
            $table->string('country', 64)->index();
            $table->string('currency', 8)->index();
            $table->string('channel', 48)->index();
            $table->string('customer_id', 32)->index();
            $table->decimal('amount_usd', 15, 2);
            $table->unsignedInteger('days_unmatched');
            $table->string('aging_bucket', 24)->index();
            $table->string('break_reason', 96);
            $table->string('status', 32)->index();
        });

        // 9. PRD 2: KYC Limit Breaches
        Schema::create('bq_kyc_limit_breaches', function (Blueprint $table) {
            $table->id();
            $table->string('breach_id', 40)->unique();
            $table->date('breach_date')->index();
            $table->string('customer_id', 32)->index();
            $table->string('customer_email', 160);
            $table->string('country', 64)->index();
            $table->string('currency', 8)->index();
            $table->string('kyc_tier', 24)->index();
            $table->string('breach_type', 48)->index();
            $table->decimal('txn_amount_usd', 14, 2);
            $table->decimal('tier_limit_usd', 14, 2);
            $table->string('doc_status', 48)->index();
            $table->string('severity', 24)->index();
            $table->string('status', 32)->index();
        });

        // 10. PRD 4: Fraud Alerts
        Schema::create('bq_fraud_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('alert_id', 40)->unique();
            $table->date('alert_date')->index();
            $table->unsignedTinyInteger('transaction_hour');
            $table->string('customer_id', 32)->index();
            $table->string('country', 64)->index();
            $table->string('currency', 8)->index();
            $table->string('channel', 48)->index();
            $table->string('alert_type', 64)->index();
            $table->decimal('amount_usd', 15, 2);
            $table->unsignedInteger('velocity_count')->default(1);
            $table->unsignedTinyInteger('risk_score');
            $table->string('triage_status', 32)->index();
        });

        // 11. PRD 9: Geography & Currency Summary
        Schema::create('bq_geography_currency_summary', function (Blueprint $table) {
            $table->id();
            $table->string('summary_id', 64)->unique();
            $table->string('country', 64)->index();
            $table->string('country_code', 4)->index();
            $table->string('state_region', 64)->index();
            $table->string('currency', 8)->index();
            $table->string('channel', 48)->index();
            $table->unsignedBigInteger('txn_count');
            $table->decimal('volume_usd', 18, 2);
            $table->decimal('avg_ticket_usd', 12, 2);
            $table->decimal('failure_rate_pct', 6, 3);
        });

        // 12. PRD 13: Cost-to-Serve Analysis
        Schema::create('bq_cost_to_serve_analysis', function (Blueprint $table) {
            $table->id();
            $table->string('cts_id', 64)->unique();
            $table->string('period_month', 7)->index();
            $table->string('country', 64)->index();
            $table->string('channel', 48)->index();
            $table->string('currency', 8)->index();
            $table->unsignedInteger('txn_count');
            $table->decimal('gross_revenue_usd', 16, 2);
            $table->decimal('processing_cost_usd', 16, 2);
            $table->decimal('infra_cost_usd', 16, 2);
            $table->decimal('total_cost_usd', 16, 2);
            $table->decimal('net_margin_usd', 16, 2);
            $table->decimal('net_margin_pct', 7, 2);
            $table->boolean('is_loss_making')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bq_cost_to_serve_analysis');
        Schema::dropIfExists('bq_geography_currency_summary');
        Schema::dropIfExists('bq_fraud_alerts');
        Schema::dropIfExists('bq_kyc_limit_breaches');
        Schema::dropIfExists('bq_reconciliation_aging');
        Schema::dropIfExists('bq_fee_leakage_exceptions');
        Schema::dropIfExists('bq_transactions');
    }
};
