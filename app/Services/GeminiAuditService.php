<?php

namespace App\Services;

use App\Exceptions\UnsafeSqlException;
use App\Models\User;
use App\Support\CurrencyConverter;
use App\Support\EcommerceChannelMapper;
use App\Support\PiiMasker;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class GeminiAuditService
{
    private const PII_ID_COLUMNS = ['customer_id', 'employee_id', 'preparer_id', 'approver_id'];

    private const PII_EMAIL_COLUMNS = ['customer_email', 'employee_email', 'email'];

    private const PII_NAME_COLUMNS = ['employee_name', 'preparer_name', 'approver_name'];

    /**
     * Map column names to RecordInspectionService entity types.
     *
     * @var array<string, string>
     */
    private const INSPECTABLE_COLUMNS = [
        'transaction_id' => 'transaction',
        'finding_id' => 'finding',
        'overcharge_id' => 'overcharge',
        'recovery_id' => 'recovery',
        'diff_id' => 'settlement_difference',
        'card_token' => 'card_usage',
        'exception_id' => 'gl_doa',
        'incident_id' => 'channel_uptime',
        'review_id' => 'hr_payroll',
        'plan_id' => 'audit_plan',
        'script_id' => 'control_script',
        'asset_id' => 'data_governance',
        'customer_id' => 'customer',
    ];

    public function __construct(
        private readonly BigQueryService $bigQuery,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $piiMasker,
        private readonly AuditTrailService $auditTrail,
    ) {}

    /**
     * Execute an end-to-end conversational audit query via Google Gemini + BigQuery.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<string, mixed>
     */
    public function ask(string $prompt, ?User $actor = null, ?Request $request = null, array $history = []): array
    {
        $startedAt = microtime(true);
        $cleanPrompt = trim($prompt);
        $dataset = $this->bigQuery->dataset();
        $cleanHistory = $this->sanitizeHistory($history);

        // 1. Plan via Google Gemini API (supports platform help, advisory drafting, AND live BigQuery SQL)
        $aiMode = 'gemini';
        $plan = $this->callGeminiForPlan($cleanPrompt, $dataset, $cleanHistory);

        if ($plan === null) {
            $aiMode = 'audit_engine';
            $deterministic = $this->compileDeterministicSql($cleanPrompt, $dataset);
            $plan = [
                'needs_sql' => true,
                'sql' => $deterministic['sql'],
                'rationale' => $deterministic['rationale'],
                'response_style' => 'brief',
                'direct_answer' => '',
                'follow_ups' => $this->buildDefaultFollowUps($cleanPrompt),
            ];
        }

        // Conversational / Platform Help / Methodology response (no DB query needed)
        if (! ($plan['needs_sql'] ?? true) && filled($plan['direct_answer'] ?? '')) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $summary = trim((string) $plan['direct_answer']);
            $followUps = $this->normalizeFollowUps($plan['follow_ups'] ?? [], $cleanPrompt);

            $this->auditTrail->record('AI_QUERY', 'Gemini CAATs Query Executed', 'gemini.caats', null, [
                'summary' => sprintf('Conversational audit guidance delivered (%dms)', $durationMs),
                'prompt' => Str::limit($cleanPrompt, 240),
                'ai_engine' => $aiMode,
                'data_source' => 'gemini_guidance',
                'row_count' => 0,
                'duration_ms' => $durationMs,
            ], $actor, $request);

            return [
                'prompt' => $cleanPrompt,
                'summary' => EcommerceChannelMapper::normalizeText($summary),
                'rationale' => (string) ($plan['rationale'] ?? 'Audit guidance and platform assistance.'),
                'sql' => '',
                'ai_engine' => $aiMode,
                'data_source' => 'gemini',
                'columns' => [],
                'column_labels' => [],
                'rows' => [],
                'row_inspectors' => [],
                'total_rows' => 0,
                'duration_ms' => $durationMs,
                'export_token' => null,
                'export_url' => null,
                'follow_ups' => array_map(fn (string $f): string => EcommerceChannelMapper::normalizeText($f), $followUps),
                'pii_masked' => $this->piiMasker->isMasked(),
                'currency' => $this->currency->meta()['code'],
            ];
        }

        $sql = trim((string) ($plan['sql'] ?? ''));
        $rationale = (string) ($plan['rationale'] ?? 'Read-only analytical check across RedHotDealz continuous audit records.');
        $responseStyle = (string) ($plan['response_style'] ?? 'brief');

        // 2. Strictly enforce read-only SELECT / WITH SQL before execution
        try {
            $this->bigQuery->assertReadOnlySql($sql);
        } catch (UnsafeSqlException $e) {
            $this->auditTrail->record('AI_QUERY', 'Blocked Unsafe AI SQL', 'gemini.caats', $sql, [
                'summary' => 'Blocked non-SELECT SQL attempt: '.$e->getMessage(),
                'prompt' => $cleanPrompt,
                'severity' => 'HIGH',
            ], $actor, $request);

            throw $e;
        }

        // 3. Execute read-only query against BigQuery (or test mirror)
        try {
            $execution = $this->bigQuery->executeAuditSql($sql);
        } catch (Throwable $e) {
            Log::warning('Generated AI SQL failed execution; retrying with deterministic audit SQL.', [
                'prompt' => $cleanPrompt,
                'sql' => $sql,
                'error' => $e->getMessage(),
            ]);

            $aiMode = 'audit_engine';
            $fallback = $this->compileDeterministicSql($cleanPrompt, $dataset);
            $sql = $fallback['sql'];
            $rationale = $fallback['rationale'];
            $this->bigQuery->assertReadOnlySql($sql);
            $execution = $this->bigQuery->executeAuditSql($sql);
        }

        // 4. Mask PII fields across returned rows & map inspectable targets safely
        $rawRows = $execution['rows'];
        $maskedRows = array_map(fn (array $row): array => $this->maskRowPii($row), $rawRows);
        $columns = $maskedRows !== [] ? array_keys($maskedRows[0]) : [];
        $columnLabels = $this->buildColumnLabels($columns);
        $previewRows = array_slice($maskedRows, 0, 50);
        $rowInspectors = $this->buildRowInspectors(array_slice($rawRows, 0, 50));

        // 5. Synthesize executive Gemini narrative + tailored follow-up prompts
        $followUps = $this->normalizeFollowUps($plan['follow_ups'] ?? [], $cleanPrompt);
        $summary = null;

        if ($aiMode === 'gemini') {
            $synthesis = $this->synthesizeGeminiNarrative($cleanPrompt, $rationale, $maskedRows, $columns, $responseStyle);
            if ($synthesis !== null) {
                $summary = $synthesis['summary'];
                if (! empty($synthesis['follow_ups'])) {
                    $followUps = $this->normalizeFollowUps($synthesis['follow_ups'], $cleanPrompt);
                }
            }
        }

        if ($summary === null) {
            $summary = $this->buildExecutiveSummary($cleanPrompt, $maskedRows, $columns, $rationale);
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        // 6. Store export token in cache for 1-click CSV download (30 mins)
        $exportToken = 'caats_'.Str::uuid()->toString();
        Cache::put('audit:ai_export:'.$exportToken, [
            'prompt' => $cleanPrompt,
            'sql' => $sql,
            'columns' => $columns,
            'rows' => $maskedRows,
            'user_id' => $actor?->getKey(),
        ], 1800);

        // 7. Record tamper-evident audit trail entry
        $this->auditTrail->record('AI_QUERY', 'Gemini CAATs Query Executed', 'gemini.caats', $sql, [
            'summary' => sprintf('Executed audit query (%d rows in %dms)', count($maskedRows), $durationMs),
            'prompt' => Str::limit($cleanPrompt, 240),
            'ai_engine' => $aiMode,
            'data_source' => $execution['source'],
            'row_count' => count($maskedRows),
            'duration_ms' => $durationMs,
        ], $actor, $request);

        return [
            'prompt' => $cleanPrompt,
            'summary' => EcommerceChannelMapper::normalizeText($summary),
            'rationale' => $rationale,
            'sql' => $sql,
            'ai_engine' => $aiMode,
            'data_source' => $execution['source'],
            'columns' => $columns,
            'column_labels' => $columnLabels,
            'rows' => $previewRows,
            'row_inspectors' => $rowInspectors,
            'total_rows' => count($maskedRows),
            'duration_ms' => $durationMs,
            'export_token' => $exportToken,
            'export_url' => route('audit.ai.export', $exportToken),
            'follow_ups' => array_map(fn (string $f): string => EcommerceChannelMapper::normalizeText($f), $followUps),
            'pii_masked' => $this->piiMasker->isMasked(),
            'currency' => $this->currency->meta()['code'],
        ];
    }

    /**
     * Retrieve a cached query result for CSV export.
     *
     * @return array<string, mixed>|null
     */
    public function getCachedExport(string $token): ?array
    {
        $payload = Cache::get('audit:ai_export:'.$token);

        return is_array($payload) ? $payload : null;
    }

    /**
     * Call Google Gemini REST API to either answer conversationally or generate exact read-only BigQuery SQL.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array{needs_sql: bool, sql: string, rationale: string, response_style: string, direct_answer: string, follow_ups: array<int, string>}|null
     */
    private function callGeminiForPlan(string $prompt, string $dataset, array $history): ?array
    {
        $apiKey = trim((string) config('audit.gemini.api_key', ''));
        $model = (string) config('audit.gemini.model', 'gemini-3-flash-preview');

        if ($apiKey === '') {
            return null;
        }

        $schemaLines = $this->buildSchemaContext($dataset);
        $isLiveBq = $this->bigQuery->isLiveBigQueryConfigured();
        $masterTxnTable = $isLiveBq ? "`{$dataset}.unified_transactions`" : "`{$dataset}.transactions`";
        $dialectNote = $isLiveBq
            ? '3. Use valid Google BigQuery Standard SQL matching the EXACT table and column names listed below.'
            : '3. Use ANSI-compatible SQL functions (SUM, COUNT, AVG, MIN, MAX, ROUND, GROUP BY, ORDER BY, LIMIT) that run cleanly in SQLite and BigQuery.';

        $systemInstruction = implode("\n", [
            'You are RedHotDealz Audit AI, a senior internal audit assistant built into the RedHotDealz Continuous Audit Platform.',
            'You help internal auditors investigate live financial/audit records, inspect specific transactions or customers, draft remediation plans, and understand how to use every section of the platform.',
            '',
            'REDHOTDEALZ CONTINUOUS AUDIT PLATFORM KNOWLEDGE GUIDE:',
            '- Navigation Sections (8 sections, 41 live pages, all powered by Google BigQuery):',
            '  1. Executive Overview: Financial Exposure, Critical Findings, Control Health, Trends.',
            '  2. Revenue Assurance: Expected Revenue, Actual Revenue, Undercharging (fee leakage), Overcharging, Recovery (auditors can update recovery statuses).',
            '  3. Fraud & AML: Suspicious Activity, Risk Score, Transaction Patterns, Alert Outcomes.',
            '  4. Reconciliation: Settlement Aging (0-2, 3-6, 7-13, 14+ days), Unmatched Payments, Settlement Differences, Fee Reconciliation.',
            '  5. Compliance & KYC: Expired Documents, Incomplete Verification, Policy Violations (GL & Delegation of Authority / self-approvals), Card Expiration, Card Usage Exceptions.',
            '  6. Operational Performance: Channel Uptime, Failure Rates, Processing Delays, Cost to Serve, Performance Ratios (CAR, Liquidity, NPL, Cost-to-Income), Data Freshness.',
            '  7. Customer & Geography: Geographic Exposure (World -> Country -> State interactive map where clicking a state opens paginated transactions), Customer Behaviour, Concentration Risk, Currency Mix, Customer Experience.',
            '  8. Audit & Remediation: Open Findings, Overdue Actions, Closure Evidence, Audit Trail (tamper-evident SHA-256 log, Chronicle NDJSON export), Control Scripts (one-click read-only checks), Access Reviews, People & Rewards (HR/payroll anomalies), Data Governance. Also Risk-Based Audit Planning and Scheduled Reports in the profile menu.',
            '- Platform Features:',
            '  * PII Masking badge (top bar): Protects customer IDs (e.g. CUST-3388 -> CUS-****3388), emails, and staff names across tables, modals, AI responses, and CSV exports. Admin and Auditor roles can toggle it; Viewer accounts are permanently locked to PII Masked. Every toggle is recorded in the Audit Trail.',
            '  * Currency Switcher (top bar): Converts monetary views across USD, NGN, GBP, and EUR.',
            '  * Click-to-Inspect Modal: Clicking any row in any table (or any state on Geographic Exposure) opens full live details from BigQuery.',
            '  * Roles (RBAC): Admin (full access + user management), Auditor (investigate, update remediation/recovery/card statuses, toggle PII), Viewer (read-only, PII permanently masked).',
            '',
            'DOMAIN-TO-TABLE MAPPING (USE THESE EXACT TABLES):',
            "- Individual transactions OR a specific customer's transaction history: {$masterTxnTable} (IDs look like TXN-004490 and CUST-3388).",
            "- Customer profile, segment, volume share, failure rate, fraud count: `{$dataset}.customer_behaviour_concentration`.",
            "- Undercharging / fee leakage: `{$dataset}.fee_leakage_exceptions`.",
            "- Overcharging: `{$dataset}.fee_overcharge_exceptions`.",
            "- Fee / revenue recovery tracking: `{$dataset}.revenue_recoveries`.",
            "- Expected vs actual monthly revenue: `{$dataset}.revenue_summary_monthly`.",
            "- Fee reconciliation by partner/channel: `{$dataset}.fee_reconciliation_summary`.",
            "- Unreconciled / settlement aging / unmatched payments: `{$dataset}.reconciliation_aging`.",
            "- Partner settlement differences: `{$dataset}.partner_settlement_differences`.",
            "- Fraud / suspicious activity / structuring / velocity: `{$dataset}.fraud_alerts` and `{$dataset}.fraud_risk_scores`.",
            "- KYC breaches / expired documents / incomplete verification: `{$dataset}.kyc_limit_breaches`.",
            "- Policy violations / GL & Delegation of Authority (DOA) / self-approvals: `{$dataset}.gl_doa_exceptions`.",
            "- Card expiration & card usage exceptions: `{$dataset}.card_lifecycle_audit` and `{$dataset}.card_usage_exceptions`.",
            "- Channel uptime, failure rates, processing delays: `{$dataset}.channel_uptime_incidents`, `{$dataset}.channel_failure_rates`, `{$dataset}.channel_processing_delays`.",
            "- Cost to serve & regulatory financial ratios: `{$dataset}.cost_to_serve_analysis`, `{$dataset}.financial_regulatory_ratios`.",
            "- Geographic exposure & currency mix: `{$dataset}.geography_currency_summary`.",
            "- Open findings, overdue actions, closure evidence: `{$dataset}.audit_findings_register` (IDs like FND-2026-001).",
            "- Audit plans, control scripts, access reviews, people & rewards, data freshness/governance: `{$dataset}.risk_audit_plans`, `{$dataset}.audit_control_scripts`, `{$dataset}.access_reviews`, `{$dataset}.hr_payroll_review`, `{$dataset}.data_freshness_monitor`, `{$dataset}.data_governance_catalog`.",
            '',
            'E-COMMERCE PAYMENT METHOD MAPPING (CRITICAL):',
            '- This is an e-commerce audit platform. Auditors refer to payment methods as: "Online Card", "Coupons", "Digital Wallet", "Express Checkout", "Recurring Billing", "Web Checkout", "Mobile App", "International Checkout", and "Instant Pay API".',
            '- When writing WHERE clauses on `channel` in BigQuery SQL, map those e-commerce names to the underlying stored values: "Online Card" -> (\'Card/POS\', \'Card Acquiring\', \'Online Card\'), "Coupons" -> (\'Bank Transfer\', \'Coupons\'), "Digital Wallet" -> (\'ATM\', \'Digital Wallet\'), "Express Checkout" -> (\'POS Terminal\', \'Express Checkout\'), "Recurring Billing" -> (\'API/Direct Debit\', \'Recurring Billing\'), "International Checkout" -> (\'Cross-Border Wire\', \'International Checkout\'), "Instant Pay API" -> (\'Open Banking API\', \'Instant Pay API\').',
            '- In your answers and follow-ups, ALWAYS use the e-commerce payment method names and NEVER say POS, ATM, or Bank Transfer.',
            '',
            'SPECIFIC ENTITY & MASKED ID LOOKUP RULES (CRITICAL):',
            "- When the user mentions a specific transaction ID (e.g. TXN-004490), ALWAYS query {$masterTxnTable} with WHERE UPPER(transaction_id) = 'TXN-004490' and select all relevant columns (amount, expected/actual fee, channel, country, state, customer_id, kyc_tier, kyc_status, status, settlement_status, settlement_partner, days_unreconciled, is_fraud_flagged, fraud_reason).",
            "- When the user mentions a specific customer ID (e.g. CUST-3388, OR a masked ID copied from the UI like CUS****3388 or CUS-****3388), extract the digits (e.g. 3388) and match using WHERE customer_id = 'CUST-3388' (or WHERE customer_id LIKE '%3388' if masked with asterisks). Query {$masterTxnTable} (ordered by transaction_date DESC LIMIT 25) so the auditor gets the customer's real transactions and risk signals.",
            "- When the user asks about a specific finding ID (e.g. FND-2026-035) and/or asks to draft a remediation plan or root-cause summary for it, query `{$dataset}.audit_findings_register` with WHERE UPPER(finding_id) = 'FND-2026-035' AND set \"response_style\" to \"draft\".",
            '',
            'DECISION & OUTPUT RULES:',
            '1. Output ONLY valid JSON with keys: "needs_sql" (boolean), "sql" (string), "rationale" (string), "response_style" ("brief" | "deep_dive" | "draft"), "direct_answer" (string), and "follow_ups" (array of 2 to 3 short natural auditor follow-up questions).',
            '2. Set "needs_sql" to false ONLY when the user asks about platform features, UI navigation, badges/terminology (e.g. PII Masking, RBAC), audit methodology, greetings, or general explanations that do NOT need live data. In that case, put a thorough, clear Markdown answer in "direct_answer". Set "needs_sql" to true whenever the user asks about data, counts, trends, rankings, exceptions, or any specific customer, transaction, finding, partner, country, state, or channel.',
            $dialectNote,
            '4. When "needs_sql" is true, "sql" MUST start with SELECT or WITH and NEVER contain INSERT, UPDATE, DELETE, DROP, ALTER, TRUNCATE, CREATE, MERGE, or multiple statements.',
            '5. Always qualify table names with backticks like `'.$dataset.'.table_name` and ALWAYS include LIMIT 50 (or smaller).',
            '6. Never invent column names; use ONLY the exact columns listed below.',
            '7. Choose "response_style": use "deep_dive" for specific transaction/customer/finding inspections, "draft" for remediation plans/memos/recommendations, and "brief" for aggregations/rankings/lists.',
            '8. Write "rationale", "direct_answer", and "follow_ups" in plain executive auditor English. Avoid raw SQL terms, snake_case table/column names, and em/en dashes.',
            '',
            'AVAILABLE LIVE TABLES & EXACT COLUMNS:',
            ...$schemaLines,
        ]);

        $contents = [];
        foreach ($history as $turn) {
            $contents[] = [
                'role' => $turn['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $turn['content']]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $prompt]],
        ];

        try {
            $response = $this->postGeminiJson($apiKey, $model, $systemInstruction, $contents, 0.1, 16);
            if ($response === null) {
                return null;
            }

            $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
            if ($text === '') {
                return null;
            }

            $cleanedJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text)) ?? trim($text);
            $decoded = json_decode($cleanedJson, true);

            if (! is_array($decoded)) {
                return null;
            }

            $needsSql = (bool) ($decoded['needs_sql'] ?? ! empty($decoded['sql']));

            if ($needsSql && empty($decoded['sql'])) {
                return null;
            }

            $style = in_array($decoded['response_style'] ?? 'brief', ['brief', 'deep_dive', 'draft'], true)
                ? (string) $decoded['response_style']
                : 'brief';

            return [
                'needs_sql' => $needsSql,
                'sql' => trim((string) ($decoded['sql'] ?? '')),
                'rationale' => trim((string) ($decoded['rationale'] ?? 'Read-only analysis of RedHotDealz continuous audit records.')),
                'response_style' => $style,
                'direct_answer' => trim((string) ($decoded['direct_answer'] ?? '')),
                'follow_ups' => is_array($decoded['follow_ups'] ?? null) ? array_values($decoded['follow_ups']) : [],
            ];
        } catch (Throwable $e) {
            Log::info('Gemini API unavailable; falling back to deterministic audit SQL engine.', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Synthesize an executive, adaptive Gemini narrative over the PII-masked query result rows.
     *
     * @param  array<int, array<string, mixed>>  $maskedRows
     * @param  array<int, string>  $columns
     * @return array{summary: string, follow_ups: array<int, string>}|null
     */
    private function synthesizeGeminiNarrative(
        string $prompt,
        string $rationale,
        array $maskedRows,
        array $columns,
        string $responseStyle = 'brief'
    ): ?array {
        $apiKey = trim((string) config('audit.gemini.api_key', ''));

        if ($apiKey === '') {
            return null;
        }

        $currencyMeta = $this->currency->meta();
        $sampleRows = array_slice($maskedRows, 0, 20);
        $rowCount = count($maskedRows);

        $styleGuidance = match ($responseStyle) {
            'deep_dive' => [
                '1. Answer directly about the specific transaction, customer, or record requested.',
                '2. Summarize key profile/transaction attributes clearly using bullet points (using "- "): amount, channel, geography, fee variance (expected vs actual), KYC status, settlement status/aging, and any fraud flags.',
                '3. Highlight any control exceptions or risk signals clearly, and keep total length focused (80 to 180 words).',
            ],
            'draft' => [
                '1. Fulfill the auditor drafting request directly (e.g. remediation action plan, root-cause summary, or management recommendation) grounded strictly in the live record data provided.',
                '2. Organize clearly using concise headings ("### ") and bullet points ("- ") covering Root Cause, Immediate Containment, Corrective Actions, Owner & Timeline, and Verification Evidence.',
                '3. Keep it crisp, practical, and executive-ready (140 to 260 words).',
            ],
            default => [
                '1. Lead with 1 crisp executive headline sentence answering the auditor directly using exact figures.',
                '2. Follow with 2 to 4 concise bullet points (using "- ") highlighting the top drivers, risk concentrations, or outliers.',
                '3. Keep total length concise (around 60 to 140 words).',
            ],
        };

        $systemInstruction = implode("\n", [
            'You are RedHotDealz Audit AI, presenting live audit findings to an executive internal auditor.',
            'Output ONLY valid JSON with keys: "summary" (string in clean Markdown) and "follow_ups" (array of 3 concise follow-up questions the auditor might ask next).',
            'STYLE RULES FOR "summary":',
            ...$styleGuidance,
            '4. Use **bold** sparingly for key amounts, counts, IDs, or entity names.',
            '5. Do NOT use em dashes, en dashes, raw SQL terms, snake_case column/table names, or legacy banking terms (never say POS, ATM, or Bank Transfer; use Online Card, Digital Wallet, Coupons, Express Checkout, Recurring Billing, Web Checkout, Mobile App).',
            '6. If 0 rows were returned, state clearly that no matching audit record was found and suggest checking the ID format (e.g. TXN-004490, CUST-3388, FND-2026-001) or broadening the filter.',
            sprintf('7. Monetary columns ending in _usd are in USD. Active display currency is %s (%s, 1 USD = %s %s). Mention figures cleanly.', $currencyMeta['code'], $currencyMeta['symbol'], $currencyMeta['rate'], $currencyMeta['code']),
        ]);

        $userPayload = json_encode([
            'auditor_question' => $prompt,
            'check_description' => $rationale,
            'response_style' => $responseStyle,
            'total_records_returned' => $rowCount,
            'columns' => $columns,
            'sample_records' => $sampleRows,
        ], JSON_UNESCAPED_SLASHES);

        try {
            $response = $this->postGeminiJson(
                $apiKey,
                'gemini-3.1-flash-lite',
                $systemInstruction,
                [
                    [
                        'role' => 'user',
                        'parts' => [['text' => (string) $userPayload]],
                    ],
                ],
                0.2,
                12
            );

            if ($response === null) {
                return null;
            }

            $text = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
            if ($text === '') {
                return null;
            }

            $cleanedJson = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text)) ?? trim($text);
            $decoded = json_decode($cleanedJson, true);

            if (! is_array($decoded) || empty($decoded['summary'])) {
                return null;
            }

            return [
                'summary' => trim((string) $decoded['summary']),
                'follow_ups' => is_array($decoded['follow_ups'] ?? null) ? array_values($decoded['follow_ups']) : [],
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Send a JSON-mode generateContent request to Gemini with automatic failover across models
     * on transient capacity errors (429/500/502/503/504), deprecated models (404), or timeouts.
     *
     * @param  array<int, array<string, mixed>>  $contents
     */
    private function postGeminiJson(
        string $apiKey,
        string $configuredModel,
        string $systemInstruction,
        array $contents,
        float $temperature,
        int $timeoutSeconds,
    ): ?Response {
        $candidates = array_values(array_unique(array_filter([
            trim($configuredModel),
            'gemini-3.1-flash-lite',
            'gemini-3-flash-preview',
        ])));

        $retryableStatuses = [404, 429, 500, 502, 503, 504];

        foreach ($candidates as $candidate) {
            $url = sprintf(
                'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
                urlencode($candidate),
                urlencode($apiKey)
            );

            try {
                $response = Http::timeout($timeoutSeconds)
                    ->acceptJson()
                    ->post($url, [
                        'system_instruction' => [
                            'parts' => [['text' => $systemInstruction]],
                        ],
                        'contents' => $contents,
                        'generationConfig' => [
                            'temperature' => $temperature,
                            'responseMimeType' => 'application/json',
                        ],
                    ]);

                if ($response->successful()) {
                    return $response;
                }

                if (in_array($response->status(), $retryableStatuses, true)) {
                    Log::info('Gemini model returned retryable status; failing over to next model.', [
                        'model' => $candidate,
                        'status' => $response->status(),
                    ]);

                    continue;
                }

                Log::info('Gemini API returned non-retryable status.', [
                    'model' => $candidate,
                    'status' => $response->status(),
                ]);

                return null;
            } catch (Throwable $e) {
                Log::info('Gemini model call threw exception; failing over to next model.', [
                    'model' => $candidate,
                    'error' => $e->getMessage(),
                ]);

                continue;
            }
        }

        return null;
    }

    /**
     * Discover live BigQuery table & column metadata (cached) so Gemini always uses exact live tables/columns.
     * Prioritizes `public_transactions` (the real master view) and excludes the stale seeded `transactions` table
     * plus internal hash-suffixed backing tables.
     *
     * @return array<int, string>
     */
    private function buildSchemaContext(string $dataset): array
    {
        if ($this->bigQuery->isLiveBigQueryConfigured()) {
            $cacheKey = 'audit:gemini:live_schema:v3:'.$dataset;
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && $cached !== []) {
                return $cached;
            }

            try {
                $result = $this->bigQuery->query(
                    "SELECT table_name, STRING_AGG(CONCAT(column_name, ' (', data_type, ')'), ', ' ORDER BY ordinal_position) AS cols ".
                    "FROM `{$dataset}.INFORMATION_SCHEMA.COLUMNS` ".
                    "WHERE table_name NOT LIKE 'public_transactions_%' ".
                    "AND table_name NOT LIKE 'continuous__audit_%' ".
                    "AND table_name NOT LIKE 'public_rhd__demo__%' ".
                    'GROUP BY table_name ORDER BY table_name',
                    [],
                    1800
                );

                $rows = $result['rows'] ?? [];
                $hasUnified = collect($rows)->contains(fn (array $r): bool => ($r['table_name'] ?? '') === 'unified_transactions');

                $lines = [];
                foreach ($rows as $row) {
                    $t = (string) ($row['table_name'] ?? '');
                    $c = (string) ($row['cols'] ?? '');
                    if ($t === '' || $c === '') {
                        continue;
                    }
                    // Expose unified_transactions as the single master transaction view when present
                    if ($hasUnified && in_array($t, ['transactions', 'public_transactions'], true)) {
                        continue;
                    }
                    $lines[] = "- `{$dataset}.{$t}`: {$c}";
                }

                if ($lines !== []) {
                    Cache::put($cacheKey, $lines, 1800);

                    return $lines;
                }
            } catch (Throwable $e) {
                Log::warning('Unable to query live BigQuery INFORMATION_SCHEMA for Gemini context.', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $schemaLines = [];
        foreach ($this->bigQuery->schemaCatalog() as $table => $meta) {
            $cols = implode(', ', array_map(fn (array $c): string => $c['name'].' ('.$c['type'].')', $meta['columns']));
            $schemaLines[] = "- `{$dataset}.{$table}`: {$meta['description']} Columns: {$cols}";
        }

        return $schemaLines;
    }

    /**
     * Deterministic NL-to-SQL fallback so Audit AI works reliably in test and offline environments,
     * including specific Transaction, Customer (raw or masked), and Finding lookups.
     *
     * @return array{sql: string, rationale: string}
     */
    private function compileDeterministicSql(string $prompt, string $dataset): array
    {
        $q = strtolower($prompt);
        $isLiveBq = $this->bigQuery->isLiveBigQueryConfigured();
        $txnTable = $isLiveBq ? "`{$dataset}.unified_transactions`" : "`{$dataset}.transactions`";

        // 1. Specific Transaction ID lookup (e.g. TXN-004490 or TXN-2026-100016)
        if (preg_match('/\b(TXN-[A-Z0-9-]+)\b/i', $prompt, $m) === 1) {
            $txnId = strtoupper($m[1]);
            $selectCols = $isLiveBq
                ? 'transaction_id, transaction_date, customer_id, customer_segment, kyc_tier, kyc_status, country, state, channel, product, currency, ROUND(amount_usd, 2) AS amount_usd, ROUND(expected_fee_usd, 2) AS expected_fee_usd, ROUND(actual_fee_usd, 2) AS actual_fee_usd, status, settlement_status, settlement_partner, days_unreconciled, is_fraud_flagged, fraud_reason'
                : 'transaction_id, transaction_date, customer_id, country, state_region, channel, currency, ROUND(amount_usd, 2) AS amount_usd, ROUND(fee_usd, 2) AS fee_usd, settlement_partner, status';

            return [
                'sql' => "SELECT {$selectCols}\nFROM {$txnTable}\nWHERE UPPER(transaction_id) = '{$txnId}'\nLIMIT 10",
                'rationale' => "Retrieved full audit details for transaction {$txnId}.",
            ];
        }

        // 2. Specific Customer ID lookup (raw CUST-3388, CUS-CA-23328, or masked CUS****3388 / CUS-****3388)
        if (preg_match('/\b(CUST-[0-9]+|CUS-[A-Z]{2}-[0-9]+|CUS-?\*{2,}([0-9]{3,6}))\b/i', $prompt, $m) === 1) {
            $rawMatch = strtoupper($m[1]);
            $suffix = $m[2] ?? '';
            $where = $suffix !== ''
                ? "customer_id LIKE '%{$suffix}'"
                : "UPPER(customer_id) = '{$rawMatch}'";

            $selectCols = $isLiveBq
                ? 'transaction_id, transaction_date, customer_id, customer_segment, kyc_tier, kyc_status, country, state, channel, product, currency, ROUND(amount_usd, 2) AS amount_usd, ROUND(expected_fee_usd, 2) AS expected_fee_usd, ROUND(actual_fee_usd, 2) AS actual_fee_usd, status, settlement_status, is_fraud_flagged'
                : 'transaction_id, transaction_date, customer_id, country, state_region, channel, currency, ROUND(amount_usd, 2) AS amount_usd, ROUND(fee_usd, 2) AS fee_usd, status';

            return [
                'sql' => "SELECT {$selectCols}\nFROM {$txnTable}\nWHERE {$where}\nORDER BY transaction_date DESC\nLIMIT 25",
                'rationale' => 'Retrieved transaction history and control attributes for the requested customer.',
            ];
        }

        // 3. Specific Finding ID lookup (e.g. FND-2026-035)
        if ($isLiveBq && preg_match('/\b(FND-[0-9]{4}-[0-9]+)\b/i', $prompt, $m) === 1) {
            $findingId = strtoupper($m[1]);

            return [
                'sql' => "SELECT finding_id, domain, title, severity, country, ROUND(financial_impact_usd, 2) AS financial_impact_usd, owner, status, opened_date, due_date, is_overdue, closed_date, evidence_summary\nFROM `{$dataset}.audit_findings_register`\nWHERE UPPER(finding_id) = '{$findingId}'\nLIMIT 5",
                'rationale' => "Retrieved full details and remediation status for audit finding {$findingId}.",
            ];
        }

        if (str_contains($q, 'overcharg')) {
            if ($isLiveBq) {
                return [
                    'sql' => "SELECT overcharge_id, transaction_id, customer_id, country, channel, ROUND(overcharge_usd, 2) AS overcharge_usd, refund_status\nFROM `{$dataset}.fee_overcharge_exceptions`\nORDER BY overcharge_usd DESC\nLIMIT 25",
                    'rationale' => 'Ranked fee overcharging exceptions by overcharge amount and refund status.',
                ];
            }
        }

        if (str_contains($q, 'recover')) {
            if ($isLiveBq) {
                return [
                    'sql' => "SELECT recovery_id, country, channel, ROUND(identified_usd, 2) AS identified_usd, ROUND(recovered_usd, 2) AS recovered_usd, recovery_status, owner\nFROM `{$dataset}.revenue_recoveries`\nORDER BY identified_usd DESC\nLIMIT 25",
                    'rationale' => 'Summarized revenue recovery cases by identified leakage and amount recovered.',
                ];
            }
        }

        if (str_contains($q, 'leakage') || str_contains($q, 'shortfall') || str_contains($q, 'undercharg') || str_contains($q, 'fee')) {
            $shortfallCol = $isLiveBq ? 'fee_shortfall_usd' : 'shortfall_usd';

            return [
                'sql' => "SELECT channel, currency, COUNT(*) AS exception_count, ROUND(SUM({$shortfallCol}), 2) AS total_shortfall_usd\nFROM `{$dataset}.fee_leakage_exceptions`\nGROUP BY channel, currency\nORDER BY total_shortfall_usd DESC\nLIMIT 25",
                'rationale' => 'Aggregated fee undercharging exceptions by payment channel and currency ranked by total shortfall.',
            ];
        }

        if (str_contains($q, 'reconcil') || str_contains($q, 'unmatched') || str_contains($q, '14+') || str_contains($q, 'aging') || str_contains($q, 'partner') || str_contains($q, 'settlement')) {
            return [
                'sql' => "SELECT settlement_partner, aging_bucket, COUNT(*) AS break_count, ROUND(SUM(amount_usd), 2) AS exposure_usd\nFROM `{$dataset}.reconciliation_aging`\nGROUP BY settlement_partner, aging_bucket\nORDER BY exposure_usd DESC\nLIMIT 30",
                'rationale' => 'Grouped unreconciled settlement breaks by clearing partner and aging bucket.',
            ];
        }

        if (str_contains($q, 'structuring') || str_contains($q, 'velocity') || str_contains($q, 'fraud') || str_contains($q, 'late-night') || str_contains($q, 'aml') || str_contains($q, 'suspicious')) {
            if ($isLiveBq) {
                return [
                    'sql' => "SELECT detected_fraud_type, country, COUNT(*) AS alert_count, ROUND(SUM(amount_usd), 2) AS flagged_volume_usd, MAX(daily_txn_count) AS peak_daily_velocity\nFROM `{$dataset}.fraud_alerts`\nGROUP BY detected_fraud_type, country\nORDER BY flagged_volume_usd DESC\nLIMIT 25",
                    'rationale' => 'Summarized suspicious activity and AML alerts by typology and country.',
                ];
            }

            return [
                'sql' => "SELECT alert_type, country, COUNT(*) AS alert_count, ROUND(SUM(amount_usd), 2) AS flagged_volume_usd, ROUND(AVG(risk_score), 1) AS avg_risk_score\nFROM `{$dataset}.fraud_alerts`\nGROUP BY alert_type, country\nORDER BY flagged_volume_usd DESC\nLIMIT 25",
                'rationale' => 'Summarized fraud and AML alerts by typology and country with average risk scores.',
            ];
        }

        if (str_contains($q, 'kyc') || str_contains($q, 'tier 1') || str_contains($q, 'missing') || str_contains($q, 'expired') || str_contains($q, 'verification')) {
            if ($isLiveBq) {
                return [
                    'sql' => "SELECT transaction_id, transaction_date, customer_id, country, kyc_tier, kyc_status, compliance_flag, ROUND(amount_usd, 2) AS amount_usd\nFROM `{$dataset}.kyc_limit_breaches`\nORDER BY amount_usd DESC\nLIMIT 25",
                    'rationale' => 'Listed highest-value KYC tier limit and verification exceptions.',
                ];
            }

            return [
                'sql' => "SELECT breach_id, breach_date, customer_id, country, kyc_tier, doc_status, ROUND(txn_amount_usd, 2) AS txn_amount_usd, status\nFROM `{$dataset}.kyc_limit_breaches`\nORDER BY txn_amount_usd DESC\nLIMIT 25",
                'rationale' => 'Listed highest-value KYC tier limit and documentation exceptions.',
            ];
        }

        if (str_contains($q, 'gl') || str_contains($q, 'doa') || str_contains($q, 'authority') || str_contains($q, 'self-approv') || str_contains($q, 'journal') || str_contains($q, 'policy')) {
            return [
                'sql' => "SELECT exception_id, posting_date, journal_ref, gl_account, preparer_name, approver_name, exception_type, ROUND(amount_usd, 2) AS amount_usd, ROUND(excess_amount_usd, 2) AS excess_amount_usd\nFROM `{$dataset}.gl_doa_exceptions`\nORDER BY excess_amount_usd DESC\nLIMIT 25",
                'rationale' => 'Identified ledger postings exceeding Delegation of Authority limits or self-approved.',
            ];
        }

        if (str_contains($q, 'ratio') || str_contains($q, 'car') || str_contains($q, 'liquidity') || str_contains($q, 'npl') || str_contains($q, 'cost-to-income')) {
            return [
                'sql' => "SELECT period_month, entity_region, car_pct, liquidity_ratio_pct, npl_ratio_pct, cost_to_income_pct, any_breach\nFROM `{$dataset}.financial_regulatory_ratios`\nWHERE any_breach = 1\nORDER BY period_month DESC\nLIMIT 30",
                'rationale' => 'Extracted regulatory ratio periods where capital adequacy, liquidity, NPL, or cost-to-income breached thresholds.',
            ];
        }

        if (str_contains($q, 'uptime') || str_contains($q, 'mttr') || str_contains($q, 'incident') || str_contains($q, 'downtime') || str_contains($q, 'sla')) {
            return [
                'sql' => "SELECT channel, COUNT(*) AS incident_count, ROUND(AVG(uptime_pct), 3) AS avg_uptime_pct, ROUND(AVG(mttr_minutes), 1) AS avg_mttr_mins, ROUND(SUM(revenue_impact_usd), 2) AS revenue_impact_usd\nFROM `{$dataset}.channel_uptime_incidents`\nGROUP BY channel\nORDER BY avg_uptime_pct ASC\nLIMIT 20",
                'rationale' => 'Compiled channel availability, average resolution time, and revenue impact across operational incidents.',
            ];
        }

        if (str_contains($q, 'payroll') || str_contains($q, 'ghost') || str_contains($q, 'salary') || str_contains($q, 'hr') || str_contains($q, 'training') || str_contains($q, 'people')) {
            return [
                'sql' => "SELECT review_id, employee_id, employee_name, country, department, exception_category, ROUND(base_salary_usd, 2) AS base_salary_usd, salary_variance_pct, training_completion_pct\nFROM `{$dataset}.hr_payroll_review`\nWHERE exception_category != 'Compliant'\nORDER BY salary_variance_pct DESC\nLIMIT 25",
                'rationale' => 'Surfaced payroll anomalies including ghost worker indicators, salary spikes, and overdue compliance training.',
            ];
        }

        if (str_contains($q, 'cost-to-serve') || str_contains($q, 'margin') || str_contains($q, 'loss') || str_contains($q, 'profit')) {
            return [
                'sql' => "SELECT country, channel, currency, ROUND(SUM(gross_revenue_usd), 2) AS gross_revenue_usd, ROUND(SUM(total_cost_usd), 2) AS total_cost_usd, ROUND(SUM(net_margin_usd), 2) AS net_margin_usd\nFROM `{$dataset}.cost_to_serve_analysis`\nGROUP BY country, channel, currency\nORDER BY net_margin_usd ASC\nLIMIT 25",
                'rationale' => 'Ranked country and payment channel corridors from lowest to highest net margin.',
            ];
        }

        if (str_contains($q, 'customer') || str_contains($q, 'concentration')) {
            if ($isLiveBq) {
                return [
                    'sql' => "SELECT customer_id, customer_segment, country, state, primary_channel, txn_count, ROUND(total_volume_usd, 2) AS total_volume_usd, failure_rate_pct, fraud_flags\nFROM `{$dataset}.customer_behaviour_concentration`\nORDER BY total_volume_usd DESC\nLIMIT 25",
                    'rationale' => 'Ranked top customers by total transaction volume, failure rate, and fraud flag count.',
                ];
            }
        }

        if (str_contains($q, 'geo') || str_contains($q, 'country') || str_contains($q, 'state') || str_contains($q, 'region') || str_contains($q, 'nigeria') || str_contains($q, 'united states')) {
            if ($isLiveBq) {
                return [
                    'sql' => "SELECT country, state, currency, SUM(txn_count) AS total_txns, ROUND(SUM(total_amount_usd), 2) AS total_volume_usd\nFROM `{$dataset}.geography_currency_summary`\nGROUP BY country, state, currency\nORDER BY total_volume_usd DESC\nLIMIT 25",
                    'rationale' => 'Aggregated multi-currency payment volume by country and state.',
                ];
            }

            return [
                'sql' => "SELECT country, state_region, currency, SUM(txn_count) AS total_txns, ROUND(SUM(volume_usd), 2) AS total_volume_usd, ROUND(AVG(failure_rate_pct), 2) AS avg_failure_rate_pct\nFROM `{$dataset}.geography_currency_summary`\nGROUP BY country, state_region, currency\nORDER BY total_volume_usd DESC\nLIMIT 25",
                'rationale' => 'Aggregated multi-currency payment volume and channel failure rates by country and region.',
            ];
        }

        if (str_contains($q, 'finding') || str_contains($q, 'overdue') || str_contains($q, 'remediation')) {
            if ($isLiveBq) {
                return [
                    'sql' => "SELECT finding_id, title, domain, severity, status, owner, due_date, ROUND(financial_impact_usd, 2) AS financial_impact_usd\nFROM `{$dataset}.audit_findings_register`\nORDER BY financial_impact_usd DESC\nLIMIT 25",
                    'rationale' => 'Ranked open and overdue audit findings by financial impact.',
                ];
            }
        }

        if (str_contains($q, 'audit plan') || str_contains($q, 'business unit') || str_contains($q, 'risk score')) {
            return [
                'sql' => "SELECT plan_id, business_unit, region, risk_rating, residual_risk_score, assigned_auditor, cycle_status, open_findings, remediation_deadline\nFROM `{$dataset}.risk_audit_plans`\nORDER BY residual_risk_score DESC\nLIMIT 25",
                'rationale' => 'Listed business units ranked by residual risk score with assigned auditors and remediation deadlines.',
            ];
        }

        return [
            'sql' => "SELECT country, currency, channel, COUNT(*) AS txn_count, ROUND(SUM(amount_usd), 2) AS total_volume_usd\nFROM {$txnTable}\nGROUP BY country, currency, channel\nORDER BY total_volume_usd DESC\nLIMIT 25",
            'rationale' => 'Summarized global multi-currency transaction volumes across operating markets and channels.',
        ];
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     * @return array<int, array{role: string, content: string}>
     */
    private function sanitizeHistory(array $history): array
    {
        $clean = [];
        foreach (array_slice($history, -6) as $turn) {
            $role = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($turn['content'] ?? ''));
            if ($content !== '') {
                $clean[] = [
                    'role' => $role,
                    'content' => Str::limit($content, 600, ''),
                ];
            }
        }

        return $clean;
    }

    /**
     * @param  array<int, string>  $columns
     * @return array<string, string>
     */
    private function buildColumnLabels(array $columns): array
    {
        $acronyms = [
            'usd' => '(USD)',
            'ngn' => '(NGN)',
            'gbp' => '(GBP)',
            'eur' => '(EUR)',
            'kyc' => 'KYC',
            'aml' => 'AML',
            'gl' => 'GL',
            'doa' => 'DOA',
            'car' => 'CAR',
            'npl' => 'NPL',
            'sla' => 'SLA',
            'mttr' => 'MTTR',
            'pct' => '%',
            'id' => 'ID',
            'txn' => 'Transaction',
            'txns' => 'Transactions',
            'avg' => 'Avg',
            'mins' => '(Mins)',
            'hr' => 'HR',
        ];

        $labels = [];
        foreach ($columns as $col) {
            $parts = explode('_', strtolower($col));
            $formatted = [];
            foreach ($parts as $p) {
                $formatted[] = $acronyms[$p] ?? ucfirst($p);
            }
            $labels[$col] = implode(' ', $formatted);
        }

        return $labels;
    }

    /**
     * Build safe click-to-inspect metadata for returned rows without leaking masked PII.
     *
     * @param  array<int, array<string, mixed>>  $rawRows
     * @return array<int, array{type: string, id: string}|null>
     */
    private function buildRowInspectors(array $rawRows): array
    {
        $isMasked = $this->piiMasker->isMasked();
        $inspectors = [];

        foreach ($rawRows as $row) {
            $found = null;
            foreach (self::INSPECTABLE_COLUMNS as $col => $type) {
                if (! array_key_exists($col, $row) || empty($row[$col])) {
                    continue;
                }

                // Never emit raw customer_id in JSON response when PII masking is enforced
                if ($col === 'customer_id' && $isMasked) {
                    continue;
                }

                $found = [
                    'type' => $type,
                    'id' => (string) $row[$col],
                ];
                break;
            }
            $inspectors[] = $found;
        }

        return $inspectors;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function maskRowPii(array $row): array
    {
        $masked = [];
        foreach ($row as $col => $val) {
            $lower = strtolower((string) $col);
            if ($val === null) {
                $masked[$col] = null;
            } elseif (in_array($lower, self::PII_ID_COLUMNS, true)) {
                $masked[$col] = $this->piiMasker->maskIdentifier((string) $val);
            } elseif (in_array($lower, self::PII_EMAIL_COLUMNS, true)) {
                $masked[$col] = $this->piiMasker->maskEmail((string) $val);
            } elseif (in_array($lower, self::PII_NAME_COLUMNS, true)) {
                $masked[$col] = $this->piiMasker->maskName((string) $val);
            } else {
                $masked[$col] = $val;
            }
        }

        return $masked;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $columns
     */
    private function buildExecutiveSummary(string $prompt, array $rows, array $columns, string $rationale): string
    {
        $count = count($rows);
        if ($count === 0) {
            return "{$rationale} No matching audit records were found for this criteria.";
        }

        $usdCol = null;
        foreach ($columns as $col) {
            if (str_ends_with(strtolower($col), '_usd')) {
                $usdCol = $col;
                break;
            }
        }

        $lines = [
            "{$rationale} Found **{$count}** matching audit record".($count === 1 ? '' : 's').'.',
        ];

        if ($usdCol !== null) {
            $totalUsd = array_sum(array_map(fn (array $r): float => (float) ($r[$usdCol] ?? 0), $rows));
            $formatted = $this->currency->format($totalUsd, null, true);
            $label = trim(preg_replace('/^total\s+/', '', str_replace('_', ' ', str_replace('_usd', '', strtolower($usdCol)))) ?? '');
            $lines[] = "- Total {$label} across returned records: **{$formatted}** ({$this->currency->meta()['code']}).";
        }

        $firstRow = $rows[0];
        $leadKey = $columns[0] ?? null;
        if ($leadKey !== null && isset($firstRow[$leadKey]) && $firstRow[$leadKey] !== '') {
            $leadLabel = str_replace('_', ' ', strtolower($leadKey));
            $lines[] = "- Top record by {$leadLabel}: **{$firstRow[$leadKey]}**.";
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<int, mixed>  $candidateFollowUps
     * @return array<int, string>
     */
    private function normalizeFollowUps(array $candidateFollowUps, string $prompt): array
    {
        $clean = [];
        foreach ($candidateFollowUps as $item) {
            if (is_string($item)) {
                $trimmed = trim($item);
                if ($trimmed !== '' && strlen($trimmed) <= 140) {
                    $clean[] = $trimmed;
                }
            }
        }

        if ($clean === []) {
            return $this->buildDefaultFollowUps($prompt);
        }

        return array_slice($clean, 0, 3);
    }

    /**
     * @return array<int, string>
     */
    private function buildDefaultFollowUps(string $prompt): array
    {
        $q = strtolower($prompt);

        if (str_contains($q, 'fee') || str_contains($q, 'leakage') || str_contains($q, 'shortfall')) {
            return [
                'Break down the largest fee shortfalls by country',
                'Show the top 10 individual transactions driving fee undercharging',
                'Compare fee recovery progress against total leakage',
            ];
        }

        if (str_contains($q, 'reconcil') || str_contains($q, 'settlement') || str_contains($q, 'aging')) {
            return [
                'Which clearing partners hold the oldest 14+ day breaks?',
                'Show partner settlement differences currently under investigation',
                'Rank unmatched settlement exposure by currency',
            ];
        }

        if (str_contains($q, 'fraud') || str_contains($q, 'aml') || str_contains($q, 'structuring')) {
            return [
                'Show the highest-risk customer accounts with multiple fraud flags',
                'Break down structuring alerts by operating country',
                'Summarize alert investigation outcomes across typologies',
            ];
        }

        if (str_contains($q, 'kyc') || str_contains($q, 'compliance') || str_contains($q, 'document')) {
            return [
                'Which countries have the most expired customer verification documents?',
                'Show Tier 1 accounts exceeding transaction limits',
                'List policy violations involving self-approved ledger entries',
            ];
        }

        return [
            'Highlight our top unreconciled settlement risks aged 14+ days',
            'Show fee undercharging exposure by payment channel',
            'Summarize open high-severity audit findings and overdue actions',
        ];
    }
}
