<?php

namespace Tests\Feature;

use App\Mail\ReportUpdated;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAndReportRulesTest extends TestCase
{
    use RefreshDatabase;

    private function report(User $owner, array $attributes = []): Report
    {
        return Report::create($attributes + [
            'user_id' => $owner->id,
            'location' => 'Jalan Test',
            'description' => 'Pothole',
            'severity' => 'high',
            'status' => 'new',
        ]);
    }

    /* #5 admin middleware */
    public function test_admin_routes_reject_regular_users(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $report = $this->report($user);
        Sanctum::actingAs($user);

        $this->getJson('/api/users')->assertForbidden()->assertJsonPath('message', 'Unauthorized');
        $this->patchJson("/api/users/{$user->id}", ['name' => 'X', 'email' => $user->email, 'role' => 'admin'])->assertForbidden();
        $this->getJson('/api/reports')->assertForbidden();
        $this->deleteJson("/api/reports/{$report->id}")->assertForbidden();
        $this->assertSame('user', $user->fresh()->role);
        $this->assertModelExists($report);
    }

    public function test_users_cannot_edit_someone_elses_report(): void
    {
        $report = $this->report(User::factory()->create());
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));

        $this->patchJson("/api/reports/{$report->id}", ['description' => 'Hijacked'])->assertForbidden();
    }

    /* #5 admin safeguards */
    public function test_admin_cannot_demote_themselves(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        $this->patchJson("/api/users/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'role' => 'user'])
            ->assertStatus(422);
        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_admin_can_demote_another_admin_but_one_always_remains(): void
    {
        $other = User::factory()->create(['role' => 'admin']);
        $actor = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($actor);

        $this->patchJson("/api/users/{$other->id}", ['name' => 'A', 'email' => $other->email, 'role' => 'user'])
            ->assertOk();
        $this->assertSame('user', $other->fresh()->role);

        // The remaining admin cannot remove their own role, so the site always keeps one.
        $this->patchJson("/api/users/{$actor->id}", ['name' => 'B', 'email' => $actor->email, 'role' => 'user'])
            ->assertStatus(422);
        $this->assertSame(1, User::where('role', 'admin')->count());
    }

    /* #6 closed reports */
    public function test_owner_cannot_edit_closed_report_but_admin_can(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $report = $this->report($owner, ['status' => 'resolved']);

        Sanctum::actingAs($owner);
        $this->patchJson("/api/reports/{$report->id}", ['description' => 'Changed'])
            ->assertForbidden()
            ->assertJsonPath('message', 'This report is closed and can no longer be edited. Submit a new report if the issue has returned.');

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->patchJson("/api/reports/{$report->id}", ['description' => 'Admin note'])->assertOk();
    }

    /* #6 moving a report re-runs the duplicate check */
    public function test_moving_report_next_to_open_report_requires_confirmation(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $existing = $this->report(User::factory()->create(), ['latitude' => 3.1390000, 'longitude' => 101.6869000]);
        $mine = $this->report($owner, ['latitude' => 3.2000000, 'longitude' => 101.7000000]);
        Sanctum::actingAs($owner);

        // Editing other fields without moving is not blocked.
        $this->patchJson("/api/reports/{$mine->id}", ['description' => 'Deeper now', 'latitude' => '3.2000000', 'longitude' => '101.7000000'])
            ->assertOk();

        $move = ['latitude' => 3.1390500, 'longitude' => 101.6869500];
        $this->patchJson("/api/reports/{$mine->id}", $move)
            ->assertStatus(409)
            ->assertJsonPath('code', 'nearby_reports')
            ->assertJsonPath('data.0.id', $existing->id);
        $this->assertEquals(3.2, (float) $mine->fresh()->latitude);

        $this->patchJson("/api/reports/{$mine->id}", $move + ['distinct_issue' => true])->assertOk();
        $this->assertEquals(3.13905, (float) $mine->fresh()->latitude);
    }

    /* #9 the longitude bound must still find reports on the radius edge */
    public function test_nearby_uses_longitude_and_excludes_far_reports(): void
    {
        $user = User::factory()->create();
        // ~45 m east and ~200 m east at the same latitude.
        $near = $this->report(User::factory()->create(), ['latitude' => 3.1390000, 'longitude' => 101.6873050]);
        $this->report(User::factory()->create(), ['latitude' => 3.1390000, 'longitude' => 101.6887000]);
        Sanctum::actingAs($user);

        $this->getJson('/api/reports/nearby?latitude=3.139&longitude=101.6869')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $near->id);
    }

    /* #8 pagination and dashboard counts */
    public function test_admin_report_list_is_paginated_with_counts(): void
    {
        $owner = User::factory()->create();
        foreach (range(1, 30) as $i) {
            $this->report($owner, ['status' => $i <= 5 ? 'resolved' : 'new', 'severity' => $i <= 2 ? 'critical' : 'low']);
        }
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->getJson('/api/reports?per_page=25')->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.total', 30)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.counts.total', 30)
            ->assertJsonPath('meta.counts.resolved', 5)
            ->assertJsonPath('meta.counts.pending', 25)
            ->assertJsonPath('meta.counts.critical', 2);

        $this->getJson('/api/reports?per_page=25&page=2')->assertOk()->assertJsonCount(5, 'data');
        $this->getJson('/api/reports?per_page=500')->assertStatus(422);
    }

    public function test_user_list_is_paginated(): void
    {
        User::factory()->count(5)->create();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->getJson('/api/users?per_page=4')->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('meta.total', 6);
    }

    public function test_map_reports_truncation_metadata(): void
    {
        $user = User::factory()->create();
        $this->report($user, ['latitude' => 3.1, 'longitude' => 101.1]);
        Sanctum::actingAs($user);

        $this->getJson('/api/reports/map')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.truncated', false);
    }

    /* #10 owner email still sent, after the response */
    public function test_admin_update_emails_owner(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['role' => 'user']);
        $report = $this->report($owner);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->patchJson("/api/reports/{$report->id}", ['status' => 'approved'])->assertOk();

        Mail::assertSent(ReportUpdated::class, fn ($mail) => $mail->hasTo($owner->email));
    }
}
