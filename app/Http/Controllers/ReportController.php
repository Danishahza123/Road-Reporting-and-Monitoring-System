<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Report;
use App\Models\User;
use App\Mail\ReportUpdated;
use App\Policies\ReportPolicy;
use App\Support\ProofPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class ReportController extends Controller
{
    public const NEARBY_RADIUS_METERS = 50;
    public const MAP_LIMIT = 1000;

    /* Community map: deliberately excludes reporter identities and contact details. */
    public function map(Request $request)
    {
        $query = Report::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');
        $total = (clone $query)->count();

        // Newest reports first, capped so the payload cannot grow without bound.
        $reports = $query->select([
                'id', 'location', 'latitude', 'longitude', 'description',
                'severity', 'status', 'proof_photo_path', 'created_at', 'updated_at',
                'resolution_photo_path', 'resolution_note', 'resolved_at',
                'user_id',
            ])->withCommunityActivity($request->user()->id)->latest()->limit(self::MAP_LIMIT)->get();

        $reports->each(function ($report) use ($request) {
            $report->setAttribute('is_owner', $report->user_id === $request->user()->id);
            $report->makeHidden('user_id');
        });

        return response()->json([
            'success' => true,
            'data' => $reports,
            'meta' => ['total' => $total, 'limit' => self::MAP_LIMIT, 'truncated' => $total > self::MAP_LIMIT],
        ]);
    }

    public function nearby(Request $request)
    {
        $coordinates = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);
        return response()->json(['success' => true, 'radius_meters' => self::NEARBY_RADIUS_METERS,
            'data' => $this->nearbyReports((float) $coordinates['latitude'], (float) $coordinates['longitude'], $request->user()->id)]);
    }

    private function nearbyReports(float $latitude, float $longitude, int $userId, ?int $excludeId = null)
    {
        // Bounding box (slightly larger than the radius) lets the
        // (latitude, longitude) index narrow rows before the exact distance check.
        $latDelta = 0.00046;
        $lngDelta = $latDelta / max(cos(deg2rad($latitude)), 0.01);

        return Report::select(['id', 'user_id', 'location', 'description', 'status', 'severity', 'latitude', 'longitude', 'proof_photo_path'])
            ->whereNotIn('status', ReportPolicy::CLOSED_STATUSES)
            ->whereBetween('latitude', [$latitude - $latDelta, $latitude + $latDelta])
            ->whereBetween('longitude', [$longitude - $lngDelta, $longitude + $lngDelta])
            ->when($excludeId, fn ($query) => $query->whereKeyNot($excludeId))
            ->withCommunityActivity($userId)->get()->map(function ($report) use ($latitude, $longitude, $userId) {
                $a = sin(deg2rad((float) $report->latitude - $latitude) / 2) ** 2
                    + cos(deg2rad($latitude)) * cos(deg2rad((float) $report->latitude))
                    * sin(deg2rad((float) $report->longitude - $longitude) / 2) ** 2;
                $report->setAttribute('distance_meters', round(6371000 * 2 * asin(sqrt(min(1, $a))), 1));
                $report->setAttribute('is_owner', $report->user_id === $userId);
                return $report->makeHidden('user_id');
            })->filter(fn ($report) => $report->distance_meters <= self::NEARBY_RADIUS_METERS)
            ->sortBy('distance_meters')->take(5)->values();
    }

    private function nearbyConflict($nearby)
    {
        return response()->json([
            'message' => 'Open reports already exist within 50 metres. Confirm an existing issue or report a different defect.',
            'code' => 'nearby_reports',
            'data' => $nearby,
        ], 409);
    }

    /* CREATE */
    public function store(Request $request)
    {
        $request->validate([
            'location' => 'required|string|max:255',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'proof_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'description' => 'required|string',
            'severity' => 'required|string|in:low,medium,high,critical',
            // AI results are never taken from the client; only a reference to
            // an analysis this server ran on the same photo is accepted.
            'ai_analysis_id' => 'nullable|string|max:64',
            'distinct_issue' => 'sometimes|boolean',
        ]);

        if ($request->filled('latitude') && $request->filled('longitude') && !$request->boolean('distinct_issue')) {
            $nearby = $this->nearbyReports((float) $request->latitude, (float) $request->longitude, $request->user()->id);
            if ($nearby->isNotEmpty()) {
                return $this->nearbyConflict($nearby);
            }
        }

        $photo = $request->file('proof_photo');
        $aiAnalysis = RoadDefectAnalysisController::claim($request->input('ai_analysis_id'), $request->user()->id, $photo) ?? [];
        $proofPhotoPath = $photo ? $this->storeProofPhoto($photo) : null;

        $report = Report::create(array_merge([
            'user_id' => $request->user()->id,
            'location' => $request->location,
            'latitude' => $request->latitude,
            'longitude' => $request->longitude,
            'proof_photo_path' => $proofPhotoPath,
            'description' => $request->description,
            'severity' => $request->severity,
            'status' => 'new'
        ], $aiAnalysis));

        return response()->json([
            'success' => true,
            'message' => 'Report created',
            'data' => $report
        ]);
    }

    /* USER REPORTS */
    public function myReports(Request $request)
    {
        $reports = Report::where('user_id', $request->user()->id)
            ->withCommunityActivity($request->user()->id)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $reports
        ]);
    }

    /* ALL REPORTS (admin; route is behind the `admin` middleware) */
    public function index(Request $request)
    {
        $params = $request->validate([
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:100',
            'sort' => 'sometimes|string|in:latest,reposts',
        ]);

        $query = Report::with('user:id,name,phone')->withCommunityActivity($request->user()->id);
        if (($params['sort'] ?? 'latest') === 'reposts') {
            $query->orderByDesc('reposts_count');
        }
        $page = $query->latest()->paginate($params['per_page'] ?? 25);

        return response()->json([
            'success' => true,
            'data' => $page->items(),
            'meta' => $this->pageMeta($page) + ['counts' => $this->reportCounts()],
        ]);
    }

    /* Dashboard totals computed in SQL so the list itself can be paginated. */
    private function reportCounts(): array
    {
        $row = Report::query()->selectRaw(
            "COUNT(*) as total,
             SUM(CASE WHEN status IN ('new', 'pending') THEN 1 ELSE 0 END) as pending,
             SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved,
             SUM(CASE WHEN severity = 'critical' THEN 1 ELSE 0 END) as critical"
        )->first();

        return [
            'total' => (int) $row->total,
            'pending' => (int) $row->pending,
            'resolved' => (int) $row->resolved,
            'critical' => (int) $row->critical,
        ];
    }

    public static function pageMeta($page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }

    /* UPDATE */
    public function update(Request $request, $id)
    {
        $report = Report::findOrFail($id);
        $user = $request->user();
        $isAdmin = $user->role === 'admin';

        // Owner or admin; owners cannot edit resolved/rejected reports.
        $this->authorize('update', $report);

        $rules = [
            'location' => 'sometimes|required|string|max:255',
            'latitude' => 'sometimes|nullable|numeric|between:-90,90',
            'longitude' => 'sometimes|nullable|numeric|between:-180,180',
            'proof_photo' => 'sometimes|nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'description' => 'sometimes|required|string',
            'severity' => 'sometimes|required|string|in:low,medium,high,critical',
        ];

        if ($isAdmin) {
            $rules['status'] = 'sometimes|required|string|in:new,pending,approved,rejected,resolved';
            // "After" proof shown to the reporter next to their original photo.
            $rules['resolution_photo'] = 'sometimes|nullable|image|mimes:jpg,jpeg,png,webp|max:4096';
            $rules['resolution_note'] = 'sometimes|nullable|string|max:1000';
        }

        $validated = $request->validate($rules + ['distinct_issue' => 'sometimes|boolean']);
        unset($validated['distinct_issue']);

        if (!$isAdmin) {
            unset($validated['status']);
        }

        if (empty($validated)) {
            return response()->json([
                'success' => false,
                'message' => 'No editable fields were provided'
            ], 422);
        }

        // Moving a report must pass the same duplicate check as creating one.
        $report->fill(collect($validated)->except(['proof_photo', 'resolution_photo'])->all());
        $becomingResolved = $report->isDirty('status') && $report->status === 'resolved';

        // A report cannot be marked fixed without photographic proof of the repair.
        if ($becomingResolved && !$request->hasFile('resolution_photo') && !$report->resolution_photo_path) {
            throw ValidationException::withMessages([
                'resolution_photo' => 'Attach an "after" photo of the repair to mark this report resolved.',
            ]);
        }
        if (!$isAdmin && $report->isDirty(['latitude', 'longitude'])
            && $report->latitude !== null && $report->longitude !== null
            && !$request->boolean('distinct_issue')) {
            $nearby = $this->nearbyReports((float) $report->latitude, (float) $report->longitude, $user->id, $report->id);
            if ($nearby->isNotEmpty()) {
                return $this->nearbyConflict($nearby);
            }
        }

        if ($request->hasFile('proof_photo')) {
            $oldPath = $report->proof_photo_path;
            $report->proof_photo_path = $this->storeProofPhoto($request->file('proof_photo'));

            if ($oldPath) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        if ($isAdmin && $request->hasFile('resolution_photo')) {
            $oldPath = $report->resolution_photo_path;
            $report->resolution_photo_path = $this->storeProofPhoto($request->file('resolution_photo'), 'report-resolutions');

            if ($oldPath) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        if ($becomingResolved) {
            $report->resolved_at = now();
        } elseif ($report->isDirty('status') && $report->getOriginal('status') === 'resolved') {
            $report->resolved_at = null; // reopened
        }

        $changedFields = $isAdmin ? array_values(array_diff(array_keys($report->getDirty()), ['resolved_at'])) : [];
        $report->save();

        if ($isAdmin && $changedFields) {
            $this->notifyAfterResponse($report, $changedFields, $becomingResolved);
        }

        return response()->json([
            'success' => true,
            'message' => 'Updated',
            'data' => $report
        ]);
    }

    /*
     * Email is sent after the HTTP response has been delivered, so the admin
     * is not kept waiting on the mail server. No queue worker is required.
     */
    private function notifyAfterResponse(Report $report, array $changedFields, bool $resolved): void
    {
        $labels = [
            'status' => 'status',
            'location' => 'location',
            'description' => 'description',
            'severity' => 'severity',
            'latitude' => 'map coordinates',
            'longitude' => 'map coordinates',
            'proof_photo_path' => 'photo',
            'resolution_photo_path' => 'repair photo',
            'resolution_note' => 'repair note',
        ];
        $summary = 'Admin updated ' . implode(', ', array_unique(array_map(
            fn ($field) => $labels[$field] ?? $field,
            $changedFields
        ))) . '.';

        app()->terminating(function () use ($report, $summary, $resolved) {
            $recipients = User::whereKey($report->user_id)->get()
                ->map(fn ($user) => [$user, false]);

            // Everyone who confirmed the issue also sees the proof it was fixed.
            if ($resolved) {
                $recipients = $recipients->concat(
                    $report->reposts()->get()->map(fn ($user) => [$user, true])
                );
            }

            foreach ($recipients as [$recipient, $isReposter]) {
                if (!$recipient->email) {
                    continue;
                }

                try {
                    Mail::to($recipient->email)->send(new ReportUpdated($report, $recipient, $summary, $isReposter));
                } catch (\Throwable $exception) {
                    Log::warning('Report update email could not be sent.', [
                        'report_id' => $report->id,
                        'user_id' => $recipient->id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        });
    }

    /* Re-encode the upload so EXIF metadata (including GPS) is never published. */
    private function storeProofPhoto(UploadedFile $photo, string $directory = 'report-proofs'): string
    {
        try {
            return ProofPhoto::store($photo, $directory);
        } catch (\RuntimeException $exception) {
            Log::error('Proof photo could not be processed.', ['error' => $exception->getMessage()]);
            throw ValidationException::withMessages([
                'proof_photo' => 'The photo could not be processed. Please try a different JPG, PNG or WebP image.',
            ]);
        }
    }

    /* DELETE (admin; route is behind the `admin` middleware) */
    public function destroy(Request $request, $id)
    {
        $report = Report::findOrFail($id);

        Storage::disk('public')->delete(array_filter([
            $report->proof_photo_path,
            $report->resolution_photo_path,
        ]));

        $report->delete();

        return response()->json([
            'success' => true,
            'message' => 'Deleted'
        ]);
    }
}
