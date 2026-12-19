<?php

namespace Tests\Feature;

use App\Models\RiskAuditPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecordInspectorModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_inspector_endpoint_returns_structured_audit_details_and_enforces_viewer_pii_masking(): void
    {
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $viewer = User::factory()->viewer()->create();

        $response = $this->actingAs($viewer)
            ->postJson(route('audit.inspect-record'), [
                'type' => 'customer',
                'id' => 'CUST-3388',
            ]);

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('category', 'Customer Profile');

        // Viewer must always receive masked customer identifier
        $this->assertNotSame('CUST-3388', $response->json('title'));
        $this->assertStringContainsString('****', (string) $response->json('title'));

        // Test local audit plan inspection
        $plan = RiskAuditPlan::create([
            'plan_id' => 'PLN-2026-099',
            'business_unit' => 'Treasury Operations',
            'region' => 'Nigeria',
            'audit_cycle' => '2026-Q4',
            'inherent_risk_score' => 84,
            'control_effectiveness_score' => 70,
            'residual_risk_score' => 58,
            'risk_rating' => 'High',
            'assigned_auditor' => 'Amina Adeyemi',
            'cycle_status' => 'Fieldwork',
            'open_findings' => 4,
            'remediation_deadline' => now()->addDays(30)->format('Y-m-d'),
            'scope_notes' => 'FX settlement review',
        ]);

        $this->actingAs($viewer)
            ->postJson(route('audit.inspect-record'), [
                'type' => 'audit_plan',
                'id' => (string) $plan->id,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('title', 'Treasury Operations');

        $this->actingAs($viewer)
            ->postJson(route('audit.inspect-record'), [
                'type' => 'state_transactions',
                'id' => 'Ogun',
                'context' => ['country' => 'Nigeria', 'state_region' => 'Ogun', 'page' => 1],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('title', 'Ogun, Nigeria');
    }

    public function test_record_inspector_modal_is_mounted_in_master_layout_and_table_rows_are_clickable(): void
    {
        $this->withoutVite();
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('geography.behaviour'))
            ->assertOk()
            ->assertSee('Audit Record Details')
            ->assertSee('Customer Activity Ledger')
            ->assertDontSee('customer_behaviour_concentration');
    }
}
