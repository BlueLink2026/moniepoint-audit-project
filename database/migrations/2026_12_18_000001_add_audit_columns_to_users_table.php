<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 32)->default('viewer')->after('email')->index();
            $table->string('google_id')->nullable()->unique()->after('role');
            $table->string('avatar')->nullable()->after('google_id');
            $table->string('department')->nullable()->after('avatar');
            $table->boolean('is_active')->default(true)->after('department');
            $table->timestamp('last_login_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'role',
                'google_id',
                'avatar',
                'department',
                'is_active',
                'last_login_at',
            ]);
        });
    }
};
