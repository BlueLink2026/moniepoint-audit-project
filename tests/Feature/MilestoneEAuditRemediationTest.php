<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MilestoneEAuditRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_eight_audit_remediation_pages_and_csv_exports_render(): void
    {
        $this->withoutVite();
        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();

        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('audit.open-findings'))
            ->assertOk()
            ->assertSee('Open Findings')
            ->assertSee('Open Financial Exposure');

        $this->actingAs($auditor)
            ->get(route('audit.overdue-actions'))
            ->assertOk()
            ->assertSee('Overdue Actions')
            ->assertSee('Overdue Impact at Risk');

        $this->actingAs($auditor)
            ->get(route('audit.closure-evidence'))
            ->assertOk()
            ->assertSee('Closure Evidence')
            ->assertSee('Verified &amp; Closed', false);

        $this->actingAs($auditor)
            ->get(route('audit.trail'))
            ->assertOk()
            ->assertSee('Tamper-Evident Audit Trail');

        $this->actingAs($auditor)
            ->get(route('audit.control-scripts'))
            ->assertOk()
            ->assertSee('Control Scripts (Automated Audit Tests)')
            ->assertSee('Active Audit Tests');

        $this->actingAs($auditor)
            ->get(route('audit.access-reviews'))
            ->assertOk()
            ->assertSee('Access Reviews')
            ->assertSee('Total Access Reviews');

        $this->actingAs($auditor)
            ->get(route('audit.people-rewards'))
            ->assertOk()
            ->assertSee('People &amp; Reward Review', false);

        $this->actingAs($auditor)
            ->get(route('audit.data-governance'))
            ->assertOk()
            ->assertSee('Data Governance')
            ->assertSee('Governed Data Sources');

        foreach (['open', 'overdue', 'evidence'] as $mode) {
            $this->actingAs($auditor)
                ->get(route('audit.findings.export', ['mode' => $mode]))
                ->assertOk()
                ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }

        foreach (['audit.access-reviews.export', 'audit.data-governance.export'] as $exportRoute) {
            $this->actingAs($auditor)
                ->get(route($exportRoute))
                ->assertOk()
                ->assertHeader('content-type', 'text/csv; charset=UTF-8');
        }
    }

    public function test_zero_navigation_menu_items_use_placeholder_module_shell(): void
    {
        foreach (config('audit.navigation') as $section) {
            foreach ($section['items'] as $item) {
                $route = Route::getRoutes()->getByName($item['route']);
                $this->assertNotNull($route, "Route [{$item['route']}] is missing.");
                $this->assertStringNotContainsString(
                    'ModulePageController',
                    $route->getActionName(),
                    "Navigation item [{$item['label']}] still points to placeholder ModulePageController.",
                );
            }
        }
    }

    public function test_viewer_cannot_mutate_findings_access_reviews_or_governance_attestations(): void
    {
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)
            ->patch(route('audit.findings.status', 'FND-2026-001'), ['status' => 'Closed'])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->patch(route('audit.access-reviews.decision', 'ACR-2026-001'), ['decision' => 'Certified'])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->patch(route('audit.data-governance.attest', 'GOV-001'))
            ->assertForbidden();
    }

    public function test_strict_bigquery_mode_returns_503_on_milestone_e_pages_when_unavailable(): void
    {
        $this->withoutVite();
        config(['audit.bigquery.allow_local_fallback' => false]);

        $admin = User::factory()->admin()->create();

        foreach ([
            'audit.open-findings',
            'audit.overdue-actions',
            'audit.closure-evidence',
            'audit.control-scripts',
            'audit.access-reviews',
            'audit.data-governance',
        ] as $routeName) {
            $this->actingAs($admin)
                ->get(route($routeName))
                ->assertStatus(503)
                ->assertSee('Unable to Load BigQuery Data')
                ->assertSee('Refresh Data');
        }
    }
}
