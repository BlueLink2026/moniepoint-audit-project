<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MilestoneCFraudComplianceTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_four_fraud_aml_pages_and_risk_score_export_render(): void
    {
        $this->withoutVite();
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('fraud.alerts'))
            ->assertOk()
            ->assertSee('Fraud Monitoring &amp; Alerts', false);

        $this->actingAs($auditor)
            ->get(route('fraud.risk-score'))
            ->assertOk()
            ->assertSee('Risk Score')
            ->assertSee('Average Risk Score');

        $this->actingAs($auditor)
            ->get(route('fraud.velocity'))
            ->assertOk()
            ->assertSee('Velocity &amp; Structuring Patterns', false);

        $this->actingAs($auditor)
            ->get(route('fraud.outcomes'))
            ->assertOk()
            ->assertSee('Alert Outcomes')
            ->assertSee('Alert Disposition Funnel');

        $this->actingAs($auditor)
            ->get(route('fraud.risk-score.export'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_all_five_compliance_kyc_pages_and_card_exports_render(): void
    {
        $this->withoutVite();
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('compliance.expired-documents'))
            ->assertOk()
            ->assertSee('Expired Documents')
            ->assertSee('Expired-Doc Exposure');

        $this->actingAs($auditor)
            ->get(route('compliance.incomplete-verification'))
            ->assertOk()
            ->assertSee('Incomplete Verification')
            ->assertSee('Missing ID Cases');

        $this->actingAs($auditor)
            ->get(route('compliance.gl-doa'))
            ->assertOk()
            ->assertSee('GL &amp; Delegation of Authority (DOA)', false);

        $this->actingAs($auditor)
            ->get(route('compliance.card-expiration'))
            ->assertOk()
            ->assertSee('Card Expiration')
            ->assertSee('Post-Expiry Active Breaches');

        $this->actingAs($auditor)
            ->get(route('compliance.card-usage'))
            ->assertOk()
            ->assertSee('Card Usage Exceptions')
            ->assertSee('Flagged Card Volume');

        foreach (['compliance.card-expiration.export', 'compliance.card-usage.export'] as $exportRoute) {
            $this->actingAs($auditor)
                ->get(route($exportRoute))
                ->assertOk()
                ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }
    }

    public function test_viewer_cannot_update_card_usage_exception_status(): void
    {
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)
            ->patch(route('compliance.card-usage.status', 'CUE-2026-0001'), [
                'status' => 'Card Blocked',
            ])
            ->assertForbidden();
    }

    public function test_strict_bigquery_mode_returns_503_on_milestone_c_pages_when_unavailable(): void
    {
        $this->withoutVite();
        config(['audit.bigquery.allow_local_fallback' => false]);

        $admin = User::factory()->admin()->create();

        foreach ([
            'fraud.risk-score',
            'fraud.outcomes',
            'compliance.expired-documents',
            'compliance.incomplete-verification',
            'compliance.card-expiration',
            'compliance.card-usage',
        ] as $routeName) {
            $this->actingAs($admin)
                ->get(route($routeName))
                ->assertStatus(503)
                ->assertSee('Unable to Load BigQuery Data')
                ->assertSee('Refresh Data');
        }
    }
}
