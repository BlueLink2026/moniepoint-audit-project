<?php

namespace App\Services;

use App\Mail\ScheduledAuditReportMail;
use App\Models\ScheduledAuditReport;
use App\Models\User;
use App\Support\CurrencyConverter;
use App\Support\PiiMasker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class ScheduledReportService
{
    private const PII_ID_COLUMNS = ['customer_id', 'employee_id', 'preparer_id', 'approver_id'];

    private const PII_EMAIL_COLUMNS = ['customer_email', 'employee_email', 'email'];

    private const PII_NAME_COLUMNS = ['employee_name', 'preparer_name', 'approver_name'];

    public function __construct(
        private readonly BigQueryService $bigQuery,
        private readonly CurrencyConverter $currency,
        private readonly PiiMasker $piiMasker,
        private readonly AuditTrailService $auditTrail,
    ) {}

    /**
     * Query the target BigQuery view, apply PII masking + currency conversion, and send via Laravel Mail.
     *
     * @return array{sent: bool, row_count: int, recipients_count: int, source: string, status: string}
     */
    public function executeAndSend(ScheduledAuditReport $report, ?User $actor = null, ?Request $request = null): array
    {
        $recipients = array_values(array_filter((array) $report->recipients));
        if ($recipients === []) {
            $report->forceFill([
                'last_run_at' => now(),
                'last_run_status' => 'Skipped: No Recipients',
                'last_row_count' => 0,
            ])->save();

            return [
                'sent' => false,
                'row_count' => 0,
                'recipients_count' => 0,
                'source' => 'none',
                'status' => 'Skipped: No Recipients',
            ];
        }

        $result = $this->bigQuery->fetchTable($report->target_view, [], 250);
        $rawRows = $result['rows'];
        $shouldMask = (bool) $report->mask_pii || ($actor !== null && ! $actor->canTogglePiiMasking());
        $targetCurrency = $report->currency ?: 'USD';

        $formattedRows = array_map(function (array $row) use ($shouldMask, $targetCurrency): array {
            $out = [];
            foreach ($row as $col => $val) {
                $lower = strtolower((string) $col);

                if ($val === null) {
                    $out[$col] = '';
                } elseif (in_array($lower, self::PII_ID_COLUMNS, true)) {
                    $out[$col] = $this->piiMasker->maskIdentifier((string) $val, $shouldMask);
                } elseif (in_array($lower, self::PII_EMAIL_COLUMNS, true)) {
                    $out[$col] = $this->piiMasker->maskEmail((string) $val, $shouldMask);
                } elseif (in_array($lower, self::PII_NAME_COLUMNS, true)) {
                    $out[$col] = $this->piiMasker->maskName((string) $val, $shouldMask);
                } elseif (str_ends_with($lower, '_usd') && is_numeric($val)) {
                    $convertedCol = preg_replace('/_usd$/i', '_'.strtolower($targetCurrency), (string) $col) ?? $col;
                    $out[$convertedCol] = $this->currency->fromUsd((float) $val, $targetCurrency);
                } elseif (is_bool($val)) {
                    $out[$col] = $val ? 'YES' : 'NO';
                } else {
                    $out[$col] = $val;
                }
            }

            return $out;
        }, $rawRows);

        $columns = $formattedRows !== [] ? array_keys($formattedRows[0]) : [];
        $csv = $this->toCsv($columns, $formattedRows);
        $slug = Str::slug($report->name, '_');
        $filename = "redhotdealz_{$slug}_".now()->format('Y-m-d_His').'.csv';

        try {
            Mail::to($recipients)->send(new ScheduledAuditReportMail(
                report: $report,
                csvContent: $csv,
                csvFilename: $filename,
                rowCount: count($formattedRows),
                dataSource: $result['source'],
                columns: array_slice($columns, 0, 6),
                previewRows: array_slice($formattedRows, 0, 10),
            ));

            $statusLabel = 'Sent ('.count($recipients).' recipients)';

            $report->forceFill([
                'last_run_at' => now(),
                'last_run_status' => $statusLabel,
                'last_row_count' => count($formattedRows),
            ])->save();

            $this->auditTrail->record('EXPORT', 'Scheduled Report Dispatched', $report->target_view, null, [
                'summary' => "Dispatched scheduled report '{$report->name}' ({$report->target_view}) to ".count($recipients).' recipient(s)',
                'report_id' => $report->id,
                'recipients_count' => count($recipients),
                'row_count' => count($formattedRows),
                'mask_pii' => $shouldMask,
                'currency' => $targetCurrency,
            ], $actor, $request);

            return [
                'sent' => true,
                'row_count' => count($formattedRows),
                'recipients_count' => count($recipients),
                'source' => $result['source'],
                'status' => $statusLabel,
            ];
        } catch (Throwable $e) {
            $failStatus = 'Failed: '.Str::limit($e->getMessage(), 48);

            $report->forceFill([
                'last_run_at' => now(),
                'last_run_status' => $failStatus,
            ])->save();

            throw $e;
        }
    }

    /**
     * @param  array<int, string>  $columns
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function toCsv(array $columns, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        if ($columns !== []) {
            fputcsv($handle, $columns);
        }

        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $col) {
                $line[] = $row[$col] ?? '';
            }
            fputcsv($handle, $line);
        }

        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        return $contents === false ? '' : $contents;
    }
}
