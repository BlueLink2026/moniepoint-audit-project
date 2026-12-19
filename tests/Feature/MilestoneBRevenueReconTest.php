<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MilestoneBRevenueReconTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_five_revenue_assurance_pages_and_csv_exports_render(): void
    {
        $this->withoutVite();
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('revenue.expected'))
            ->assertOk()
            ->assertSee('Expected Revenue')
            ->assertSee('Total Expected Fees');

        $this->actingAs($auditor)
            ->get(route('revenue.actual'))
            ->assertOk()
            ->assertSee('Actual Revenue')
            ->assertSee('Actual Collected Fees');

        $this->actingAs($auditor)
            ->get(route('revenue.fee-leakage'))
            ->assertOk()
            ->assertSee('Fee Leakage Exceptions');

        $this->actingAs($auditor)
            ->get(route('revenue.overcharging'))
            ->assertOk()
            ->assertSee('Overcharging')
            ->assertSee('Total Overcharged');

        $this->actingAs($auditor)
            ->get(route('revenue.recovery'))
            ->assertOk()
            ->assertSee('Recovery')
            ->assertSee('Total Recovered');

        foreach (['revenue.summary.export', 'revenue.overcharging.export', 'revenue.recovery.export'] as $exportRoute) {
            $this->actingAs($auditor)
                ->get(route($exportRoute))
                ->assertOk()
                ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }
    }

    public function test_all_four_reconciliation_pages_and_csv_exports_render(): void
    {
        $this->withoutVite();
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('reconciliation.aging'))
            ->assertOk()
            ->assertSee('Reconciliation Aging');

        $this->actingAs($auditor)
            ->get(route('reconciliation.breaks'))
            ->assertOk()
            ->assertSee('Partner Settlement Breaks');

        $this->actingAs($auditor)
            ->get(route('reconciliation.differences'))
            ->assertOk()
            ->assertSee('Settlement Differences')
            ->assertSee('Total Short-Pays');

        $this->actingAs($auditor)
            ->get(route('reconciliation.fee-recon'))
            ->assertOk()
            ->assertSee('Fee Reconciliation')
            ->assertSee('Fee Match Rate');

        foreach (['reconciliation.differences.export', 'reconciliation.fee-recon.export'] as $exportRoute) {
            $this->actingAs($auditor)
                ->get(route($exportRoute))
                ->assertOk()
                ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }
    }

    public function test_viewer_cannot_update_recovery_or_settlement_difference_status(): void
    {
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)
            ->patch(route('revenue.recovery.status', 'RCV-2026-0001'), [
                'recovery_status' => 'Recovered',
                'shortfall_usd' => 500,
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->patch(route('reconciliation.differences.status', 'SDF-2026-0001'), [
                'status' => 'Resolved',
            ])
            ->assertForbidden();
    }

    public function test_strict_bigquery_mode_returns_503_on_milestone_b_pages_when_unavailable(): void
    {
        $this->withoutVite();
        config(['audit.bigquery.allow_local_fallback' => false]);

        $admin = User::factory()->admin()->create();

        foreach ([
            'revenue.expected',
            'revenue.actual',
            'revenue.overcharging',
            'revenue.recovery',
            'reconciliation.differences',
            'reconciliation.fee-recon',
        ] as $routeName) {
            $this->actingAs($admin)
                ->get(route($routeName))
                ->assertStatus(503)
                ->assertSee('Unable to Load BigQuery Data')
                ->assertSee('Refresh Data');
        }
    }
}
