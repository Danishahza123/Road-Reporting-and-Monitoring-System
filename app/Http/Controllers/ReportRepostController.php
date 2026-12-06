<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Support\AdminAlerts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportRepostController extends Controller
{
    public function store(Request $request, int $id)
    {
        [$report, $inserted] = DB::transaction(function () use ($request, $id) {
            $report = Report::lockForUpdate()->findOrFail($id);
            abort_if($report->user_id === $request->user()->id, 422, 'You already reported this issue.');
            abort_if(in_array($report->status, ['resolved', 'rejected']), 422, 'This report is closed. Submit a new report if the issue has returned.');
            // Unique report/user key makes repeated requests idempotent.
            $inserted = DB::table('report_reposts')->insertOrIgnore([
                'report_id' => $report->id, 'user_id' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return [$report, $inserted > 0];
        });

        $response = $this->activity($report, $request);

        // Only a genuinely new repost alerts admins (not a repeated click).
        if ($inserted) {
            AdminAlerts::reportReposted($report, (int) $response->getData(true)['data']['reposts_count']);
        }

        return $response;
    }

    public function destroy(Request $request, int $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $report = Report::lockForUpdate()->findOrFail($id);
            $report->reposts()->detach($request->user()->id);
            return $this->activity($report, $request);
        });
    }

    private function activity(Report $report, Request $request)
    {
        $activity = Report::whereKey($report->id)->withCommunityActivity($request->user()->id)->first();
        return response()->json(['success' => true, 'data' => [
            'id' => $report->id, 'reposts_count' => $activity->reposts_count,
            'has_reposted' => $activity->has_reposted, 'last_reposted_at' => $activity->last_reposted_at,
        ]]);
    }
}
