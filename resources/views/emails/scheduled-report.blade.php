<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $report->name }}</title>
</head>
<body style="margin:0;padding:24px;background-color:#F7F7F7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F172A;">
    <div style="max-width:680px;margin:0 auto;background:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #E2E8F0;">
        <div style="background:#221D1B;color:#FFFFFF;padding:24px 28px;">
            <div style="font-size:12px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:#F8BBB5;">
                RedHotDealz Continuous Audit
            </div>
            <h1 style="margin:6px 0 0;font-size:20px;font-weight:700;color:#FFFFFF;">
                {{ $report->name }}
            </h1>
        </div>

        <div style="padding:24px 28px;">
            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#334155;">
                Your scheduled continuous audit extract from <strong>{{ $report->target_view }}</strong> is attached as a CSV file.
            </p>

            <table style="width:100%;border-collapse:collapse;margin-bottom:20px;font-size:13px;">
                <tr>
                    <td style="padding:8px 12px;background:#F8FAFC;border:1px solid #E2E8F0;font-weight:600;color:#475569;">BigQuery Source</td>
                    <td style="padding:8px 12px;border:1px solid #E2E8F0;font-family:monospace;">{{ $report->target_view }} ({{ strtoupper($dataSource) }})</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px;background:#F8FAFC;border:1px solid #E2E8F0;font-weight:600;color:#475569;">Rows Included</td>
                    <td style="padding:8px 12px;border:1px solid #E2E8F0;">{{ number_format($rowCount) }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px;background:#F8FAFC;border:1px solid #E2E8F0;font-weight:600;color:#475569;">Currency / PII</td>
                    <td style="padding:8px 12px;border:1px solid #E2E8F0;">{{ $report->currency }} / {{ $report->mask_pii ? 'PII Masked' : 'Unmasked' }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px;background:#F8FAFC;border:1px solid #E2E8F0;font-weight:600;color:#475569;">Schedule</td>
                    <td style="padding:8px 12px;border:1px solid #E2E8F0;">{{ $report->scheduleSummary() }}</td>
                </tr>
            </table>

            @if ($previewRows !== [] && $columns !== [])
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#64748B;margin-bottom:8px;">
                    Top Records Preview
                </div>
                <table style="width:100%;border-collapse:collapse;font-size:11px;">
                    <thead>
                        <tr style="background:#B92622;color:#FFFFFF;">
                            @foreach ($columns as $col)
                                <th style="padding:7px 8px;text-align:left;font-weight:600;">{{ $col }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($previewRows as $row)
                            <tr>
                                @foreach ($columns as $col)
                                    <td style="padding:6px 8px;border-bottom:1px solid #E2E8F0;color:#1E293B;">{{ $row[$col] ?? '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <p style="margin:20px 0 0;font-size:12px;color:#64748B;">
                Generated automatically by RedHotDealz Continuous Audit Platform. Delivery recorded in the Tamper-Evident Audit Trail.
            </p>
        </div>
    </div>
</body>
</html>
