<?php

namespace Tests\Feature;

use App\Models\AuditCaseDisposition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MilestoneFourOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();
    }

    public function test_fee_leakage_page_and_pii_masked_csv_export_work(): void
    {
        $this->withoutVite();
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)
            ->get(route('revenue.fee-leakage'))
            ->assertOk()
            ->assertSee('Fee Leakage Exceptions')
            ->assertSee('chart-leakage-channel')
            ->assertSee('chart-leakage-currency')
            ->assertSee('CUS-****');

        $csv = $this->actingAs($viewer)->get(route('revenue.fee-leakage.export'));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
        $content = $csv->streamedContent();
        $this->assertStringContainsString('Exception ID', $content);
        $this->assertStringContainsString('CUS-****', $content);
    }

    public function test_cost_to_serve_page_highlights_loss_making_corridors_and_exports_csv(): void
    {
        $this->withoutVite();
        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('revenue.cost-to-serve'))
            ->assertOk()
            ->assertSee('Cost-to-Serve Analysis')
            ->assertSee('chart-cts-monthly')
            ->assertSee('chart-cts-channel')
            ->assertSee('Loss-Making');

        $csv = $this->actingAs($auditor)->get(route('revenue.cost-to-serve.export'));
        $csv->assertOk();
        $this->assertStringContainsString('Loss Making', $csv->streamedContent());
    }

    public function test_fraud_monitoring_triage_persists_for_auditor_and_blocks_viewer(): void
    {
        $this->withoutVite();
        $auditor = User::factory()->auditor()->create();
        $viewer = User::factory()->viewer()->create();

        $alertId = (string) DB::table('bq_fraud_alerts')->value('alert_id');
        $this->assertNotSame('', $alertId);

        $this->actingAs($auditor)
            ->get(route('fraud.alerts'))
            ->assertOk()
            ->assertSee('Fraud Monitoring &amp; Alerts', false)
            ->assertSee('Late-Night High-Value')
            ->assertSee('Rapid Velocity')
            ->assertSee('Sub-$10k Structuring')
            ->assertSee('chart-fraud-scatter');

        $this->actingAs($auditor)
            ->get(route('fraud.velocity'))
            ->assertOk()
            ->assertSee('Velocity &amp; Structuring Patterns', false)
            ->assertSee('chart-fraud-hourly');

        // Viewer cannot triage
        $this->actingAs($viewer)
            ->patch(route('fraud.alerts.triage', $alertId), ['triage_status' => 'Escalated to AML'])
            ->assertForbidden();

        // Auditor can triage
        $this->actingAs($auditor)
            ->patch(route('fraud.alerts.triage', $alertId), ['triage_status' => 'Escalated to AML'])
            ->assertRedirect();

        $this->assertDatabaseHas(AuditCaseDisposition::class, [
            'module' => 'fraud_alerts',
            'record_id' => $alertId,
            'status' => 'Escalated to AML',
        ]);

        $csv = $this->actingAs($auditor)->get(route('fraud.alerts.export'));
        $csv->assertOk();
        $this->assertStringContainsString('Typology', $csv->streamedContent());
    }

    public function test_reconciliation_aging_breaks_and_escalation_status_work(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $viewer = User::factory()->viewer()->create();

        $reconId = (string) DB::table('bq_reconciliation_aging')->value('recon_id');
        $this->assertNotSame('', $reconId);

        $this->actingAs($admin)
            ->get(route('reconciliation.aging', ['bucket' => '14+ Days']))
            ->assertOk()
            ->assertSee('Reconciliation Aging (3 / 7 / 14+ Days)')
            ->assertSee('chart-recon-stacked')
            ->assertSee('14+ Days Critical');

        $this->actingAs($admin)
            ->get(route('reconciliation.breaks'))
            ->assertOk()
            ->assertSee('Partner Settlement Breaks')
            ->assertSee('chart-break-reasons');

        // Viewer cannot update status
        $this->actingAs($viewer)
            ->patch(route('reconciliation.aging.status', $reconId), ['status' => 'Resolved'])
            ->assertForbidden();

        // Admin can update status
        $this->actingAs($admin)
            ->patch(route('reconciliation.aging.status', $reconId), ['status' => 'Resolved'])
            ->assertRedirect();

        $this->assertDatabaseHas(AuditCaseDisposition::class, [
            'module' => 'reconciliation_aging',
            'record_id' => $reconId,
            'status' => 'Resolved',
        ]);

        $csv = $this->actingAs($admin)->get(route('reconciliation.aging.export'));
        $csv->assertOk();
        $this->assertStringContainsString('Settlement Partner', $csv->streamedContent());
    }
}
