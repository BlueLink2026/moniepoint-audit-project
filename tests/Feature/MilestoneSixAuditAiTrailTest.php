<?php

namespace Tests\Feature;

use App\Models\AuditTrailEvent;
use App\Models\RiskAuditPlan;
use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MilestoneSixAuditAiTrailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();
    }

    public function test_risk_based_audit_planning_crud_and_rbac_work(): void
    {
        $this->withoutVite();
        $auditor = User::factory()->auditor()->create();
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)
            ->get(route('audit.planning'))
            ->assertOk()
            ->assertSee('Risk-Based Audit Planning Matrix')
            ->assertSee('chart-audit-risk-matrix');

        // Viewer cannot create
        $this->actingAs($viewer)
            ->post(route('audit.planning.store'), [
                'business_unit' => 'Unauthorized Unit',
                'region' => 'Nigeria',
                'audit_cycle' => '2026-Q4',
                'inherent_risk_score' => 90,
                'control_effectiveness_score' => 50,
                'assigned_auditor' => 'Viewer',
                'cycle_status' => 'Planned',
                'open_findings' => 1,
                'remediation_deadline' => '2027-02-01',
            ])
            ->assertForbidden();

        // Auditor creates plan
        $this->actingAs($auditor)
            ->post(route('audit.planning.store'), [
                'business_unit' => 'Cross-Border FX Clearing',
                'region' => 'United Kingdom',
                'audit_cycle' => '2026-Q4',
                'inherent_risk_score' => 92,
                'control_effectiveness_score' => 55,
                'assigned_auditor' => 'Daniel Okafor',
                'cycle_status' => 'In Fieldwork',
                'open_findings' => 4,
                'remediation_deadline' => '2027-01-20',
                'scope_notes' => 'Review SWIFT Nostro tolerances.',
            ])
            ->assertRedirect(route('audit.planning'));

        $plan = RiskAuditPlan::where('business_unit', 'Cross-Border FX Clearing')->firstOrFail();
        $this->assertSame('High', $plan->risk_rating);
        $this->assertGreaterThanOrEqual(52, $plan->residual_risk_score);

        // Auditor updates plan
        $this->actingAs($auditor)
            ->patch(route('audit.planning.update', $plan), [
                'business_unit' => 'Cross-Border FX Clearing',
                'region' => 'United Kingdom',
                'audit_cycle' => '2026-Q4',
                'inherent_risk_score' => 50,
                'control_effectiveness_score' => 90,
                'assigned_auditor' => 'Amina Adeyemi',
                'cycle_status' => 'Completed',
                'open_findings' => 0,
                'remediation_deadline' => '2027-01-20',
            ])
            ->assertRedirect(route('audit.planning'));

        $plan->refresh();
        $this->assertSame('Low', $plan->risk_rating);
        $this->assertSame('Completed', $plan->cycle_status);

        // Auditor deletes plan
        $this->actingAs($auditor)
            ->delete(route('audit.planning.destroy', $plan))
            ->assertRedirect(route('audit.planning'));

        $this->assertDatabaseMissing('bq_risk_audit_plans', ['id' => $plan->id]);

        // Verify all CRUD events logged in audit trail
        $this->assertDatabaseHas('audit_trail_events', ['action' => 'Audit Plan Created']);
        $this->assertDatabaseHas('audit_trail_events', ['action' => 'Audit Plan Updated']);
        $this->assertDatabaseHas('audit_trail_events', ['action' => 'Audit Plan Deleted']);
    }

    public function test_gemini_ai_assistant_executes_read_only_sql_masks_pii_and_exports_csv(): void
    {
        $this->withoutVite();
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)
            ->get(route('audit.ai'))
            ->assertOk()
            ->assertSee('RedHotDealz Audit AI')
            ->assertSee('What would you like to audit today?')
            ->assertDontSee('Connected BigQuery Schema (12 Tables)');

        $queryResponse = $this->actingAs($viewer)
            ->postJson(route('audit.ai.query'), [
                'prompt' => 'Show Tier 1 KYC limit breaches above $1,000',
                'history' => [
                    ['role' => 'user', 'content' => 'Hello'],
                    ['role' => 'assistant', 'content' => 'Hello! How can I assist your audit review?'],
                ],
            ]);

        $queryResponse->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure([
                'ok',
                'result' => [
                    'prompt',
                    'summary',
                    'sql',
                    'columns',
                    'column_labels',
                    'rows',
                    'row_inspectors',
                    'follow_ups',
                    'total_rows',
                    'export_token',
                    'export_url',
                ],
            ]);

        $result = $queryResponse->json('result');
        $this->assertStringStartsWith('SELECT', strtoupper(trim($result['sql'])));
        $this->assertGreaterThan(0, $result['total_rows']);
        $this->assertStringContainsString('CUS-****', (string) ($result['rows'][0]['customer_id'] ?? ''));
        $this->assertNotEmpty($result['follow_ups']);
        $this->assertArrayHasKey('customer_id', $result['column_labels']);
        // Viewer has PII masking enforced, so raw customer_id must not leak in row_inspectors
        $this->assertNull($result['row_inspectors'][0] ?? null);

        // Export CSV using cached export token
        $csvResponse = $this->actingAs($viewer)->get($result['export_url']);
        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));
        $this->assertStringContainsString('CUS-****', $csvResponse->streamedContent());

        // Verify AI query AND CSV export were both logged to audit trail
        $this->assertDatabaseHas('audit_trail_events', [
            'category' => 'AI_QUERY',
            'action' => 'Gemini CAATs Query Executed',
        ]);
        $this->assertDatabaseHas('audit_trail_events', [
            'category' => 'EXPORT',
            'target_resource' => 'audit.ai.export',
        ]);
    }

    public function test_tamper_evident_audit_trail_logs_events_exports_chronicle_json_and_detects_tampering(): void
    {
        $this->withoutVite();

        // Trigger login event via credential auth
        $admin = User::factory()->admin()->create([
            'password' => \Illuminate\Support\Facades\Hash::make('AuditAdmin!2026'),
        ]);

        $this->post(route('login.attempt'), [
            'email' => $admin->email,
            'password' => 'AuditAdmin!2026',
        ])->assertRedirect(route('overview.exposure'));

        // Trigger CSV export event
        $this->actingAs($admin)->get(route('overview.priorities.export'))->assertOk();

        // Inspect trail page
        $this->actingAs($admin)
            ->get(route('audit.trail'))
            ->assertOk()
            ->assertSee('Tamper-Evident Audit Trail')
            ->assertSee('SHA-256 Chain Verified')
            ->assertSee('Password Login');

        // Export Chronicle NDJSON
        $ndjson = $this->actingAs($admin)->get(route('audit.trail.export'));
        $ndjson->assertOk();
        $content = $ndjson->streamedContent();
        $this->assertStringContainsString('REDHOTDEALZ_CONTINUOUS_AUDIT', $content);
        $this->assertStringContainsString('event_hash', $content);

        // Verify chain integrity passes before tampering
        $trailService = app(AuditTrailService::class);
        $this->assertTrue($trailService->verifyChainIntegrity()['valid']);

        // Simulate tampering directly in DB and verify tamper detection triggers
        $first = AuditTrailEvent::query()->orderBy('id')->firstOrFail();
        DB::table('audit_trail_events')
            ->where('id', $first->id)
            ->update(['action' => 'Tampered Action']);

        $check = $trailService->verifyChainIntegrity();
        $this->assertFalse($check['valid']);
        $this->assertSame($first->id, $check['broken_event_id']);
    }
}
