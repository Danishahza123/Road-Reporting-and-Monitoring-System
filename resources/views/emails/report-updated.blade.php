<!DOCTYPE html>
<html lang="en">
<body>
    @if ($report->status === 'resolved')
        <h1>The road issue has been fixed</h1>
    @else
        <h1>Your road report has been updated</h1>
    @endif

    <p>Hello {{ $recipient->name }},</p>
    @if ($isReposter)
        <p>You confirmed this road issue was still a problem. An administrator has now marked it as fixed.</p>
    @else
        <p>An administrator updated your road report.</p>
    @endif

    <ul>
        <li><strong>Report:</strong> #{{ $report->id }}</li>
        <li><strong>Status:</strong> {{ ucfirst($report->status) }}</li>
        <li><strong>Location:</strong> {{ $report->location }}</li>
        @if ($report->resolved_at)
            <li><strong>Fixed on:</strong> {{ $report->resolved_at->format('j M Y') }}</li>
        @endif
    </ul>

    @if ($report->status === 'resolved' && $report->resolution_photo_url)
        <h2>Before and after</h2>
        <table role="presentation" cellpadding="0" cellspacing="0" style="border-collapse:collapse">
            <tr>
                @if ($report->proof_photo_url)
                    <td style="padding:0 8px 0 0;vertical-align:top">
                        <p style="margin:0 0 4px"><strong>Before</strong></p>
                        <img src="{{ $report->proof_photo_url }}" alt="Road defect as reported" width="260" style="max-width:100%;border-radius:8px">
                    </td>
                @endif
                <td style="vertical-align:top">
                    <p style="margin:0 0 4px"><strong>After</strong></p>
                    <img src="{{ $report->resolution_photo_url }}" alt="Road after repair" width="260" style="max-width:100%;border-radius:8px">
                </td>
            </tr>
        </table>
        @if ($report->resolution_note)
            <p><strong>What was done:</strong> {{ $report->resolution_note }}</p>
        @endif
    @endif

    <p>{{ $summary }}</p>
    <p>Thank you for helping improve road safety.</p>
</body>
</html>
