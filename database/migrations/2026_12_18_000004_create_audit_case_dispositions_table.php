<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_case_dispositions', function (Blueprint $table) {
            $table->id();
            $table->string('module', 40)->index();
            $table->string('record_id', 64);
            $table->string('status', 48);
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['module', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_case_dispositions');
    }
};
