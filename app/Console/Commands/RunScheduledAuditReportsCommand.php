<?php

namespace App\Console\Commands;

use App\Models\ScheduledAuditReport;
use App\Services\ScheduledReportService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class RunScheduledAuditReportsCommand extends Command
{
    protected $signature = 'audit:run-scheduled-reports
        {--force : Dispatch all active scheduled reports regardless of current hour/day}';

    protected $description = 'Execute due BigQuery scheduled audit reports and email CSV digests to configured recipients.';

    public function handle(ScheduledReportService $reportService): int
    {
        $force = (bool) $this->option('force');
        $now = CarbonImmutable::now('UTC');
        $currentHour = $now->format('H');
        $currentDay = $now->format('l');

        $reports = ScheduledAuditReport::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $sentCount = 0;

        foreach ($reports as $report) {
            $dueHour = substr((string) $report->schedule_time, 0, 2);
            $alreadyRanToday = $report->last_run_at !== null && $report->last_run_at->isSameDay($now);

            $isDue = $force || (! $alreadyRanToday && $dueHour === $currentHour && (
                $report->frequency === 'daily'
                || ($report->frequency === 'weekly' && strcasecmp((string) $report->day_of_week, $currentDay) === 0)
            ));

            if (! $isDue) {
                continue;
            }

            $result = $reportService->executeAndSend($report);
            if ($result['sent']) {
                $sentCount++;
                $this->info("Dispatched [{$report->name}] ({$result['row_count']} rows -> {$result['recipients_count']} recipients).");
            }
        }

        $this->info("Scheduled reports run complete. Dispatched: {$sentCount}");

        return self::SUCCESS;
    }
}
