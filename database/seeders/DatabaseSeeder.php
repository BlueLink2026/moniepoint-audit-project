<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\ScheduledAuditReport;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $users = [
            [
                'name' => 'Admin RedHotDealz',
                'email' => 'admin@redhotdealz.audit',
                'password' => Hash::make('AuditAdmin!2026'),
                'role' => UserRole::Admin,
                'department' => 'Chief Audit Office',
                'is_active' => true,
            ],
            [
                'name' => 'Auditor RedHotDealz',
                'email' => 'auditor@redhotdealz.audit',
                'password' => Hash::make('AuditLead!2026'),
                'role' => UserRole::Auditor,
                'department' => 'Continuous Assurance & Forensics',
                'is_active' => true,
            ],
            [
                'name' => 'Viewer RedHotDealz',
                'email' => 'viewer@redhotdealz.audit',
                'password' => Hash::make('AuditView!2026'),
                'role' => UserRole::Viewer,
                'department' => 'Board Risk Committee',
                'is_active' => true,
            ],
        ];

        foreach ($users as $userData) {
            User::updateOrCreate(
                ['email' => $userData['email']],
                array_merge($userData, ['email_verified_at' => now()]),
            );
        }

        if (Schema::hasTable('scheduled_audit_reports')) {
            $admin = User::where('email', 'admin@redhotdealz.audit')->first();

            $defaultReports = [
                [
                    'name' => 'Daily 14+ Day Unreconciled Settlement Escalation',
                    'target_view' => 'reconciliation_aging',
                    'frequency' => 'daily',
                    'schedule_time' => '07:30',
                    'day_of_week' => null,
                    'recipients' => ['treasury.ops@redhotdealz.audit', 'audit.lead@redhotdealz.audit'],
                    'currency' => 'USD',
                    'mask_pii' => true,
                    'is_active' => true,
                    'created_by' => $admin?->id,
                ],
                [
                    'name' => 'Weekly Fee Leakage & Revenue Assurance Digest',
                    'target_view' => 'fee_leakage_exceptions',
                    'frequency' => 'weekly',
                    'schedule_time' => '08:00',
                    'day_of_week' => 'Monday',
                    'recipients' => ['revenue.assurance@redhotdealz.audit', 'cfo.office@redhotdealz.audit'],
                    'currency' => 'NGN',
                    'mask_pii' => true,
                    'is_active' => true,
                    'created_by' => $admin?->id,
                ],
                [
                    'name' => 'Weekly Regulatory Ratio & GL DOA Governance Pack',
                    'target_view' => 'gl_doa_exceptions',
                    'frequency' => 'weekly',
                    'schedule_time' => '09:00',
                    'day_of_week' => 'Friday',
                    'recipients' => ['board.risk@redhotdealz.audit', 'chief.audit@redhotdealz.audit'],
                    'currency' => 'GBP',
                    'mask_pii' => true,
                    'is_active' => true,
                    'created_by' => $admin?->id,
                ],
            ];

            foreach ($defaultReports as $reportData) {
                ScheduledAuditReport::firstOrCreate(
                    ['name' => $reportData['name']],
                    $reportData,
                );
            }
        }
    }
}
