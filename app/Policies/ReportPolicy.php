<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ReportPolicy
{
    public const CLOSED_STATUSES = ['resolved', 'rejected'];

    public function update(User $user, Report $report): Response
    {
        if ($user->role === 'admin') {
            return Response::allow();
        }

        if ($report->user_id !== $user->id) {
            return Response::deny('Unauthorized');
        }

        if (in_array($report->status, self::CLOSED_STATUSES, true)) {
            return Response::deny('This report is closed and can no longer be edited. Submit a new report if the issue has returned.');
        }

        return Response::allow();
    }
}
