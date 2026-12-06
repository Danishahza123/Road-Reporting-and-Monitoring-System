<?php

namespace Tests\Feature;

use App\Mail\ReportNeedsAttention;
use App\Mail\ReportUpdated;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ReportReposted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ResolutionProofAndAlertsTest extends TestCase
{
    use RefreshDatabase;

    private function report(User $owner, array $attributes = []): Report
    {
        return Report::create($attributes + [
            'user_id' => $owner->id,
            'location' => 'Jalan Test',
            'description' => 'Pothole',
            'severity' => 'high',
            'status' => 'approved',
        ]);
    }

    private function photo(): UploadedFile
    {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagejpeg($image);

        return UploadedFile::fake()->createWithContent('after.jpg', ob_get_clean());
    }

    /* ---------- Before / after proof ---------- */

    public function test_resolving_requires_an_after_photo(): void
    {
        $report = $this->report(User::factory()->create());
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->patchJson("/api/reports/{$report->id}", ['status' => 'resolved'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('resolution_photo');
        $this->assertSame('approved', $report->fresh()->status);
    }

    public function test_admin_resolves_with_photo_and_note_and_everyone_is_emailed(): void
    {
        Storage::fake('public');
        Mail::fake();
        $owner = User::factory()->create();
        $reposter = User::factory()->create();
        $report = $this->report($owner);
        $report->reposts()->attach($reposter->id);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $response = $this->post("/api/reports/{$report->id}", [
            '_method' => 'PATCH',
            'status' => 'resolved',
            'resolution_note' => 'Filled and resurfaced.',
            'resolution_photo' => $this->photo(),
        ], ['Accept' => 'application/json'])->assertOk();

        $fresh = $report->fresh();
        $this->assertSame('resolved', $fresh->status);
        $this->assertSame('Filled and resurfaced.', $fresh->resolution_note);
        $this->assertNotNull($fresh->resolved_at);
        $this->assertStringStartsWith('report-resolutions/', $fresh->resolution_photo_path);
        Storage::disk('public')->assertExists($fresh->resolution_photo_path);
        $this->assertNotNull($response->json('data.resolution_photo_url'));

        Mail::assertSent(ReportUpdated::class, fn ($mail) => $mail->hasTo($owner->email) && !$mail->isReposter);
        Mail::assertSent(ReportUpdated::class, fn ($mail) => $mail->hasTo($reposter->email) && $mail->isReposter);
    }

    public function test_resolution_proof_is_visible_on_community_map_and_to_owner(): void
    {
        $owner = User::factory()->create();
        $this->report($owner, [
            'status' => 'resolved', 'latitude' => 3.1, 'longitude' => 101.1,
            'resolution_photo_path' => 'report-resolutions/x.jpg', 'resolution_note' => 'Patched', 'resolved_at' => now(),
        ]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/reports/map')->assertOk()
            ->assertJsonPath('data.0.resolution_note', 'Patched')
            ->assertJsonPath('data.0.resolution_photo_url', asset('storage/report-resolutions/x.jpg'));

        Sanctum::actingAs($owner);
        $this->getJson('/api/my-reports')->assertOk()->assertJsonPath('data.0.resolution_note', 'Patched');
    }

    public function test_owners_cannot_set_resolution_fields(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $report = $this->report($owner);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/reports/{$report->id}", ['description' => 'Still there', 'resolution_note' => 'Fake fix'])->assertOk();
        $this->assertNull($report->fresh()->resolution_note);
    }

    public function test_reopening_clears_resolved_date(): void
    {
        $report = $this->report(User::factory()->create(), [
            'status' => 'resolved', 'resolution_photo_path' => 'report-resolutions/x.jpg', 'resolved_at' => now(),
        ]);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->patchJson("/api/reports/{$report->id}", ['status' => 'pending'])->assertOk();
        $this->assertNull($report->fresh()->resolved_at);
    }

    /* ---------- Repost alerts ---------- */

    public function test_repost_creates_one_updating_alert_per_report_for_admins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $report = $this->report(User::factory()->create());

        foreach (range(1, 2) as $i) {
            Sanctum::actingAs(User::factory()->create());
            $this->postJson("/api/reports/{$report->id}/reposts")->assertOk();
        }

        $this->assertSame(1, $admin->notifications()->count());
        $alert = $admin->notifications()->first();
        $this->assertSame(ReportReposted::class, $alert->type);
        $this->assertSame(2, $alert->data['reposts_count']);
        $this->assertFalse($alert->data['priority']);

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/notifications')->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.report_id', $report->id);
    }

    public function test_repeat_click_or_undo_does_not_alert_again(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $report = $this->report(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/reports/{$report->id}/reposts")->assertOk();
        $admin->unreadNotifications->markAsRead();
        $this->postJson("/api/reports/{$report->id}/reposts")->assertOk();
        $this->deleteJson("/api/reports/{$report->id}/reposts")->assertOk();

        $this->assertSame(0, $admin->unreadNotifications()->count());
    }

    public function test_third_repost_is_priority_and_emails_admins(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $report = $this->report(User::factory()->create());

        foreach (range(1, 3) as $i) {
            Sanctum::actingAs(User::factory()->create());
            $this->postJson("/api/reports/{$report->id}/reposts")->assertOk();
        }

        $this->assertTrue($admin->notifications()->first()->data['priority']);
        Mail::assertSent(ReportNeedsAttention::class, fn ($mail) => $mail->hasTo($admin->email) && $mail->repostsCount === 3);
        Mail::assertSent(ReportNeedsAttention::class, 1);
    }

    public function test_admin_can_mark_alerts_read_and_users_cannot_see_them(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $report = $this->report(User::factory()->create());
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/reports/{$report->id}/reposts")->assertOk();
        $this->getJson('/api/admin/notifications')->assertForbidden();

        Sanctum::actingAs($admin);
        $id = $this->getJson('/api/admin/notifications')->json('data.0.id');
        $this->postJson("/api/admin/notifications/{$id}/read")->assertOk();
        $this->getJson('/api/admin/notifications')->assertJsonPath('unread_count', 0)->assertJsonPath('data.0.read', true);

        $this->postJson('/api/admin/notifications/read-all')->assertOk();
    }
}
