<?php

namespace App\Mail;

use App\Models\ScheduledAuditReport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ScheduledAuditReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, string>  $columns
     * @param  array<int, array<string, mixed>>  $previewRows
     */
    public function __construct(
        public readonly ScheduledAuditReport $report,
        public readonly string $csvContent,
        public readonly string $csvFilename,
        public readonly int $rowCount,
        public readonly string $dataSource,
        public readonly array $columns,
        public readonly array $previewRows,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[RedHotDealz Continuous Audit] {$this->report->name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.scheduled-report',
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn (): string => $this->csvContent, $this->csvFilename)
                ->withMime('text/csv'),
        ];
    }
}
