<?php

namespace App\Console\Commands;

use App\Services\BigQueryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SwitchBigQueryCdcViewsCommand extends Command
{
    protected $signature = 'audit:switch-cdc-views';

    protected $description = 'Replace the 16 standalone BigQuery domain base tables with live compatibility views reading from the Supabase-replicated continuous__audit_* views.';

    /**
     * @var array<string, string>
     */
    private const CDC_MAP = [
        'access_reviews' => 'continuous__audit_access__reviews',
        'audit_control_scripts' => 'continuous__audit_audit__control__scripts',
        'audit_findings_register' => 'continuous__audit_audit__findings__register',
        'card_lifecycle_audit' => 'continuous__audit_card__lifecycle__audit',
        'card_usage_exceptions' => 'continuous__audit_card__usage__exceptions',
        'channel_processing_delays' => 'continuous__audit_channel__processing__delays',
        'channel_uptime_incidents' => 'continuous__audit_channel__uptime__incidents',
        'cost_to_serve_analysis' => 'continuous__audit_cost__to__serve__analysis',
        'data_governance_catalog' => 'continuous__audit_data__governance__catalog',
        'fee_overcharge_exceptions' => 'continuous__audit_fee__overcharge__exceptions',
        'financial_regulatory_ratios' => 'continuous__audit_financial__regulatory__ratios',
        'gl_doa_exceptions' => 'continuous__audit_gl__doa__exceptions',
        'hr_payroll_review' => 'continuous__audit_hr__payroll__review',
        'partner_settlement_differences' => 'continuous__audit_partner__settlement__differences',
        'revenue_recoveries' => 'continuous__audit_revenue__recoveries',
        'risk_audit_plans' => 'continuous__audit_risk__audit__plans',
    ];

    public function handle(BigQueryService $bigQuery): int
    {
        if (! $bigQuery->isLiveBigQueryConfigured()) {
            $this->error('Google BigQuery credentials are not configured in .env.');

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Switching 16 domain tables in %s.%s to live Supabase CDC views...',
            $bigQuery->projectId(),
            $bigQuery->dataset(),
        ));

        $summary = [];
        $hasErrors = false;

        foreach (self::CDC_MAP as $tableName => $cdcSource) {
            try {
                $result = $bigQuery->replaceBaseTableWithCdcView($tableName, $cdcSource);
                $summary[] = [
                    $tableName,
                    $cdcSource,
                    number_format($result['rows']),
                    $result['dropped_base_table'] ? 'Replaced TABLE -> VIEW' : 'Updated VIEW',
                ];
            } catch (Throwable $e) {
                $hasErrors = true;
                $summary[] = [$tableName, $cdcSource, '-', 'FAILED: '.$e->getMessage()];
                $this->error("Failed switching [{$tableName}]: {$e->getMessage()}");
            }
        }

        Cache::flush();

        $this->newLine();
        $this->table(['Dashboard View', 'Supabase CDC Source', 'Live Rows', 'Result'], $summary);

        if ($hasErrors) {
            $this->error('One or more tables failed to switch.');

            return self::FAILURE;
        }

        $this->info('All 16 BigQuery domain objects are now live views backed by Supabase CDC replication.');

        return self::SUCCESS;
    }
}
