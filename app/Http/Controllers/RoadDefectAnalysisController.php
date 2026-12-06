<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RoadDefectAnalysisController extends Controller
{
    public function analyze(Request $request)
    {
        $validated = $request->validate([
            'proof_photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);

        $photo = $request->file('proof_photo');
        $url = rtrim(config('services.road_defect_ai.url'), '/').'/analyze';

        try {
            $response = Http::connectTimeout(5)
                // Leave time for Laravel to respond before the web gateway times out.
                ->timeout(max(1, min(25, (int) config('services.road_defect_ai.timeout'))))
                ->acceptJson()
                ->attach(
                    'file',
                    file_get_contents($photo->getRealPath()),
                    $photo->getClientOriginalName(),
                    ['Content-Type' => $photo->getMimeType()]
                )
                ->post($url, [
                    'location' => $validated['location'] ?? '',
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Road-defect AI connection failed.', ['error' => $exception->getMessage()]);
            return response()->json([
                'message' => 'AI analysis is temporarily unavailable or took too long. You can still enter a description, choose a severity, and submit your report.',
            ], 503);
        }

        if ($response->failed()) {
            return response()->json([
                'message' => $response->json('detail') ?: 'Road-defect analysis failed.',
            ], $response->status() >= 500 ? 503 : $response->status());
        }

        $analysis = $response->json();
        if (!is_array($analysis)) {
            return response()->json(['message' => 'Road-defect analysis returned an invalid response.'], 503);
        }

        // Keep the authoritative result server-side; the client only gets a
        // reference to it, so AI fields on a report cannot be forged.
        $analysisId = (string) Str::uuid();
        Cache::put(self::cacheKey($analysisId), [
            'user_id' => $request->user()->id,
            'photo_hash' => hash_file('sha256', $photo->getRealPath()),
            'analysis' => $analysis,
        ], now()->addHours(self::CACHE_HOURS));

        $analysis['analysis_id'] = $analysisId;

        return response()->json($analysis);
    }

    /**
     * Retrieve (and consume) a stored analysis for the given user and photo.
     * Returns the report attributes to persist, or null when the reference is
     * unknown, expired, belongs to someone else, or was made for another photo.
     */
    public static function claim(?string $analysisId, int $userId, ?UploadedFile $photo): ?array
    {
        if (!$analysisId || !$photo || !Str::isUuid($analysisId)) {
            return null;
        }

        $stored = Cache::get(self::cacheKey($analysisId));
        if (!is_array($stored)
            || ($stored['user_id'] ?? null) !== $userId
            || !hash_equals((string) ($stored['photo_hash'] ?? ''), hash_file('sha256', $photo->getRealPath()))) {
            return null;
        }

        Cache::forget(self::cacheKey($analysisId));
        $analysis = $stored['analysis'];
        $confidence = $analysis['confidence'] ?? null;

        return [
            'ai_defect_class' => self::text($analysis['primary_class_code'] ?? null, 40),
            'ai_defect_type' => self::text($analysis['primary_defect_type'] ?? null, 120),
            'ai_confidence' => is_numeric($confidence) ? max(0, min(1, (float) $confidence)) : null,
            'ai_detections' => is_array($analysis['detections'] ?? null) ? $analysis['detections'] : [],
            'ai_description' => self::text(data_get($analysis, 'recommendation.report_description')),
            'maintenance_recommendation' => self::text(implode("\n", array_filter(
                (array) data_get($analysis, 'recommendation.maintenance_actions', []),
                'is_string'
            ))),
            'ai_analysis_model' => self::text(implode(' + ', array_filter([
                $analysis['yolo_model'] ?? null,
                $analysis['ollama_model'] ?? null,
            ], 'is_string')), 255),
        ];
    }

    private const CACHE_HOURS = 2;

    private static function cacheKey(string $analysisId): string
    {
        return 'road-defect-analysis:'.$analysisId;
    }

    private static function text(mixed $value, ?int $max = null): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return $max ? Str::limit($value, $max, '') : $value;
    }
}

