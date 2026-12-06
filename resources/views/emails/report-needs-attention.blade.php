<!DOCTYPE html>
<html lang="en">
<body>
    <h1>A road report needs attention</h1>

    <p>Hello {{ $recipient->name }},</p>
    <p>
        {{ $repostsCount }} community members have confirmed that this issue is still present.
    </p>

    <ul>
        <li><strong>Report:</strong> #{{ $report->id }}</li>
        <li><strong>Location:</strong> {{ $report->location }}</li>
        <li><strong>Severity:</strong> {{ ucfirst($report->severity) }}</li>
        <li><strong>Status:</strong> {{ ucfirst($report->status) }}</li>
        <li><strong>Reported:</strong> {{ $report->created_at?->format('j M Y') }}</li>
    </ul>

    @if ($report->proof_photo_url)
        <p><img src="{{ $report->proof_photo_url }}" alt="Reported road defect" width="360" style="max-width:100%;border-radius:8px"></p>
    @endif

    <p><a href="{{ url('/dashboard') }}">Open the response console</a></p>
</body>
</html>
