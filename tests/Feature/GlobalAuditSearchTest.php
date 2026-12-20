<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GlobalAuditSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalAuditSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();
    }

    public function test_header_search_bar_renders_on_dashboards(): void
    {
        $this->withoutVite();
        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('overview.exposure'))
            ->assertOk()
            ->assertSee('global-audit-search')
            ->assertSee(route('audit.search'));
    }

    public function test_inline_parameter_syntax_parses_into_structured_filters(): void
    {
        $service = app(GlobalAuditSearchService::class);

        $filters = $service->normalizeFilters([
            'q' => 'country:Nigeria channel:"Online Card" min:5000 max:25000 status:Failed currency:NGN from:2026-01-01 to:2026-12-31 Ogun',
        ]);

        $this->assertSame('Ogun', $filters['q']);
        $this->assertSame('Nigeria', $filters['country']);
        $this->assertSame('Online Card', $filters['channel']);
        $this->assertSame(5000.0, $filters['min_amount']);
        $this->assertSame(25000.0, $filters['max_amount']);
        $this->assertSame('Failed', $filters['status']);
        $this->assertSame('NGN', $filters['currency']);
        $this->assertSame('2026-01-01', $filters['date_from']);
        $this->assertSame('2026-12-31', $filters['date_to']);
    }

    public function test_global_search_page_suggest_and_export_enforce_pii_masking(): void
    {
        $this->withoutVite();
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)
            ->get(route('audit.search', ['country' => 'Nigeria', 'min_amount' => 100]))
            ->assertOk()
            ->assertSee('Global Audit Search')
            ->assertSee('CUS-****');

        $suggest = $this->actingAs($viewer)
            ->getJson(route('audit.search.suggest', ['q' => 'Nigeria']));

        $suggest->assertOk()
            ->assertJsonStructure([
                'groups' => [
                    '*' => ['label', 'scope', 'total', 'items'],
                ],
                'total',
            ]);

        foreach ($suggest->json('groups') as $group) {
            if ($group['scope'] === 'customers') {
                foreach ($group['items'] as $item) {
                    $this->assertNull($item['inspect']);
                }
            }
        }

        $csv = $this->actingAs($viewer)->get(route('audit.search.export', ['country' => 'Nigeria']));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));
        $this->assertStringContainsString('CUS-****', $csv->streamedContent());

        $this->assertDatabaseHas('audit_trail_events', [
            'category' => 'EXPORT',
            'action' => 'Global Audit Search Exported',
        ]);
    }
}
