<?php

namespace App\Support;

use App\Mail\ReportNeedsAttention;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ReportReposted;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AdminAlerts
{
    /* From this many reposts a report is flagged as priority. */
    public const PRIORITY_THRESHOLD = 3;

    /* Reaching one of these counts also emails every admin (the "nudge"). */
    public const EMAIL_MILESTONES = [3, 5, 10, 20, 50];

    public static function reportReposted(Report $report, int $repostsCount): void
    {
        $admins = User::where('role', 'admin')->get();
        if ($admins->isEmpty()) {
            return;
        }

        $priority = $repostsCount >= self::PRIORITY_THRESHOLD;

        foreach ($admins as $admin) {
            // Keep one entry per report: replace the older alert so the bell
            // shows "now has N reposts" instead of N separate alerts.
            $admin->notifications()
                ->where('type', ReportReposted::class)
                ->where('data->report_id', $report->id)
                ->delete();

            $admin->notify(new ReportReposted($report, $repostsCount, $priority));
        }

        if (in_array($repostsCount, self::EMAIL_MILESTONES, true)) {
            // Sent after the response so the user who reposted is not kept waiting.
            app()->terminating(function () use ($admins, $report, $repostsCount) {
                foreach ($admins->filter(fn ($admin) => $admin->email) as $admin) {
                    try {
                        Mail::to($admin->email)->send(new ReportNeedsAttention($report, $admin, $repostsCount));
                    } catch (\Throwable $exception) {
                        Log::warning('Repost milestone email could not be sent.', [
                            'report_id' => $report->id,
                            'admin_id' => $admin->id,
                            'error' => $exception->getMessage(),
                        ]);
                    }
                }
            });
        }
    }
}
