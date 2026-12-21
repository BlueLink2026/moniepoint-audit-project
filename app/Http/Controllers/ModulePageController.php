<?php

namespace App\Http\Controllers;

use App\Services\BigQueryService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ModulePageController extends Controller
{
    public function __construct(
        private readonly BigQueryService $bigQuery,
    ) {}

    /**
     * Render a structured workspace shell for modules scheduled in upcoming milestones.
     */
    public function show(Request $request): View
    {
        $routeName = (string) $request->route()?->getName();

        $matchedSection = null;
        $matchedItem = null;

        foreach (config('audit.navigation', []) as $section) {
            foreach ($section['items'] as $item) {
                if ($item['route'] === $routeName) {
                    $matchedSection = $section;
                    $matchedItem = $item;
                    break 2;
                }
            }
        }

        $meta = $this->moduleMetadata($routeName);
        $inventory = $this->bigQuery->datasetInventory();
        $primaryTable = $meta['primary_table'];
        $tableStats = $primaryTable !== null && isset($inventory[$primaryTable])
            ? $inventory[$primaryTable]
            : null;

        return view('audit.module-shell', [
            'sectionLabel' => $matchedSection['label'] ?? 'Continuous Audit',
            'pageTitle' => $matchedItem['label'] ?? 'Audit Module',
            'pageDescription' => $matchedItem['description'] ?? 'Continuous assurance workspace.',
            'targetMilestone' => $matchedItem['milestone'] ?? 2,
            'datasetTable' => $meta['dataset'],
            'prdReference' => $meta['prd'],
            'capabilities' => $meta['capabilities'],
            'routeName' => $routeName,
            'tableStats' => $tableStats,
            'formattedSampleExposure' => $this->bigQuery->formatMoney(1248500.00, null, true),
            'datasetInventory' => $inventory,
        ]);
    }

    /**
     * @return array{dataset: string, primary_table: ?string, prd: string, capabilities: array<int, string>}
     */
    private function moduleMetadata(string $routeName): array
    {
        return match ($routeName) {
            'overview.exposure' => [
                'dataset' => 'audit_data.reconciliation_aging, fee_leakage_exceptions, fraud_alerts',
                'primary_table' => 'reconciliation_aging',
                'prd' => 'PRD 1',
                'capabilities' => [
                    'Dark Navy Unreconciled Exposure hero KPI card with drill-down CTA',
                    'Potential Fee Leakage and Fraud Alerts executive summary cards',
                    'Unmatched payments by age breakdown bars and control priorities checklist',
                ],
            ],
            'overview.priorities' => [
                'dataset' => 'audit_data.reconciliation_aging, kyc_limit_breaches, gl_doa_exceptions',
                'primary_table' => 'gl_doa_exceptions',
                'prd' => 'PRD 1',
                'capabilities' => [
                    'Prioritized critical findings, completed checks, and overdue control actions',
                    'Clickable exception drill-downs into underlying BigQuery evidence',
                ],
            ],
            'overview.ratios' => [
                'dataset' => 'audit_data.financial_regulatory_ratios',
                'primary_table' => 'financial_regulatory_ratios',
                'prd' => 'PRD 12',
                'capabilities' => [
                    '24-month trend charts for CAR, Liquidity Ratio, NPL, and Cost-to-Income',
                    'Regulatory threshold boundary overlays and automated breach flagging',
                ],
            ],
            'revenue.fee-leakage' => [
                'dataset' => 'audit_data.fee_leakage_exceptions',
                'primary_table' => 'fee_leakage_exceptions',
                'prd' => 'PRD 3',
                'capabilities' => [
                    'Channel and currency fee shortfall charts with USD/NGN/GBP/EUR conversion',
                    'Searchable, filterable exception evidence ledger with CSV export',
                ],
            ],
            'revenue.cost-to-serve' => [
                'dataset' => 'audit_data.cost_to_serve_analysis',
                'primary_table' => 'cost_to_serve_analysis',
                'prd' => 'PRD 13',
                'capabilities' => [
                    'Revenue vs. operating cost combo visualization and net margin tracking',
                    'Automatic highlighting of loss-making payment rails and country corridors',
                ],
            ],
            'fraud.alerts' => [
                'dataset' => 'audit_data.fraud_alerts',
                'primary_table' => 'fraud_alerts',
                'prd' => 'PRD 4',
                'capabilities' => [
                    'Late-night high-value, velocity, and structuring alert triage dashboard',
                    'Scatter analysis and one-click Auditor triage status workflows',
                ],
            ],
            'fraud.velocity' => [
                'dataset' => 'audit_data.fraud_alerts, audit_data.transactions',
                'primary_table' => 'fraud_alerts',
                'prd' => 'PRD 4',
                'capabilities' => [
                    'Rapid transaction burst detection and sub-$10k structuring pattern clusters',
                    'Customer-level drill-down respecting global PII masking state',
                ],
            ],
            'reconciliation.aging' => [
                'dataset' => 'audit_data.reconciliation_aging',
                'primary_table' => 'reconciliation_aging',
                'prd' => 'PRD 7',
                'capabilities' => [
                    '0-2, 3-6, 7-13, and 14+ day stacked aging analysis across clearing partners',
                    'Escalation queue for aged unmatched settlement items',
                ],
            ],
            'reconciliation.breaks' => [
                'dataset' => 'audit_data.reconciliation_aging',
                'primary_table' => 'reconciliation_aging',
                'prd' => 'PRD 8',
                'capabilities' => [
                    'Partner-by-partner break attribution for ACH, SWIFT, SEPA, NIBSS, and Stripe',
                    'Root cause breakdown and remediation aging status',
                ],
            ],
            'compliance.realtime' => [
                'dataset' => 'audit_data.kyc_limit_breaches, financial_regulatory_ratios, gl_doa_exceptions',
                'primary_table' => 'kyc_limit_breaches',
                'prd' => 'PRD 2',
                'capabilities' => [
                    'Continuous compliance scorecard across KYC, DOA, and statutory thresholds',
                    'Live exception feed with severity classification',
                ],
            ],
            'compliance.kyc' => [
                'dataset' => 'audit_data.kyc_limit_breaches',
                'primary_table' => 'kyc_limit_breaches',
                'prd' => 'PRD 2',
                'capabilities' => [
                    'Tier 1 > $1,000 transaction breach tracking and remediation queue',
                    'Missing_ID and Expired_Doc monitoring with PII-safe identifiers',
                ],
            ],
            'compliance.gl-doa' => [
                'dataset' => 'audit_data.gl_doa_exceptions',
                'primary_table' => 'gl_doa_exceptions',
                'prd' => 'PRD 11',
                'capabilities' => [
                    'Core banking GL journal verification against Delegation of Authority limits',
                    'Automated detection of self-approved postings and limit overrides',
                ],
            ],
            'operations.uptime' => [
                'dataset' => 'audit_data.channel_uptime_incidents',
                'primary_table' => 'channel_uptime_incidents',
                'prd' => 'PRD 6',
                'capabilities' => [
                    'Channel availability scorecards, downtime minutes, and MTTR metrics',
                    'SLA breach incident log across Online Card, Coupons, Digital Wallet, and Checkout rails',
                ],
            ],
            'operations.people' => [
                'dataset' => 'audit_data.hr_payroll_review',
                'primary_table' => 'hr_payroll_review',
                'prd' => 'PRD 14',
                'capabilities' => [
                    'Ghost worker controls, unauthorized salary variance flags, and HR audit exceptions',
                    'Mandatory compliance training completion rates by department',
                ],
            ],
            'geography.map' => [
                'dataset' => 'audit_data.geography_currency_summary',
                'primary_table' => 'geography_currency_summary',
                'prd' => 'PRD 9',
                'capabilities' => [
                    'Interactive Apache ECharts World Map with Country to State/Region drill-down',
                    'Live filtering across United States, Nigeria, UK, India, Ghana, Germany, Canada, and France',
                ],
            ],
            'geography.cx' => [
                'dataset' => 'audit_data.geography_currency_summary, audit_data.transactions',
                'primary_table' => 'geography_currency_summary',
                'prd' => 'PRD 9',
                'capabilities' => [
                    'Multi-currency payment volume mix and regional channel failure rate analytics',
                    'Cross-border corridor reliability comparison',
                ],
            ],
            'audit.planning' => [
                'dataset' => 'audit_data.risk_audit_plans (BigQuery + App DB)',
                'primary_table' => 'risk_audit_plans',
                'prd' => 'PRD 10',
                'capabilities' => [
                    'Interactive CRUD risk matrix scoring business units as High, Medium, or Low risk',
                    'Auditor assignment, audit cycle status, and remediation deadline tracking',
                ],
            ],
            'audit.ai' => [
                'dataset' => 'All 12 BigQuery Tables & Views (Read-Only SELECT)',
                'primary_table' => 'transactions',
                'prd' => 'PRD 5',
                'capabilities' => [
                    'Natural-language to BigQuery SQL generation powered by Google Gemini',
                    'Executive narrative summary, traceable SQL viewer, and one-click CSV export',
                ],
            ],
            'audit.reports' => [
                'dataset' => 'BigQuery Views + Laravel Scheduler / Mail',
                'primary_table' => 'reconciliation_aging',
                'prd' => 'PRD 16',
                'capabilities' => [
                    'Daily and weekly automated audit report scheduling across BigQuery views',
                    'Multi-recipient delivery lists with instant Run & Send Now verification',
                ],
            ],
            'audit.trail' => [
                'dataset' => 'App DB Chronicle-Ready JSON Audit Trail',
                'primary_table' => null,
                'prd' => 'PRD 15',
                'capabilities' => [
                    'Tamper-evident event log capturing logins, exports, AI SQL queries, and triage actions',
                    'Searchable investigator viewer with Chronicle-compatible JSON export',
                ],
            ],
            'revenue.expected' => [
                'dataset' => 'transactions.revenue_summary_monthly',
                'primary_table' => 'revenue_summary_monthly',
                'prd' => 'Revenue Assurance',
                'capabilities' => [
                    'Monthly expected fee revenue by country, payment channel, and currency',
                    'Contracted tariff baseline vs. gross payment volume analytics',
                ],
            ],
            'revenue.actual' => [
                'dataset' => 'transactions.revenue_summary_monthly',
                'primary_table' => 'revenue_summary_monthly',
                'prd' => 'Revenue Assurance',
                'capabilities' => [
                    'Collected fee revenue, fee capture rate %, and approved concession tracking',
                    'Channel-level variance against contracted expected fees',
                ],
            ],
            'revenue.overcharging' => [
                'dataset' => 'transactions.fee_overcharge_exceptions',
                'primary_table' => 'fee_overcharge_exceptions',
                'prd' => 'Revenue Assurance',
                'capabilities' => [
                    'Overcharged fee exceptions exceeding contracted tariff limits',
                    'Customer refund workflow tracking and root-cause attribution',
                ],
            ],
            'revenue.recovery' => [
                'dataset' => 'transactions.revenue_recoveries',
                'primary_table' => 'revenue_recoveries',
                'prd' => 'Revenue Assurance',
                'capabilities' => [
                    'Revenue leakage recovery pipeline across Identified, Invoiced, Disputed, and Recovered stages',
                    'Owner accountability and target recovery date monitoring',
                ],
            ],
            'fraud.risk-score' => [
                'dataset' => 'transactions.fraud_risk_scores',
                'primary_table' => 'fraud_risk_scores',
                'prd' => 'Fraud & AML',
                'capabilities' => [
                    'Customer and transaction risk score bands (Critical, High, Elevated, Medium)',
                    'High-risk alert prioritization by channel and daily transaction velocity',
                ],
            ],
            'fraud.outcomes' => [
                'dataset' => 'transactions.fraud_alerts, transactions.fraud_risk_scores',
                'primary_table' => 'fraud_alerts',
                'prd' => 'Fraud & AML',
                'capabilities' => [
                    'Alert disposition funnel across Confirmed Fraud, Escalated to AML, and False Positive',
                    'Detection rule precision and loss prevented metrics',
                ],
            ],
            'reconciliation.differences' => [
                'dataset' => 'transactions.partner_settlement_differences',
                'primary_table' => 'partner_settlement_differences',
                'prd' => 'Reconciliation',
                'capabilities' => [
                    'Ledger vs. partner settlement short-pays, over-pays, and FX rounding differences',
                    'Partner dispute tracking across NIBSS, Interswitch, Stripe, ACH, SWIFT, and SEPA',
                ],
            ],
            'reconciliation.fee-recon' => [
                'dataset' => 'transactions.fee_reconciliation_summary',
                'primary_table' => 'fee_reconciliation_summary',
                'prd' => 'Reconciliation',
                'capabilities' => [
                    'Settlement partner fee schedule reconciliation (expected vs. actual fee totals)',
                    'Approved concessions vs. unapproved fee variance counts',
                ],
            ],
            'compliance.expired-documents' => [
                'dataset' => 'transactions.kyc_limit_breaches',
                'primary_table' => 'kyc_limit_breaches',
                'prd' => 'Compliance & KYC',
                'capabilities' => [
                    'Live queue of customers transacting with Expired_Doc KYC status',
                    'PII-masked remediation workflow and country exposure breakdown',
                ],
            ],
            'compliance.incomplete-verification' => [
                'dataset' => 'transactions.kyc_limit_breaches',
                'primary_table' => 'kyc_limit_breaches',
                'prd' => 'Compliance & KYC',
                'capabilities' => [
                    'Missing_ID and Tier 1 > $1,000 transaction verification breaches',
                    'Customer onboarding compliance remediation tracker',
                ],
            ],
            'compliance.card-expiration' => [
                'dataset' => 'transactions.card_lifecycle_audit',
                'primary_table' => 'card_lifecycle_audit',
                'prd' => 'Compliance & KYC',
                'capabilities' => [
                    'Card portfolio expiration buckets (Expired, 0-30, 31-60, 61-90 days)',
                    'Post-expiry authorization breach monitoring across Visa, Mastercard, and Verve',
                ],
            ],
            'compliance.card-usage' => [
                'dataset' => 'transactions.card_usage_exceptions',
                'primary_table' => 'card_usage_exceptions',
                'prd' => 'Compliance & KYC',
                'capabilities' => [
                    'Expired/blocked card attempts, PIN retry bursts, and cross-border velocity anomalies',
                    'Severity classification and card ops disposition tracking',
                ],
            ],
            'operations.failure-rates' => [
                'dataset' => 'transactions.channel_failure_rates',
                'primary_table' => 'channel_failure_rates',
                'prd' => 'Operational Performance',
                'capabilities' => [
                    'Success, Failed, and Pending transaction rates across channels, countries, and products',
                    'Failed payment volume impact tracking from live public_transactions',
                ],
            ],
            'operations.processing-delays' => [
                'dataset' => 'transactions.channel_processing_delays',
                'primary_table' => 'channel_processing_delays',
                'prd' => 'Operational Performance',
                'capabilities' => [
                    'Average and P95 transaction processing latency vs. channel SLA thresholds',
                    'Delayed transaction volume and upstream switch bottleneck root causes',
                ],
            ],
            'operations.data-freshness' => [
                'dataset' => 'transactions.data_freshness_monitor',
                'primary_table' => 'data_freshness_monitor',
                'prd' => 'Operational Performance',
                'capabilities' => [
                    'Live BigQuery table and view freshness, row counts, and storage telemetry',
                    'Automated Fresh, Watch, and Stale ingestion SLA indicators',
                ],
            ],
            'geography.behaviour' => [
                'dataset' => 'transactions.customer_behaviour_concentration',
                'primary_table' => 'customer_behaviour_concentration',
                'prd' => 'Customer & Geography',
                'capabilities' => [
                    'Customer segment transaction frequency, average ticket size, and preferred rails',
                    'Friction and fraud indicator profiling across Retail, SME, and Corporate tiers',
                ],
            ],
            'geography.concentration' => [
                'dataset' => 'transactions.customer_behaviour_concentration',
                'primary_table' => 'customer_behaviour_concentration',
                'prd' => 'Customer & Geography',
                'capabilities' => [
                    'Top-customer and country payment volume concentration share %',
                    'Single-entity dependency and portfolio diversification risk analytics',
                ],
            ],
            'geography.currency-mix' => [
                'dataset' => 'transactions.geography_currency_summary',
                'primary_table' => 'geography_currency_summary',
                'prd' => 'Customer & Geography',
                'capabilities' => [
                    'Multi-currency payment volume share across USD, NGN, GBP, INR, GHS, EUR, and CAD',
                    'Country-to-currency corridor breakdown and average ticket metrics',
                ],
            ],
            'audit.open-findings' => [
                'dataset' => 'transactions.audit_findings_register',
                'primary_table' => 'audit_findings_register',
                'prd' => 'Audit & Remediation',
                'capabilities' => [
                    'Active audit findings register with severity, owner, financial impact, and due dates',
                    'Domain and country filtering with CSV evidence export',
                ],
            ],
            'audit.overdue-actions' => [
                'dataset' => 'transactions.audit_findings_register',
                'primary_table' => 'audit_findings_register',
                'prd' => 'Audit & Remediation',
                'capabilities' => [
                    'Past-due remediation items requiring executive escalation and follow-up',
                    'Days-overdue aging and owner accountability dashboard',
                ],
            ],
            'audit.closure-evidence' => [
                'dataset' => 'transactions.audit_findings_register',
                'primary_table' => 'audit_findings_register',
                'prd' => 'Audit & Remediation',
                'capabilities' => [
                    'Verified remediation closure evidence references and independent audit sign-off log',
                    'Pending verification queue for Audit leadership review',
                ],
            ],
            'audit.control-scripts' => [
                'dataset' => 'transactions.audit_control_scripts',
                'primary_table' => 'audit_control_scripts',
                'prd' => 'Audit & Remediation',
                'capabilities' => [
                    'Automated BigQuery CAATs SQL control rule library with 1-click live execution',
                    'Read-only SELECT enforcement, threshold tracking, and live exception preview',
                ],
            ],
            'audit.access-reviews' => [
                'dataset' => 'transactions.access_reviews',
                'primary_table' => 'access_reviews',
                'prd' => 'Audit & Remediation',
                'capabilities' => [
                    'Quarterly privileged access certification and RBAC review campaigns',
                    'Certified, Role Downgraded, Revoked, and Pending attestation tracking',
                ],
            ],
            'audit.data-governance' => [
                'dataset' => 'transactions.data_governance_catalog',
                'primary_table' => 'data_governance_catalog',
                'prd' => 'Audit & Remediation',
                'capabilities' => [
                    'BigQuery asset ownership, retention schedules, PII classification, and masking policy catalog',
                    'Governance attestation status across all 28 dataset tables and views',
                ],
            ],
            default => [
                'dataset' => 'audit_data',
                'primary_table' => null,
                'prd' => 'Continuous Audit',
                'capabilities' => [
                    'Connected to BigQuery analytics and role-based access controls',
                ],
            ],
        };
    }
}
