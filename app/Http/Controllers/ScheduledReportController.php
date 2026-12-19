<?php

namespace App\Http\Controllers;

use App\Models\ScheduledAuditReport;
use App\Services\AuditTrailService;
use App\Services\BigQueryService;
use App\Services\ScheduledReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ScheduledReportController extends Controller
{
    public const DAYS_OF_WEEK = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public function __construct(
        private readonly BigQueryService $bigQuery,
        private readonly ScheduledReportService $reportService,
        private readonly AuditTrailService $auditTrail,
    ) {}

    public function index(): View
    {
        $reports = ScheduledAuditReport::query()
            ->with('creator')
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return view('audit.reports.index', [
            'reports' => $reports,
            'schemaCatalog' => $this->bigQuery->schemaCatalog(),
            'daysOfWeek' => self::DAYS_OF_WEEK,
            'currencies' => array_keys(config('audit.currencies', ['USD' => []])),
            'mailerDriver' => (string) config('mail.default', 'log'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validViews = array_keys($this->bigQuery->schemaCatalog());
        $validCurrencies = array_keys(config('audit.currencies', ['USD' => []]));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'target_view' => ['required', 'string', Rule::in($validViews)],
            'frequency' => ['required', 'string', Rule::in(['daily', 'weekly'])],
            'schedule_time' => ['required', 'regex:/^\d{2}:\d{2}$/'],
            'day_of_week' => ['nullable', 'string', Rule::in(self::DAYS_OF_WEEK)],
            'recipients_raw' => ['required', 'string', 'max:2000'],
            'currency' => ['required', 'string', Rule::in($validCurrencies)],
            'mask_pii' => ['sometimes', 'boolean'],
        ]);

        $recipients = $this->parseRecipients($validated['recipients_raw']);

        $report = ScheduledAuditReport::create([
            'name' => $validated['name'],
            'target_view' => $validated['target_view'],
            'frequency' => $validated['frequency'],
            'schedule_time' => $validated['schedule_time'],
            'day_of_week' => $validated['frequency'] === 'weekly' ? ($validated['day_of_week'] ?: 'Monday') : null,
            'recipients' => $recipients,
            'currency' => $validated['currency'],
            'mask_pii' => $request->boolean('mask_pii', true),
            'is_active' => true,
            'created_by' => $request->user()?->id,
        ]);

        $this->auditTrail->record('GOVERNANCE', 'Scheduled Report Created', $report->target_view, null, [
            'summary' => "Created {$report->frequency} scheduled report '{$report->name}' for ".count($recipients).' recipient(s)',
            'report_id' => $report->id,
        ], $request->user(), $request);

        return redirect()->route('audit.reports')->with('status', "Scheduled report '{$report->name}' created.");
    }

    public function toggle(Request $request, ScheduledAuditReport $report): RedirectResponse
    {
        $report->forceFill(['is_active' => ! $report->is_active])->save();
        $state = $report->is_active ? 'activated' : 'paused';

        $this->auditTrail->record('GOVERNANCE', 'Scheduled Report '.ucfirst($state), $report->target_view, null, [
            'summary' => "Scheduled report '{$report->name}' {$state}",
            'report_id' => $report->id,
        ], $request->user(), $request);

        return redirect()->route('audit.reports')->with('status', "Scheduled report '{$report->name}' {$state}.");
    }

    public function runNow(Request $request, ScheduledAuditReport $report): RedirectResponse
    {
        $result = $this->reportService->executeAndSend($report, $request->user(), $request);

        return redirect()->route('audit.reports')->with(
            'status',
            "Report '{$report->name}' executed ({$result['row_count']} rows from {$result['source']}) and sent to {$result['recipients_count']} recipient(s).",
        );
    }

    public function destroy(Request $request, ScheduledAuditReport $report): RedirectResponse
    {
        $name = $report->name;
        $view = $report->target_view;
        $report->delete();

        $this->auditTrail->record('GOVERNANCE', 'Scheduled Report Deleted', $view, null, [
            'summary' => "Deleted scheduled report '{$name}'",
        ], $request->user(), $request);

        return redirect()->route('audit.reports')->with('status', "Scheduled report '{$name}' deleted.");
    }

    /**
     * @return array<int, string>
     */
    private function parseRecipients(string $raw): array
    {
        $tokens = preg_split('/[\s,;]+/', trim($raw)) ?: [];
        $emails = [];

        foreach ($tokens as $token) {
            $clean = trim($token);
            if ($clean === '') {
                continue;
            }
            if (! filter_var($clean, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    'recipients_raw' => "Invalid recipient email address: {$clean}",
                ]);
            }
            $emails[] = strtolower($clean);
        }

        $unique = array_values(array_unique($emails));

        if ($unique === []) {
            throw ValidationException::withMessages([
                'recipients_raw' => 'Provide at least one valid recipient email address.',
            ]);
        }

        return $unique;
    }
}
