<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MilestoneDOpsGeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_six_operational_performance_pages_and_csv_exports_render(): void
    {
        $this->withoutVite();
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('operations.uptime'))
            ->assertOk()
            ->assertSee('Channel Uptime');

        $this->actingAs($auditor)
            ->get(route('operations.failure-rates'))
            ->assertOk()
            ->assertSee('Failure Rates')
            ->assertSee('Overall Failure Rate');

        $this->actingAs($auditor)
            ->get(route('operations.processing-delays'))
            ->assertOk()
            ->assertSee('Processing Delays')
            ->assertSee('Peak Response Time');

        $this->actingAs($auditor)
            ->get(route('operations.cost-to-serve'))
            ->assertOk()
            ->assertSee('Cost-to-Serve Analysis');

        $this->actingAs($auditor)
            ->get(route('operations.ratios'))
            ->assertOk()
            ->assertSee('Financial &amp; Regulatory Ratios', false);

        $this->actingAs($auditor)
            ->get(route('operations.data-freshness'))
            ->assertOk()
            ->assertSee('Data Freshness')
            ->assertSee('Monitored Data Sources');

        foreach ([
            'operations.failure-rates.export',
            'operations.processing-delays.export',
            'operations.data-freshness.export',
        ] as $exportRoute) {
            $this->actingAs($auditor)
                ->get(route($exportRoute))
                ->assertOk()
                ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }
    }

    public function test_all_five_customer_geography_pages_and_export_render(): void
    {
        $this->withoutVite();
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('geography.map'))
            ->assertOk()
            ->assertSee('Global Country to State Geo Map');

        $this->actingAs($auditor)
            ->get(route('geography.behaviour'))
            ->assertOk()
            ->assertSee('Customer Behaviour')
            ->assertSee('Active Customers');

        $this->actingAs($auditor)
            ->get(route('geography.concentration'))
            ->assertOk()
            ->assertSee('Concentration Risk')
            ->assertSee('Top 10 Customers Share');

        $this->actingAs($auditor)
            ->get(route('geography.currency-mix'))
            ->assertOk()
            ->assertSee('Currency Mix')
            ->assertSee('Active Currencies');

        $this->actingAs($auditor)
            ->get(route('geography.cx'))
            ->assertOk()
            ->assertSee('Channel CX');

        $this->actingAs($auditor)
            ->get(route('geography.behaviour.export'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_strict_bigquery_mode_returns_503_on_milestone_d_pages_when_unavailable(): void
    {
        $this->withoutVite();
        config(['audit.bigquery.allow_local_fallback' => false]);

        $admin = User::factory()->admin()->create();

        foreach ([
            'operations.failure-rates',
            'operations.processing-delays',
            'operations.data-freshness',
            'geography.behaviour',
            'geography.concentration',
            'geography.currency-mix',
        ] as $routeName) {
            $this->actingAs($admin)
                ->get(route($routeName))
                ->assertStatus(503)
                ->assertSee('Unable to Load BigQuery Data')
                ->assertSee('Refresh Data');
        }
    }
}
