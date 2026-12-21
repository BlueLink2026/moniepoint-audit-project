<?php

namespace Tests\Feature;

use App\Exceptions\UnsafeSqlException;
use App\Models\User;
use App\Services\BigQueryService;
use App\Support\CurrencyConverter;
use App\Support\PiiMasker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MilestoneTwoDataFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_read_only_sql_guard_allows_select_and_cte_and_blocks_mutations(): void
    {
        $service = app(BigQueryService::class);

        // Allowed queries
        $service->assertReadOnlySql('SELECT * FROM `audit_data.transactions` LIMIT 10');
        $service->assertReadOnlySql("/* audit check */\nWITH cte AS (SELECT 'DELETE' AS label, amount_usd FROM `audit_data.transactions`) SELECT * FROM cte");
        $this->assertTrue(true);

        // Disallowed queries
        $unsafeQueries = [
            'DROP TABLE audit_data.transactions',
            'DELETE FROM audit_data.fraud_alerts WHERE 1=1',
            'UPDATE audit_data.risk_audit_plans SET risk_rating = "Low"',
            'INSERT INTO audit_data.fraud_alerts VALUES (1)',
            'TRUNCATE TABLE audit_data.gl_doa_exceptions',
            'SELECT * FROM audit_data.transactions; DROP TABLE audit_data.transactions',
            'CREATE TABLE audit_data.hack (id INT64)',
        ];

        foreach ($unsafeQueries as $sql) {
            try {
                $service->assertReadOnlySql($sql);
                $this->fail("Expected UnsafeSqlException for query: {$sql}");
            } catch (UnsafeSqlException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_currency_converter_supports_usd_ngn_gbp_and_eur(): void
    {
        $converter = app(CurrencyConverter::class);

        $this->assertSame(1000.0, $converter->fromUsd(1000, 'USD'));
        $this->assertSame(1580000.0, $converter->fromUsd(1000, 'NGN'));
        $this->assertSame(790.0, $converter->fromUsd(1000, 'GBP'));
        $this->assertSame(920.0, $converter->fromUsd(1000, 'EUR'));

        $this->assertSame('$1.25M', $converter->format(1250000, 'USD', true));
        $this->assertSame('₦1.98B', $converter->format(1250000, 'NGN', true));
        $this->assertSame('£987.5K', $converter->format(1250000, 'GBP', true));
        $this->assertSame('€1.15M', $converter->format(1250000, 'EUR', true));
    }

    public function test_eur_currency_can_be_selected_in_session(): void
    {
        $this->withoutVite();
        $user = User::factory()->auditor()->create();

        $this->actingAs($user)
            ->post(route('preferences.currency'), ['currency' => 'EUR'])
            ->assertRedirect();

        $this->assertSame('EUR', session('audit_currency'));
    }

    public function test_pii_masker_protects_identifiers_emails_and_names(): void
    {
        $masker = app(PiiMasker::class);

        $this->assertSame('CUS-****8941', $masker->maskIdentifier('CUS-NG-8941', true));
        $this->assertSame('CUS-NG-8941', $masker->maskIdentifier('CUS-NG-8941', false));
        $this->assertSame('nn***@redhotdealz.com', $masker->maskEmail('nnamdi.richards@redhotdealz.com', true));
        $this->assertSame('N****i R******s', $masker->maskName('Nnamdi Richards', true));
    }

    public function test_seed_prd_data_command_generates_csvs_and_populates_all_12_tables(): void
    {
        $this->artisan('audit:seed-prd-data')
            ->assertSuccessful();

        $service = app(BigQueryService::class);
        $inventory = $service->datasetInventory();

        $this->assertCount(30, $inventory);

        // Verify the 5 remaining PRD modules specifically
        $prd5 = [
            'channel_uptime_incidents',
            'gl_doa_exceptions',
            'financial_regulatory_ratios',
            'risk_audit_plans',
            'hr_payroll_review',
        ];

        foreach ($prd5 as $table) {
            $this->assertGreaterThan(0, $inventory[$table]['local_rows'], "Expected rows in {$table}");
            $this->assertTrue(File::exists(storage_path("app/audit_data/{$table}.csv")), "Expected CSV for {$table}");
        }

        // Verify 24-month coverage on financial_regulatory_ratios (24 months x 6 entities = 144)
        $this->assertSame(144, $inventory['financial_regulatory_ratios']['local_rows']);

        // Verify fetchTable returns data with caching
        $first = $service->fetchTable('financial_regulatory_ratios', ['entity_region' => 'Global Consolidated'], 50, 'period_date', 'ASC');
        $second = $service->fetchTable('financial_regulatory_ratios', ['entity_region' => 'Global Consolidated'], 50, 'period_date', 'ASC');

        $this->assertSame('local', $first['source']);
        $this->assertFalse($first['cached']);
        $this->assertTrue($second['cached']);
        $this->assertSame(24, $first['row_count']);

        // Verify parameterized read-only SQL execution works transparently on local fallback
        $sqlResult = $service->executeAuditSql(
            'SELECT country, COUNT(*) AS total FROM `audit_data.gl_doa_exceptions` WHERE is_self_approved = @self GROUP BY country ORDER BY total DESC',
            ['self' => 1],
        );

        $this->assertSame('local', $sqlResult['source']);
        $this->assertGreaterThan(0, $sqlResult['row_count']);
    }

    public function test_strict_bigquery_mode_returns_503_refresh_error_when_bigquery_is_unavailable(): void
    {
        $this->withoutVite();
        config(['audit.bigquery.allow_local_fallback' => false]);
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->get(route('revenue.fee-leakage'))
            ->assertStatus(503)
            ->assertSee('Unable to Load BigQuery Data')
            ->assertSee('Refresh Data');

        $this->actingAs($user)
            ->postJson(route('audit.ai.query'), ['prompt' => 'Show fee leakage'])
            ->assertStatus(503)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error', 'bigquery_unavailable');
    }

    public function test_workflow_overrides_persist_and_overlay_for_read_only_cdc_views(): void
    {
        $service = app(BigQueryService::class);

        $service->updateTableRow('audit_findings_register', 'finding_id', 'FND-2026-001', [
            'status' => 'Closed',
            'verified_by' => 'Audit QA Reviewer',
        ]);

        $this->assertDatabaseHas('audit_table_row_overrides', [
            'table_name' => 'audit_findings_register',
            'id_column' => 'finding_id',
            'id_value' => 'FND-2026-001',
        ]);

        $overlaid = $service->overlayRowOverrides('audit_findings_register', [
            ['finding_id' => 'FND-2026-001', 'status' => 'Open', 'verified_by' => null],
            ['finding_id' => 'FND-2026-002', 'status' => 'Open', 'verified_by' => null],
        ]);

        $this->assertSame('Closed', $overlaid[0]['status']);
        $this->assertSame('Audit QA Reviewer', $overlaid[0]['verified_by']);
        $this->assertSame('Open', $overlaid[1]['status']);

        $this->assertArrayHasKey('audit:switch-cdc-views', \Illuminate\Support\Facades\Artisan::all());
    }
}
