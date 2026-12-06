<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoadDefectAnalysisTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_connection_timeout_does_not_prevent_manual_reporting(): void
    {
        Sanctum::actingAs(User::factory()->create());
        config(['services.road_defect_ai.timeout' => 180]);
        Http::fake(function ($request, $options) {
            $this->assertSame(25, $options['timeout']);
            throw new \Illuminate\Http\Client\ConnectionException('Timed out');
        });
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

        $this->post('/api/road-defects/analyze', [
            'proof_photo' => UploadedFile::fake()->createWithContent('road.png', $png),
        ], ['Accept' => 'application/json'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'AI analysis is temporarily unavailable or took too long. You can still enter a description, choose a severity, and submit your report.');

        $this->postJson('/api/reports', [
            'location' => 'Jalan Test',
            'description' => 'Pothole reported manually after AI timeout.',
            'severity' => 'high',
        ])->assertOk();

        $this->assertDatabaseHas('reports', ['description' => 'Pothole reported manually after AI timeout.']);
    }

    public function test_authenticated_user_can_request_road_defect_analysis(): void
    {
        Sanctum::actingAs(User::factory()->create());
        Http::fake([
            'http://127.0.0.1:8100/analyze' => Http::response([
                'detected' => true,
                'primary_class_code' => 'D40',
                'primary_defect_type' => 'Pothole',
                'confidence' => 0.91,
                'suggested_severity' => 'critical',
                'detections' => [],
                'recommendation' => [
                    'report_description' => 'A likely pothole was detected in the carriageway.',
                    'maintenance_priority' => 'immediate',
                    'maintenance_actions' => ['Inspect and apply a permanent full-depth patch.'],
                    'safety_actions' => ['Install temporary warning signs.'],
                    'rationale' => 'The detected pothole may present an immediate traffic hazard.',
                ],
                'yolo_model' => 'road-defects-yolov8.pt',
                'ollama_model' => 'llama3.2:3b',
                'recommendation_source' => 'ollama',
                'warnings' => [],
            ]),
        ]);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $photo = UploadedFile::fake()->createWithContent('road.png', $png);

        $response = $this->post('/api/road-defects/analyze', [
            'proof_photo' => $photo,
            'location' => 'Jalan Test',
        ], ['Accept' => 'application/json']);

        $response
            ->assertOk()
            ->assertJsonPath('primary_class_code', 'D40')
            ->assertJsonPath('recommendation_source', 'ollama');
    }

    private function fakeAiService(): void
    {
        Http::fake([
            'http://127.0.0.1:8100/analyze' => Http::response([
                'detected' => true,
                'primary_class_code' => 'D40',
                'primary_defect_type' => 'Pothole',
                'confidence' => 0.91,
                'detections' => [['class_code' => 'D40', 'confidence' => 0.91]],
                'recommendation' => [
                    'report_description' => 'Likely pothole detected.',
                    'maintenance_actions' => ['Inspect depth.', 'Apply a permanent patch.'],
                ],
                'yolo_model' => 'road-defects-yolov8.pt',
                'ollama_model' => 'llama3.2:3b',
            ]),
        ]);
    }

    private function jpegContents(int $seed = 0): string
    {
        $image = imagecreatetruecolor(8, 8);
        imagefill($image, 0, 0, imagecolorallocate($image, 40 + $seed, 40, 40));
        ob_start();
        imagejpeg($image);
        return ob_get_clean();
    }

    private function analyze(string $contents): string
    {
        return $this->post('/api/road-defects/analyze', [
            'proof_photo' => UploadedFile::fake()->createWithContent('road.jpg', $contents),
        ], ['Accept' => 'application/json'])->assertOk()->json('analysis_id');
    }

    public function test_ai_analysis_is_persisted_with_a_report(): void
    {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create());
        $this->fakeAiService();
        $photo = $this->jpegContents();
        $analysisId = $this->analyze($photo);

        $response = $this->post('/api/reports', [
            'location' => 'Jalan Test',
            'description' => 'Likely pothole detected.',
            'severity' => 'high',
            'proof_photo' => UploadedFile::fake()->createWithContent('road.jpg', $photo),
            'ai_analysis_id' => $analysisId,
        ], ['Accept' => 'application/json']);

        $response->assertOk()->assertJsonPath('data.ai_defect_class', 'D40');
        $this->assertDatabaseHas('reports', [
            'ai_defect_class' => 'D40',
            'ai_defect_type' => 'Pothole',
            'maintenance_recommendation' => "Inspect depth.\nApply a permanent patch.",
            'ai_analysis_model' => 'road-defects-yolov8.pt + llama3.2:3b',
        ]);
    }

    public function test_client_supplied_ai_fields_are_ignored(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/reports', [
            'location' => 'Jalan Test',
            'description' => 'Forged AI result.',
            'severity' => 'high',
            'ai_defect_class' => 'D40',
            'ai_confidence' => 0.99,
            'ai_analysis_model' => 'fake',
        ])->assertOk()->assertJsonPath('data.ai_defect_class', null);

        $this->assertDatabaseHas('reports', ['description' => 'Forged AI result.', 'ai_defect_class' => null]);
    }

    public function test_analysis_cannot_be_reused_for_another_photo_or_user(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        $this->fakeAiService();
        $analysisId = $this->analyze($this->jpegContents());

        // Same user, different photo.
        $this->post('/api/reports', [
            'location' => 'Jalan Test', 'description' => 'Different photo.', 'severity' => 'low',
            'proof_photo' => UploadedFile::fake()->createWithContent('other.jpg', $this->jpegContents(100)),
            'ai_analysis_id' => $analysisId,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.ai_defect_class', null);

        // Different user, same photo.
        Sanctum::actingAs(User::factory()->create());
        $this->post('/api/reports', [
            'location' => 'Jalan Test', 'description' => 'Other user.', 'severity' => 'low',
            'proof_photo' => UploadedFile::fake()->createWithContent('road.jpg', $this->jpegContents()),
            'ai_analysis_id' => $analysisId,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.ai_defect_class', null);
    }

    public function test_proof_photo_metadata_is_stripped(): void
    {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create());

        // Inject an EXIF APP1 segment carrying a GPS marker right after SOI.
        $jpeg = $this->jpegContents();
        $payload = "Exif\0\0GPSLatitude=3.0738;GPSLongitude=101.5183";
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
        $withExif = substr($jpeg, 0, 2).$app1.substr($jpeg, 2);

        $path = $this->post('/api/reports', [
            'location' => 'Jalan Test', 'description' => 'Photo with GPS.', 'severity' => 'low',
            'proof_photo' => UploadedFile::fake()->createWithContent('road.jpg', $withExif),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.proof_photo_path');

        $stored = Storage::disk('public')->get($path);
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertStringNotContainsString('Exif', $stored);
        $this->assertStringNotContainsString('GPSLatitude', $stored);
    }
}

