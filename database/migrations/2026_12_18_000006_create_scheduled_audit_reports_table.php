<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_audit_reports', function (Blueprint $table) {
            $table->id();
            $table->string('name', 140);
            $table->string('target_view', 80)->index();
            $table->string('frequency', 16)->default('daily'); // daily, weekly
            $table->string('schedule_time', 5)->default('08:00');
            $table->string('day_of_week', 16)->nullable(); // Monday..Sunday
            $table->json('recipients');
            $table->string('currency', 8)->default('USD');
            $table->boolean('mask_pii')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_run_at')->nullable();
            $table->string('last_run_status', 64)->nullable();
            $table->unsignedInteger('last_row_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_audit_reports');
    }
};
