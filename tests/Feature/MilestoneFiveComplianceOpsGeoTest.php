<?php

namespace Tests\Feature;

use App\Models\AuditCaseDisposition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MilestoneFiveComplianceOpsGeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('audit:seed-prd-data', ['--skip-csv' => true])->assertSuccessful();
    }

    public function test_compliance_realtime_kyc_and_gl_doa_pages_actions_and_exports_work(): void
    {
        $this->withoutVite();
        $auditor = User::factory()->auditor()->create();
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($auditor)
            ->get(route('compliance.realtime'))
            ->assertOk()
            ->assertSee('Real-Time Compliance Surveillance')
            ->assertSee('Latest Multi-Jurisdiction Regulatory Thresholds');

        $this->actingAs($viewer)
            ->get(route('compliance.kyc'))
            ->assertOk()
            ->assertSee('KYC &amp; AML Exceptions', false)
            ->assertSee('Missing_ID')
            ->assertSee('Expired_Doc')
            ->assertSee('CUS-****');

        $breachId = (string) DB::table('bq_kyc_limit_breaches')->value('breach_id');
        $this->actingAs($viewer)->patch(route('compliance.kyc.status', $breachId), ['status' => 'Remediated'])->assertForbidden();
        $this->actingAs($auditor)->patch(route('compliance.kyc.status', $breachId), ['status' => 'Account Restricted'])->assertRedirect();

        $this->assertDatabaseHas(AuditCaseDisposition::class, [
            'module' => 'kyc_limit_breaches',
            'record_id' => $breachId,
            'status' => 'Account Restricted',
        ]);

        $kycCsv = $this->actingAs($viewer)->get(route('compliance.kyc.export'));
        $kycCsv->assertOk();
        $this->assertStringContainsString('CUS-****', $kycCsv->streamedContent());

        $this->actingAs($auditor)
            ->get(route('compliance.gl-doa'))
            ->assertOk()
            ->assertSee('GL &amp; Delegation of Authority (DOA)', false)
            ->assertSee('Self-Approved GLs')
            ->assertSee('chart-gl-types');

        $glId = (string) DB::table('bq_gl_doa_exceptions')->value('exception_id');
        $this->actingAs($viewer)->patch(route('compliance.gl-doa.status', $glId), ['status' => 'Escalated'])->assertForbidden();
        $this->actingAs($auditor)->patch(route('compliance.gl-doa.status', $glId), ['status' => 'Escalated'])->assertRedirect();

        $glCsv = $this->actingAs($auditor)->get(route('compliance.gl-doa.export'));
        $glCsv->assertOk();
        $this->assertStringContainsString('Self-Approved', $glCsv->streamedContent());
    }

    public function test_operational_performance_uptime_and_people_review_work(): void
    {
        $this->withoutVite();
        $viewer = User::factory()->viewer()->create();

        $this->actingAs($viewer)
            ->get(route('operations.uptime'))
            ->assertOk()
            ->assertSee('Channel Uptime &amp; Incidents', false)
            ->assertSee('Composite Uptime')
            ->assertSee('chart-uptime-trend');

        $uptimeCsv = $this->actingAs($viewer)->get(route('operations.uptime.export'));
        $uptimeCsv->assertOk();
        $this->assertStringContainsString('MTTR (mins)', $uptimeCsv->streamedContent());

        $this->actingAs($viewer)
            ->get(route('operations.people'))
            ->assertOk()
            ->assertSee('People &amp; Reward Review', false)
            ->assertSee('Ghost Worker / Bank Flags')
            ->assertSee('Unauthorized Salary Spikes')
            ->assertSee('chart-hr-training')
            ->assertSee('EMP-****');

        $hrCsv = $this->actingAs($viewer)->get(route('operations.people.export'));
        $hrCsv->assertOk();
        $this->assertStringContainsString('EMP-****', $hrCsv->streamedContent());
    }

    public function test_customer_geography_echarts_world_map_and_channel_cx_work(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();

        $this->assertTrue(File::exists(public_path('geo/world.json')));

        $this->actingAs($admin)
            ->get(route('geography.map'))
            ->assertOk()
            ->assertSee('Global Country to State Geo Map')
            ->assertSee('echarts-world-map')
            ->assertSee('echarts-drilldown-bar')
            ->assertSee('United States')
            ->assertSee('Nigeria');

        $this->actingAs($admin)
            ->get(route('geography.cx'))
            ->assertOk()
            ->assertSee('Multi-Currency &amp; Channel CX Analytics', false)
            ->assertSee('chart-cx-currency')
            ->assertSee('chart-cx-failure');

        $geoCsv = $this->actingAs($admin)->get(route('geography.export'));
        $geoCsv->assertOk();
        $this->assertStringContainsString('State / Region', $geoCsv->streamedContent());
    }
}
