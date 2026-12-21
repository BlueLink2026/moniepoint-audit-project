<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_table_row_overrides', function (Blueprint $table): void {
            $table->id();
            $table->string('table_name', 100)->index();
            $table->string('id_column', 100);
            $table->string('id_value', 120);
            $table->json('overrides');
            $table->timestamps();

            $table->unique(['table_name', 'id_column', 'id_value'], 'audit_row_overrides_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_table_row_overrides');
    }
};
