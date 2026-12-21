<?php

return [
    'platform_name' => env('APP_NAME', 'RedHotDealz Continuous Audit'),

    'bigquery' => [
        'project_id' => env('GCP_PROJECT_ID'),
        'dataset' => env('BQ_DATASET', 'audit_data'),
        'key_file' => env('GCP_KEY_FILE'),
        'cache_ttl' => (int) env('BQ_CACHE_TTL', 300),
        'allow_local_fallback' => (bool) env('BQ_ALLOW_LOCAL_FALLBACK', false),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3-flash-preview'),
    ],

    'currencies' => [
        'USD' => [
            'code' => 'USD',
            'symbol' => '$',
            'name' => 'US Dollar',
            'rate' => 1.0,
        ],
        'NGN' => [
            'code' => 'NGN',
            'symbol' => '₦',
            'name' => 'Nigerian Naira',
            'rate' => (float) env('FX_RATE_NGN', 1580.0),
        ],
        'GBP' => [
            'code' => 'GBP',
            'symbol' => '£',
            'name' => 'British Pound',
            'rate' => (float) env('FX_RATE_GBP', 0.79),
        ],
        'EUR' => [
            'code' => 'EUR',
            'symbol' => '€',
            'name' => 'Euro',
            'rate' => (float) env('FX_RATE_EUR', 0.92),
        ],
    ],

    'navigation' => [
        [
            'key' => 'overview',
            'label' => 'Executive Overview',
            'route_prefix' => 'overview.',
            'items' => [
                [
                    'label' => 'Financial Exposure',
                    'route' => 'overview.exposure',
                    'milestone' => 'A',
                ],
                [
                    'label' => 'Critical Findings',
                    'route' => 'overview.critical-findings',
                    'milestone' => 'A',
                ],
                [
                    'label' => 'Control Health',
                    'route' => 'overview.control-health',
                    'milestone' => 'A',
                ],
                [
                    'label' => 'Trends',
                    'route' => 'overview.trends',
                    'milestone' => 'A',
                ],
            ],
        ],
        [
            'key' => 'revenue',
            'label' => 'Revenue Assurance',
            'route_prefix' => 'revenue.',
            'items' => [
                [
                    'label' => 'Expected Revenue',
                    'route' => 'revenue.expected',
                    'milestone' => 'B',
                ],
                [
                    'label' => 'Actual Revenue',
                    'route' => 'revenue.actual',
                    'milestone' => 'B',
                ],
                [
                    'label' => 'Undercharging',
                    'route' => 'revenue.fee-leakage',
                    'milestone' => 'B',
                ],
                [
                    'label' => 'Overcharging',
                    'route' => 'revenue.overcharging',
                    'milestone' => 'B',
                ],
                [
                    'label' => 'Recovery',
                    'route' => 'revenue.recovery',
                    'milestone' => 'B',
                ],
            ],
        ],
        [
            'key' => 'fraud',
            'label' => 'Fraud & AML',
            'route_prefix' => 'fraud.',
            'items' => [
                [
                    'label' => 'Suspicious Activity',
                    'route' => 'fraud.alerts',
                    'milestone' => 'C',
                ],
                [
                    'label' => 'Risk Score',
                    'route' => 'fraud.risk-score',
                    'milestone' => 'C',
                ],
                [
                    'label' => 'Transaction Patterns',
                    'route' => 'fraud.velocity',
                    'milestone' => 'C',
                ],
                [
                    'label' => 'Alert Outcomes',
                    'route' => 'fraud.outcomes',
                    'milestone' => 'C',
                ],
            ],
        ],
        [
            'key' => 'reconciliation',
            'label' => 'Reconciliation',
            'route_prefix' => 'reconciliation.',
            'items' => [
                [
                    'label' => 'Settlement Aging',
                    'route' => 'reconciliation.aging',
                    'milestone' => 'B',
                ],
                [
                    'label' => 'Unmatched Payments',
                    'route' => 'reconciliation.breaks',
                    'milestone' => 'B',
                ],
                [
                    'label' => 'Settlement Differences',
                    'route' => 'reconciliation.differences',
                    'milestone' => 'B',
                ],
                [
                    'label' => 'Fee Reconciliation',
                    'route' => 'reconciliation.fee-recon',
                    'milestone' => 'B',
                ],
            ],
        ],
        [
            'key' => 'compliance',
            'label' => 'Compliance & KYC',
            'route_prefix' => 'compliance.',
            'items' => [
                // Hidden for demo:
                // [
                //     'label' => 'Expired Documents',
                //     'route' => 'compliance.expired-documents',
                //     'milestone' => 'C',
                // ],
                [
                    'label' => 'Incomplete Verification',
                    'route' => 'compliance.incomplete-verification',
                    'milestone' => 'C',
                ],
                [
                    'label' => 'Policy Violations',
                    'route' => 'compliance.gl-doa',
                    'milestone' => 'C',
                ],
                [
                    'label' => 'Card Expiration',
                    'route' => 'compliance.card-expiration',
                    'milestone' => 'C',
                ],
                [
                    'label' => 'Card Usage Exceptions',
                    'route' => 'compliance.card-usage',
                    'milestone' => 'C',
                ],
            ],
        ],
        [
            'key' => 'operations',
            'label' => 'Operational Performance',
            'route_prefix' => 'operations.',
            'items' => [
                [
                    'label' => 'Channel Uptime',
                    'route' => 'operations.uptime',
                    'milestone' => 'D',
                ],
                [
                    'label' => 'Failure Rates',
                    'route' => 'operations.failure-rates',
                    'milestone' => 'D',
                ],
                [
                    'label' => 'Processing Delays',
                    'route' => 'operations.processing-delays',
                    'milestone' => 'D',
                ],
                [
                    'label' => 'Cost to Serve',
                    'route' => 'operations.cost-to-serve',
                    'milestone' => 'D',
                ],
                [
                    'label' => 'Performance Ratios',
                    'route' => 'operations.ratios',
                    'milestone' => 'D',
                ],
                // Hidden for demo:
                // [
                //     'label' => 'Data Freshness',
                //     'route' => 'operations.data-freshness',
                //     'milestone' => 'D',
                // ],
            ],
        ],
        [
            'key' => 'geography',
            'label' => 'Customer & Geography',
            'route_prefix' => 'geography.',
            'items' => [
                [
                    'label' => 'Geographic Exposure',
                    'route' => 'geography.map',
                    'milestone' => 'D',
                ],
                [
                    'label' => 'Customer Behaviour',
                    'route' => 'geography.behaviour',
                    'milestone' => 'D',
                ],
                [
                    'label' => 'Concentration Risk',
                    'route' => 'geography.concentration',
                    'milestone' => 'D',
                ],
                [
                    'label' => 'Currency Mix',
                    'route' => 'geography.currency-mix',
                    'milestone' => 'D',
                ],
                [
                    'label' => 'Customer Experience',
                    'route' => 'geography.cx',
                    'milestone' => 'D',
                ],
            ],
        ],
        [
            'key' => 'audit',
            'label' => 'Audit & Remediation',
            'route_prefix' => 'audit.',
            'items' => [
                [
                    'label' => 'Open Findings',
                    'route' => 'audit.open-findings',
                    'milestone' => 'E',
                ],
                [
                    'label' => 'Overdue Actions',
                    'route' => 'audit.overdue-actions',
                    'milestone' => 'E',
                ],
                [
                    'label' => 'Closure Evidence',
                    'route' => 'audit.closure-evidence',
                    'milestone' => 'E',
                ],
                [
                    'label' => 'Audit Trail',
                    'route' => 'audit.trail',
                    'milestone' => 'E',
                ],
                [
                    'label' => 'Control Scripts',
                    'route' => 'audit.control-scripts',
                    'milestone' => 'E',
                ],
                [
                    'label' => 'Access Reviews',
                    'route' => 'audit.access-reviews',
                    'milestone' => 'E',
                ],
                [
                    'label' => 'People & Rewards',
                    'route' => 'audit.people-rewards',
                    'milestone' => 'E',
                ],
                [
                    'label' => 'Data Governance',
                    'route' => 'audit.data-governance',
                    'milestone' => 'E',
                ],
            ],
        ],
    ],
];
