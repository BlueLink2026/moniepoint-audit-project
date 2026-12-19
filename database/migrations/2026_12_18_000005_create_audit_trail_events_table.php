<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_trail_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_uuid')->unique();
            $table->timestamp('occurred_at')->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 120)->nullable();
            $table->string('user_email', 160)->nullable()->index();
            $table->string('user_role', 32)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('category', 32)->index(); // LOGIN, EXPORT, AI_QUERY, REMEDIATION, GOVERNANCE
            $table->string('action', 120)->index();
            $table->string('target_resource', 160)->nullable();
            $table->text('sql_query')->nullable();
            $table->json('chronicle_payload');
            $table->string('previous_hash', 64);
            $table->string('event_hash', 64)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_trail_events');
    }
};
