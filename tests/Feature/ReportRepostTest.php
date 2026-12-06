<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportRepostTest extends TestCase
{
    use RefreshDatabase;

    private function report(array $fields = []): Report
    {
        return Report::create(array_merge([
            'user_id' => User::factory()->create()->id, 'location' => 'Jalan Test',
            'description' => 'Pothole by the crossing', 'latitude' => 3.139,
            'longitude' => 101.6869, 'severity' => 'high', 'status' => 'new',
        ], $fields));
    }

    public function test_authentication_is_required(): void
    {
        $this->postJson('/api/reports/1/reposts')->assertUnauthorized();
        $this->deleteJson('/api/reports/1/reposts')->assertUnauthorized();
        $this->getJson('/api/reports/nearby?latitude=3&longitude=101')->assertUnauthorized();
    }

    public function test_reposts_are_unique_per_person_and_can_be_undone(): void
    {
        $report = $this->report();
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        foreach (range(1, 2) as $_) {
            $this->postJson("/api/reports/{$report->id}/reposts")->assertOk()
                ->assertJsonPath('data.reposts_count', 1)->assertJsonPath('data.has_reposted', true);
        }
        $this->assertDatabaseCount('reports', 1);
        $this->assertDatabaseCount('report_reposts', 1);
        $this->getJson('/api/reports/map')->assertOk()
            ->assertJsonPath('data.0.reposts_count', 1)->assertJsonPath('data.0.has_reposted', true)
            ->assertJsonMissingPath('data.0.user_id')->assertJsonMissingPath('data.0.reposts');

        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/reports/{$report->id}/reposts")->assertJsonPath('data.reposts_count', 2);
        $this->deleteJson("/api/reports/{$report->id}/reposts")->assertJsonPath('data.reposts_count', 1);
        $this->deleteJson("/api/reports/{$report->id}/reposts")->assertJsonPath('data.reposts_count', 1);
        $this->assertDatabaseHas('report_reposts', ['user_id' => $user->id, 'report_id' => $report->id]);
    }

    public function test_owner_and_closed_reports_cannot_be_reposted(): void
    {
        $report = $this->report();
        Sanctum::actingAs(User::find($report->user_id));
        $this->postJson("/api/reports/{$report->id}/reposts")->assertUnprocessable();
        Sanctum::actingAs(User::factory()->create());
        foreach (['resolved', 'rejected'] as $status) {
            $report->update(['status' => $status]);
            $this->postJson("/api/reports/{$report->id}/reposts")->assertUnprocessable();
        }
        $this->postJson('/api/reports/99999/reposts')->assertNotFound();
        $this->assertDatabaseCount('report_reposts', 0);
    }

    public function test_nearby_preview_excludes_far_away_and_closed_issues(): void
    {
        $near = $this->report();
        $this->report(['longitude' => 101.7]);
        $this->report(['status' => 'resolved']);
        $this->report(['status' => 'rejected']);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/reports/nearby?latitude=3.139&longitude=101.6869')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $near->id)
            ->assertJsonMissingPath('data.0.user_id');
        $this->getJson('/api/reports/nearby?latitude=91&longitude=101')->assertUnprocessable();
    }

    public function test_duplicate_prompt_prevents_creation_unless_user_confirms_distinct_defect(): void
    {
        $this->report();
        Sanctum::actingAs(User::factory()->create());
        $payload = ['location' => 'Same road', 'description' => 'Another pothole',
            'severity' => 'medium', 'latitude' => 3.139, 'longitude' => 101.6869];
        $this->postJson('/api/reports', $payload)->assertStatus(409)->assertJsonPath('code', 'nearby_reports');
        $this->assertDatabaseCount('reports', 1);
        $this->postJson('/api/reports', $payload + ['distinct_issue' => true])->assertOk();
        $this->assertDatabaseCount('reports', 2);
        $this->postJson('/api/reports', ['location' => 'Manual address', 'description' => 'No coordinates', 'severity' => 'low'])->assertOk();
    }

    public function test_admin_and_owner_see_counts_and_delete_cascades(): void
    {
        $report = $this->report();
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/reports/{$report->id}/reposts")->assertOk();
        Sanctum::actingAs(User::find($report->user_id));
        $this->getJson('/api/my-reports')->assertJsonPath('data.0.reposts_count', 1);
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->getJson('/api/reports')->assertOk()->assertJsonPath('data.0.reposts_count', 1)
            ->assertJsonMissingPath('data.0.reposts');
        $this->deleteJson("/api/reports/{$report->id}")->assertOk();
        $this->assertDatabaseCount('report_reposts', 0);
    }
}
