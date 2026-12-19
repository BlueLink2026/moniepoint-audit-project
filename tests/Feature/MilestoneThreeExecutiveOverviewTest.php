<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MilestoneThreeExecutiveOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();
    }

    public function test_executive_overview_renders_hero_kpis_aging_bars_and_control_priorities(): void
    {
        $this->withoutVite();
        $user = User::factory()->auditor()->create();

        $response = $this->actingAs($user)->get(route('overview.exposure'));

        $response->assertOk();
        $response->assertSee('Unreconciled');
        $response->assertSee('Review aging');
        $response->assertSee('Potential Fee Leakage');
        $response->assertSee('Inspect shortfalls');
        $response->assertSee('Fraud Alerts');
        $response->assertSee('Triage alerts');
        $response->assertSee('Unmatched payments by age');
        $response->assertSee('Control priorities');
        $response->assertSee('Critical findings');
        $response->assertSee('Completed checks');
        $response->assertSee('Overdue actions');
        $response->assertSee('14+ days');
        $response->assertSee('Global Consolidated Regulatory Ratios');
    }

    public function test_executive_overview_respects_currency_switcher(): void
    {
        $this->withoutVite();
        $user = User::factory()->auditor()->create();

        $this->actingAs($user)
            ->post(route('preferences.currency'), ['currency' => 'GBP'])
            ->assertRedirect();

        $response = $this->actingAs($user)->get(route('overview.exposure'));

        $response->assertOk();
        $response->assertSee('GBP');
        $response->assertSee('£');
    }

    public function test_control_priorities_page_and_csv_export_work(): void
    {
        $this->withoutVite();
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->get(route('overview.priorities'))
            ->assertOk()
            ->assertSee('Control Priorities &amp; Assurance Register', false)
            ->assertSee('CP-01');

        $csvResponse = $this->actingAs($user)->get(route('overview.priorities.export'));
        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));
        $this->assertStringContainsString('Control ID', $csvResponse->streamedContent());
    }

    public function test_financial_regulatory_ratios_renders_24_month_charts_entity_switch_and_csv(): void
    {
        $this->withoutVite();
        $user = User::factory()->viewer()->create();

        $response = $this->actingAs($user)->get(route('overview.ratios', ['entity' => 'Nigeria (CBN)']));

        $response->assertOk();
        $response->assertSee('Financial &amp; Regulatory Ratios', false);
        $response->assertSee('Nigeria (CBN)');
        $response->assertSee('chart-car');
        $response->assertSee('chart-liquidity');
        $response->assertSee('chart-npl');
        $response->assertSee('chart-cti');
        $response->assertSee('Breach Flagged');

        $csvResponse = $this->actingAs($user)->get(route('overview.ratios.export', ['entity' => 'Nigeria (CBN)']));
        $csvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('content-type'));
        $content = $csvResponse->streamedContent();
        $this->assertStringContainsString('CAR (%)', $content);
        $this->assertStringContainsString('Nigeria (CBN)', $content);
    }
}
