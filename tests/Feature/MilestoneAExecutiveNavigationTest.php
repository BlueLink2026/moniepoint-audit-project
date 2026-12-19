<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MilestoneAExecutiveNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_navigation_config_contains_exact_8_sections_and_41_menu_items(): void
    {
        $navigation = config('audit.navigation');

        $this->assertCount(8, $navigation);

        $expectedCounts = [
            'Executive Overview' => 4,
            'Revenue Assurance' => 5,
            'Fraud & AML' => 4,
            'Reconciliation' => 4,
            'Compliance & KYC' => 5,
            'Operational Performance' => 6,
            'Customer & Geography' => 5,
            'Audit & Remediation' => 8,
        ];

        $total = 0;
        foreach ($navigation as $section) {
            $label = $section['label'];
            $this->assertArrayHasKey($label, $expectedCounts);
            $this->assertCount($expectedCounts[$label], $section['items'], "Unexpected item count for {$label}");
            $total += count($section['items']);
        }

        $this->assertSame(41, $total);
    }

    public function test_all_41_navigation_routes_render_successfully_for_authenticated_admin(): void
    {
        $this->withoutVite();
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $admin = User::factory()->admin()->create();

        foreach (config('audit.navigation') as $section) {
            foreach ($section['items'] as $item) {
                $response = $this->actingAs($admin)->get(route($item['route']));
                $response->assertOk();
                $response->assertSee($item['label']);
            }
        }
    }

    public function test_executive_overview_four_pages_and_csv_exports_work(): void
    {
        $this->withoutVite();
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('overview.exposure'))
            ->assertOk()
            ->assertSee('Financial Exposure')
            ->assertSee('Unreconciled');

        $this->actingAs($auditor)
            ->get(route('overview.critical-findings'))
            ->assertOk()
            ->assertSee('Critical Findings')
            ->assertSee('Active Financial Impact');

        $this->actingAs($auditor)
            ->get(route('overview.control-health'))
            ->assertOk()
            ->assertSee('Control Health')
            ->assertSee('Active Automated Controls');

        $this->actingAs($auditor)
            ->get(route('overview.trends'))
            ->assertOk()
            ->assertSee('Trends')
            ->assertSee('Cumulative Gross Volume');

        foreach (['overview.critical-findings.export', 'overview.control-health.export', 'overview.trends.export'] as $exportRoute) {
            $this->actingAs($auditor)
                ->get(route($exportRoute))
                ->assertOk()
                ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }
    }

    public function test_strict_bigquery_mode_returns_503_on_new_executive_pages_when_unavailable(): void
    {
        $this->withoutVite();
        config(['audit.bigquery.allow_local_fallback' => false]);

        $admin = User::factory()->admin()->create();

        foreach (['overview.critical-findings', 'overview.control-health', 'overview.trends'] as $routeName) {
            $this->actingAs($admin)
                ->get(route($routeName))
                ->assertStatus(503)
                ->assertSee('Unable to Load BigQuery Data')
                ->assertSee('Refresh Data');
        }
    }
}
