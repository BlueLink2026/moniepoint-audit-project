<?php

namespace Tests\Feature;

use App\Mail\ScheduledAuditReportMail;
use App\Models\ScheduledAuditReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MilestoneSevenReportsPolishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();
    }

    public function test_scheduled_reports_crud_run_now_mail_dispatch_and_rbac_work(): void
    {
        $this->withoutVite();
        Mail::fake();

        $auditor = User::factory()->auditor()->create();
        $viewer = User::factory()->viewer()->create();

        // Viewer can inspect schedules but cannot create
        $this->actingAs($viewer)
            ->get(route('audit.reports'))
            ->assertOk()
            ->assertSee('BigQuery Scheduled Reports');

        $this->actingAs($viewer)
            ->post(route('audit.reports.store'), [
                'name' => 'Unauthorized Schedule',
                'target_view' => 'fee_leakage_exceptions',
                'frequency' => 'daily',
                'schedule_time' => '08:00',
                'recipients_raw' => 'test@moniepoint.audit',
                'currency' => 'USD',
            ])
            ->assertForbidden();

        // Auditor creates multi-recipient weekly schedule with PII masking
        $this->actingAs($auditor)
            ->post(route('audit.reports.store'), [
                'name' => 'Weekly KYC Exceptions Digest',
                'target_view' => 'kyc_limit_breaches',
                'frequency' => 'weekly',
                'day_of_week' => 'Wednesday',
                'schedule_time' => '08:30',
                'recipients_raw' => "compliance@moniepoint.audit, chief.audit@moniepoint.audit\nboard@moniepoint.audit",
                'currency' => 'NGN',
                'mask_pii' => '1',
            ])
            ->assertRedirect(route('audit.reports'));

        $report = ScheduledAuditReport::where('name', 'Weekly KYC Exceptions Digest')->firstOrFail();
        $this->assertCount(3, $report->recipients);
        $this->assertTrue($report->mask_pii);

        // Trigger "Run & Send Now"
        $this->actingAs($auditor)
            ->post(route('audit.reports.run-now', $report))
            ->assertRedirect(route('audit.reports'));

        Mail::assertSent(ScheduledAuditReportMail::class, function (ScheduledAuditReportMail $mail) use ($report): bool {
            return $mail->report->is($report)
                && $mail->hasTo('compliance@moniepoint.audit')
                && $mail->hasTo('chief.audit@moniepoint.audit')
                && $mail->hasTo('board@moniepoint.audit')
                && $mail->rowCount > 0
                && str_contains($mail->csvContent, 'CUS-****');
        });

        $report->refresh();
        $this->assertNotNull($report->last_run_at);
        $this->assertGreaterThan(0, $report->last_row_count);

        // Audit trail captured dispatch
        $this->assertDatabaseHas('audit_trail_events', [
            'category' => 'EXPORT',
            'action' => 'Scheduled Report Dispatched',
            'target_resource' => 'kyc_limit_breaches',
        ]);

        // Toggle Pause & Resume
        $this->actingAs($auditor)->patch(route('audit.reports.toggle', $report))->assertRedirect();
        $this->assertFalse($report->fresh()->is_active);
        $this->actingAs($auditor)->patch(route('audit.reports.toggle', $report))->assertRedirect();
        $this->assertTrue($report->fresh()->is_active);

        // CLI scheduler command with --force dispatches active reports
        Mail::fake();
        $this->artisan('audit:run-scheduled-reports', ['--force' => true])->assertSuccessful();
        Mail::assertSent(ScheduledAuditReportMail::class, 1);

        // Delete schedule
        $this->actingAs($auditor)->delete(route('audit.reports.destroy', $report))->assertRedirect();
        $this->assertDatabaseMissing('scheduled_audit_reports', ['id' => $report->id]);
    }

    public function test_global_pii_masking_toggle_controls_tables_and_exports_for_admin_and_locks_viewer(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $viewer = User::factory()->viewer()->create();

        // Viewer is permanently masked even if they attempt toggle
        $this->actingAs($viewer)->postJson(route('preferences.pii'), ['masked' => false])->assertForbidden();
        $viewerCsv = $this->actingAs($viewer)->get(route('compliance.kyc.export'))->streamedContent();
        $this->assertStringContainsString('CUS-****', $viewerCsv);
        $this->assertStringContainsString('***@', $viewerCsv);

        // Admin unmasks PII and verifies raw customer_id appears in export
        $this->actingAs($admin)->postJson(route('preferences.pii'), ['masked' => false])->assertOk();
        $adminUnmaskedCsv = $this->actingAs($admin)->get(route('compliance.kyc.export'))->streamedContent();
        $this->assertStringNotContainsString('CUS-****', $adminUnmaskedCsv);

        // Admin re-masks PII and verifies audit trail recorded both governance toggles
        $this->actingAs($admin)->postJson(route('preferences.pii'), ['masked' => true])->assertOk();
        $this->assertDatabaseHas('audit_trail_events', ['action' => 'PII Masking Disabled']);
        $this->assertDatabaseHas('audit_trail_events', ['action' => 'PII Masking Enabled']);
    }
}
