<?php

namespace App\Notifications;

use App\Models\Report;
use Illuminate\Notifications\Notification;

/* In-app alert for admins; one per report, replaced as reposts accumulate. */
class ReportReposted extends Notification
{
    public function __construct(
        public Report $report,
        public int $repostsCount,
        public bool $priority,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'report_id' => $this->report->id,
            'location' => $this->report->location,
            'severity' => $this->report->severity,
            'status' => $this->report->status,
            'reposts_count' => $this->repostsCount,
            'priority' => $this->priority,
            'message' => $this->priority
                ? "Report #{$this->report->id} needs attention: {$this->repostsCount} people confirmed it is still a problem."
                : "Report #{$this->report->id} was confirmed by another user ({$this->repostsCount} repost".($this->repostsCount === 1 ? '' : 's').').',
        ];
    }
}
