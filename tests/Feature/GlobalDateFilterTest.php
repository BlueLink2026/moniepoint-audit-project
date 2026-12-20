<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BigQueryService;
use App\Support\AuditDateFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalDateFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();
    }

    public function test_date_filter_bar_renders_and_updates_session_range(): void
    {
        $this->withoutVite();
        $auditor = User::factory()->auditor()->create();

        $this->actingAs($auditor)
            ->get(route('overview.exposure'))
            ->assertOk()
            ->assertSee('Date Filter')
            ->assertSee('global-date-from')
            ->assertSee('global-date-to');

        // Apply custom date range
        $this->actingAs($auditor)
            ->post(route('preferences.date-range'), [
                'preset' => 'custom',
                'date_from' => '2026-01-01',
                'date_to' => '2026-06-30',
            ])
            ->assertRedirect();

        $this->actingAs($auditor)
            ->get(route('overview.exposure'))
            ->assertOk()
            ->assertSee('Active: 2026-01-01 to 2026-06-30');

        // Apply preset & clear back to All Time
        $this->actingAs($auditor)
            ->postJson(route('preferences.date-range'), ['preset' => '30d'])
            ->assertOk()
            ->assertJsonPath('dateRange.active', true)
            ->assertJsonPath('dateRange.preset', '30d');

        $this->actingAs($auditor)
            ->postJson(route('preferences.date-range'), ['preset' => 'all'])
            ->assertOk()
            ->assertJsonPath('dateRange.active', false)
            ->assertJsonPath('dateRange.preset', 'all');
    }

    public function test_global_date_filter_narrows_fetched_transactions_and_rewrites_bigquery_sql_safely(): void
    {
        $bq = app(BigQueryService::class);
        $allCount = count($bq->fetchTable('transactions', [], 5000)['rows']);

        session()->put('audit_date_preset', 'custom');
        session()->put('audit_date_from', '2026-01-01');
        session()->put('audit_date_to', '2026-03-31');

        $filteredRows = $bq->fetchTable('transactions', [], 5000)['rows'];
        $this->assertLessThan($allCount, count($filteredRows));
        foreach ($filteredRows as $row) {
            $d = substr((string) $row['transaction_date'], 0, 10);
            $this->assertGreaterThanOrEqual('2026-01-01', $d);
            $this->assertLessThanOrEqual('2026-03-31', $d);
        }

        // Verify BigQuery SQL inline subquery wrapping preserves syntax and skips INFORMATION_SCHEMA / storefront feed
        $wrapped = AuditDateFilter::applyToBigQuerySql(
            "SELECT country, COUNT(*) FROM `moniepoint-continuous-audit.transactions.public_transactions` WHERE status = 'Success' GROUP BY country",
            'transactions'
        );
        $this->assertStringContainsString("CAST(`transaction_date` AS STRING) >= '2026-01-01'", $wrapped);
        $this->assertStringContainsString("CAST(`transaction_date` AS STRING) <= '2026-03-31'", $wrapped);

        $monthlyWrapped = AuditDateFilter::applyToBigQuerySql(
            'SELECT period_month, SUM(expected_fees_usd) FROM `transactions.revenue_summary_monthly` GROUP BY period_month',
            'transactions'
        );
        $this->assertStringContainsString("CAST(`period_month` AS STRING) >= '2026-01'", $monthlyWrapped);
        $this->assertStringContainsString("CAST(`period_month` AS STRING) <= '2026-03'", $monthlyWrapped);

        $storefrontSql = 'SELECT * FROM `moniepoint-continuous-audit.transactions.continuous__audit_storefront__activity` LIMIT 50';
        $this->assertSame($storefrontSql, AuditDateFilter::applyToBigQuerySql($storefrontSql, 'transactions'));
    }
}
