<?php

use App\Http\Controllers\AuditGovernanceController;
use App\Http\Controllers\AuditPlanningController;
use App\Http\Controllers\AuditTrailController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ComplianceKycController;
use App\Http\Controllers\ExecutiveOverviewController;
use App\Http\Controllers\FraudMonitoringController;
use App\Http\Controllers\GeminiAiController;
use App\Http\Controllers\GeographyCxController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\ModulePageController;
use App\Http\Controllers\OperationalPerformanceController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\ReconciliationController;
use App\Http\Controllers\RecordInspectionController;
use App\Http\Controllers\RevenueAssuranceController;
use App\Http\Controllers\ScheduledReportController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\StorefrontActivityController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
    Route::get('/auth/google', [AuthController::class, 'redirectToGoogle'])->name('auth.google');
    Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');
    Route::post('/auth/google/token', [AuthController::class, 'handleGoogleIdToken'])->name('auth.google.token');
});

Route::middleware(['auth', 'role:admin,auditor,viewer'])->group(function (): void {
    Route::redirect('/', '/overview')->name('home');
    Route::get('/storefront/activity', StorefrontActivityController::class)->name('storefront.activity');

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/preferences/currency', [PreferenceController::class, 'updateCurrency'])->name('preferences.currency');
    Route::post('/preferences/date-range', [PreferenceController::class, 'updateDateRange'])->name('preferences.date-range');
    Route::post('/preferences/pii-masking', [PreferenceController::class, 'togglePiiMasking'])->name('preferences.pii');
    Route::post('/audit/inspect-record', [RecordInspectionController::class, 'inspect'])->name('audit.inspect-record');
    Route::get('/audit/search', [GlobalSearchController::class, 'index'])->name('audit.search');
    Route::get('/audit/search/suggest', [GlobalSearchController::class, 'suggest'])->name('audit.search.suggest');
    Route::get('/audit/search/export', [GlobalSearchController::class, 'export'])->name('audit.search.export');

    // 1. Executive Overview (Milestone A)
    Route::prefix('overview')->name('overview.')->group(function (): void {
        Route::get('/', [ExecutiveOverviewController::class, 'exposure'])->name('exposure');
        Route::get('/critical-findings', [ExecutiveOverviewController::class, 'criticalFindings'])->name('critical-findings');
        Route::get('/critical-findings/export', [ExecutiveOverviewController::class, 'exportCriticalFindings'])->name('critical-findings.export');
        Route::get('/control-health', [ExecutiveOverviewController::class, 'controlHealth'])->name('control-health');
        Route::get('/control-health/export', [ExecutiveOverviewController::class, 'exportControlHealth'])->name('control-health.export');
        Route::get('/trends', [ExecutiveOverviewController::class, 'trends'])->name('trends');
        Route::get('/trends/export', [ExecutiveOverviewController::class, 'exportTrends'])->name('trends.export');

        // Legacy compatibility routes
        Route::get('/control-priorities', [ExecutiveOverviewController::class, 'priorities'])->name('priorities');
        Route::get('/control-priorities/export', [ExecutiveOverviewController::class, 'exportPriorities'])->name('priorities.export');
        Route::get('/financial-ratios', [ExecutiveOverviewController::class, 'ratios'])->name('ratios');
        Route::get('/financial-ratios/export', [ExecutiveOverviewController::class, 'exportRatios'])->name('ratios.export');
    });

    // 2. Revenue Assurance (Milestone B)
    Route::prefix('revenue')->name('revenue.')->group(function (): void {
        Route::get('/expected', [RevenueAssuranceController::class, 'expectedRevenue'])->name('expected');
        Route::get('/actual', [RevenueAssuranceController::class, 'actualRevenue'])->name('actual');
        Route::get('/summary/export', [RevenueAssuranceController::class, 'exportRevenueSummary'])->name('summary.export');
        Route::get('/fee-leakage', [RevenueAssuranceController::class, 'feeLeakage'])->name('fee-leakage');
        Route::get('/fee-leakage/export', [RevenueAssuranceController::class, 'exportFeeLeakage'])->name('fee-leakage.export');
        Route::get('/overcharging', [RevenueAssuranceController::class, 'overcharging'])->name('overcharging');
        Route::get('/overcharging/export', [RevenueAssuranceController::class, 'exportOvercharging'])->name('overcharging.export');
        Route::get('/recovery', [RevenueAssuranceController::class, 'recovery'])->name('recovery');
        Route::get('/recovery/export', [RevenueAssuranceController::class, 'exportRecovery'])->name('recovery.export');
        Route::patch('/recovery/{recoveryId}/status', [RevenueAssuranceController::class, 'updateRecoveryStatus'])
            ->middleware('role:admin,auditor')
            ->name('recovery.status');

        // Legacy route alias
        Route::get('/cost-to-serve', [RevenueAssuranceController::class, 'costToServe'])->name('cost-to-serve');
        Route::get('/cost-to-serve/export', [RevenueAssuranceController::class, 'exportCostToServe'])->name('cost-to-serve.export');
    });

    // 3. Fraud & AML (Milestone C)
    Route::prefix('fraud')->name('fraud.')->group(function (): void {
        Route::get('/alerts', [FraudMonitoringController::class, 'alerts'])->name('alerts');
        Route::get('/alerts/export', [FraudMonitoringController::class, 'exportAlerts'])->name('alerts.export');
        Route::patch('/alerts/{alertId}/triage', [FraudMonitoringController::class, 'updateTriage'])
            ->middleware('role:admin,auditor')
            ->name('alerts.triage');
        Route::get('/risk-score', [FraudMonitoringController::class, 'riskScore'])->name('risk-score');
        Route::get('/risk-score/export', [FraudMonitoringController::class, 'exportRiskScore'])->name('risk-score.export');
        Route::get('/velocity-structuring', [FraudMonitoringController::class, 'velocity'])->name('velocity');
        Route::get('/outcomes', [FraudMonitoringController::class, 'outcomes'])->name('outcomes');
    });

    // 4. Reconciliation (Milestone B)
    Route::prefix('reconciliation')->name('reconciliation.')->group(function (): void {
        Route::get('/aging', [ReconciliationController::class, 'aging'])->name('aging');
        Route::get('/aging/export', [ReconciliationController::class, 'exportAging'])->name('aging.export');
        Route::patch('/aging/{reconId}/status', [ReconciliationController::class, 'updateStatus'])
            ->middleware('role:admin,auditor')
            ->name('aging.status');
        Route::get('/settlement-breaks', [ReconciliationController::class, 'breaks'])->name('breaks');
        Route::get('/differences', [ReconciliationController::class, 'differences'])->name('differences');
        Route::get('/differences/export', [ReconciliationController::class, 'exportDifferences'])->name('differences.export');
        Route::patch('/differences/{diffId}/status', [ReconciliationController::class, 'updateDifferenceStatus'])
            ->middleware('role:admin,auditor')
            ->name('differences.status');
        Route::get('/fee-reconciliation', [ReconciliationController::class, 'feeReconciliation'])->name('fee-recon');
        Route::get('/fee-reconciliation/export', [ReconciliationController::class, 'exportFeeReconciliation'])->name('fee-recon.export');
    });

    // 5. Compliance & KYC (Milestone C)
    Route::prefix('compliance')->name('compliance.')->group(function (): void {
        Route::get('/expired-documents', [ComplianceKycController::class, 'expiredDocuments'])->name('expired-documents');
        Route::get('/incomplete-verification', [ComplianceKycController::class, 'incompleteVerification'])->name('incomplete-verification');
        Route::get('/gl-doa', [ComplianceKycController::class, 'glDoa'])->name('gl-doa');
        Route::get('/gl-doa/export', [ComplianceKycController::class, 'exportGlDoa'])->name('gl-doa.export');
        Route::patch('/gl-doa/{exceptionId}/status', [ComplianceKycController::class, 'updateGlStatus'])
            ->middleware('role:admin,auditor')
            ->name('gl-doa.status');
        Route::get('/card-expiration', [ComplianceKycController::class, 'cardExpiration'])->name('card-expiration');
        Route::get('/card-expiration/export', [ComplianceKycController::class, 'exportCardExpiration'])->name('card-expiration.export');
        Route::get('/card-usage-exceptions', [ComplianceKycController::class, 'cardUsage'])->name('card-usage');
        Route::get('/card-usage-exceptions/export', [ComplianceKycController::class, 'exportCardUsage'])->name('card-usage.export');
        Route::patch('/card-usage-exceptions/{exceptionId}/status', [ComplianceKycController::class, 'updateCardUsageStatus'])
            ->middleware('role:admin,auditor')
            ->name('card-usage.status');

        // Legacy routes
        Route::get('/realtime', [ComplianceKycController::class, 'realtime'])->name('realtime');
        Route::get('/kyc-exceptions', [ComplianceKycController::class, 'kyc'])->name('kyc');
        Route::get('/kyc-exceptions/export', [ComplianceKycController::class, 'exportKyc'])->name('kyc.export');
        Route::patch('/kyc-exceptions/{breachId}/status', [ComplianceKycController::class, 'updateKycStatus'])
            ->middleware('role:admin,auditor')
            ->name('kyc.status');
    });

    // 6. Operational Performance (Milestone D)
    Route::prefix('operations')->name('operations.')->group(function (): void {
        Route::get('/channel-uptime', [OperationalPerformanceController::class, 'uptime'])->name('uptime');
        Route::get('/channel-uptime/export', [OperationalPerformanceController::class, 'exportUptime'])->name('uptime.export');
        Route::get('/failure-rates', [OperationalPerformanceController::class, 'failureRates'])->name('failure-rates');
        Route::get('/failure-rates/export', [OperationalPerformanceController::class, 'exportFailureRates'])->name('failure-rates.export');
        Route::get('/processing-delays', [OperationalPerformanceController::class, 'processingDelays'])->name('processing-delays');
        Route::get('/processing-delays/export', [OperationalPerformanceController::class, 'exportProcessingDelays'])->name('processing-delays.export');
        Route::get('/cost-to-serve', [RevenueAssuranceController::class, 'costToServe'])->name('cost-to-serve');
        Route::get('/performance-ratios', [ExecutiveOverviewController::class, 'ratios'])->name('ratios');
        Route::get('/data-freshness', [OperationalPerformanceController::class, 'dataFreshness'])->name('data-freshness');
        Route::get('/data-freshness/export', [OperationalPerformanceController::class, 'exportDataFreshness'])->name('data-freshness.export');

        // Legacy routes
        Route::get('/people-reward', [OperationalPerformanceController::class, 'people'])->name('people');
        Route::get('/people-reward/export', [OperationalPerformanceController::class, 'exportPeople'])->name('people.export');
    });

    // 7. Customer & Geography (Milestone D)
    Route::prefix('geography')->name('geography.')->group(function (): void {
        Route::get('/geo-map', [GeographyCxController::class, 'geoMap'])->name('map');
        Route::get('/customer-behaviour', [GeographyCxController::class, 'behaviour'])->name('behaviour');
        Route::get('/customer-behaviour/export', [GeographyCxController::class, 'exportBehaviour'])->name('behaviour.export');
        Route::get('/concentration-risk', [GeographyCxController::class, 'concentration'])->name('concentration');
        Route::get('/currency-mix', [GeographyCxController::class, 'currencyMix'])->name('currency-mix');
        Route::get('/channel-cx', [GeographyCxController::class, 'channelCx'])->name('cx');
        Route::get('/export', [GeographyCxController::class, 'exportGeography'])->name('export');
    });

    // 8. Audit & Remediation (Milestone E)
    Route::prefix('audit')->name('audit.')->group(function (): void {
        Route::get('/open-findings', [AuditGovernanceController::class, 'openFindings'])->name('open-findings');
        Route::get('/overdue-actions', [AuditGovernanceController::class, 'overdueActions'])->name('overdue-actions');
        Route::get('/closure-evidence', [AuditGovernanceController::class, 'closureEvidence'])->name('closure-evidence');
        Route::get('/findings/{mode}/export', [AuditGovernanceController::class, 'exportFindings'])->name('findings.export');
        Route::patch('/findings/{findingId}/status', [AuditGovernanceController::class, 'updateFindingStatus'])
            ->middleware('role:admin,auditor')
            ->name('findings.status');

        Route::get('/trail', [AuditTrailController::class, 'index'])->name('trail');
        Route::get('/trail/export-chronicle', [AuditTrailController::class, 'exportChronicleJson'])->name('trail.export');

        Route::get('/control-scripts', [AuditGovernanceController::class, 'controlScripts'])->name('control-scripts');
        Route::post('/control-scripts/{scriptId}/run', [AuditGovernanceController::class, 'runControlScript'])->name('control-scripts.run');

        Route::get('/access-reviews', [AuditGovernanceController::class, 'accessReviews'])->name('access-reviews');
        Route::get('/access-reviews/export', [AuditGovernanceController::class, 'exportAccessReviews'])->name('access-reviews.export');
        Route::patch('/access-reviews/{reviewId}/decision', [AuditGovernanceController::class, 'updateAccessDecision'])
            ->middleware('role:admin,auditor')
            ->name('access-reviews.decision');

        Route::get('/people-rewards', [OperationalPerformanceController::class, 'people'])->name('people-rewards');

        Route::get('/data-governance', [AuditGovernanceController::class, 'dataGovernance'])->name('data-governance');
        Route::get('/data-governance/export', [AuditGovernanceController::class, 'exportDataGovernance'])->name('data-governance.export');
        Route::patch('/data-governance/{assetId}/attest', [AuditGovernanceController::class, 'attestGovernanceAsset'])
            ->middleware('role:admin,auditor')
            ->name('data-governance.attest');

        // Platform utilities & admin routes (accessible via User Profile & floating AI drawer)
        Route::get('/planning', [AuditPlanningController::class, 'index'])->name('planning');
        Route::get('/planning/export', [AuditPlanningController::class, 'export'])->name('planning.export');
        Route::middleware('role:admin,auditor')->group(function (): void {
            Route::post('/planning', [AuditPlanningController::class, 'store'])->name('planning.store');
            Route::patch('/planning/{plan}', [AuditPlanningController::class, 'update'])->name('planning.update');
            Route::delete('/planning/{plan}', [AuditPlanningController::class, 'destroy'])->name('planning.destroy');
        });

        Route::get('/ai-assistant', [GeminiAiController::class, 'index'])->name('ai');
        Route::post('/ai-assistant/query', [GeminiAiController::class, 'query'])->name('ai.query');
        Route::get('/ai-assistant/export/{token}', [GeminiAiController::class, 'export'])->name('ai.export');

        Route::get('/scheduled-reports', [ScheduledReportController::class, 'index'])->name('reports');
        Route::middleware('role:admin,auditor')->group(function (): void {
            Route::post('/scheduled-reports', [ScheduledReportController::class, 'store'])->name('reports.store');
            Route::patch('/scheduled-reports/{report}/toggle', [ScheduledReportController::class, 'toggle'])->name('reports.toggle');
            Route::post('/scheduled-reports/{report}/run-now', [ScheduledReportController::class, 'runNow'])->name('reports.run-now');
            Route::delete('/scheduled-reports/{report}', [ScheduledReportController::class, 'destroy'])->name('reports.destroy');
        });

        Route::middleware('role:admin')->group(function (): void {
            Route::get('/users', [UserManagementController::class, 'index'])->name('users');
            Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');
            Route::patch('/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
        });
    });
});
