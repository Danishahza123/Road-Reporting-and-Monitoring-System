<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportMapTest extends TestCase
{
    use RefreshDatabase;

    public function test_map_requires_authentication(): void
    {
        $this->getJson('/api/reports/map')->assertUnauthorized();
    }

    public function test_members_can_view_other_users_mapped_reports_without_contact_details(): void
    {
        $owner = User::factory()->create(['phone' => '+60123456789']);
        $fields = ['user_id' => $owner->id, 'location' => 'Jalan Test', 'description' => 'Pothole', 'severity' => 'high', 'status' => 'new'];
        $mapped = Report::create($fields + ['latitude' => 3.139, 'longitude' => 101.6869]);
        Report::create($fields);
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));

        $this->getJson('/api/reports/map')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mapped->id)
            ->assertJsonPath('data.0.description', 'Pothole')
            ->assertJsonMissingPath('data.0.user_id')
            ->assertJsonMissingPath('data.0.user')
            ->assertJsonMissingPath('data.0.phone');
        $this->getJson('/api/reports')->assertForbidden();
    }
}
