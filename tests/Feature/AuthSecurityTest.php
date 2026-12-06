<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_throttled_after_repeated_failures(): void
    {
        User::factory()->create(['email' => 'driver@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'driver@example.com', 'password' => 'wrong-password'])
                ->assertStatus(401);
        }

        $this->postJson('/api/login', ['email' => 'driver@example.com', 'password' => 'wrong-password'])
            ->assertStatus(429);
    }

    public function test_spoofed_forwarded_ips_cannot_bypass_login_throttle(): void
    {
        User::factory()->create(['email' => 'driver@example.com']);

        for ($i = 0; $i < 10; $i++) {
            $this->withHeader('X-Forwarded-For', "203.0.113.$i")
                ->postJson('/api/login', ['email' => 'driver@example.com', 'password' => 'wrong-password'])
                ->assertStatus(401);
        }

        $this->withHeader('X-Forwarded-For', '203.0.113.99')
            ->postJson('/api/login', ['email' => 'driver@example.com', 'password' => 'wrong-password'])
            ->assertStatus(429);
    }

    public function test_registration_requires_eight_character_password(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Driver',
            'email' => 'new@example.com',
            'phone' => '0123456789',
            'password' => 'short7c',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->postJson('/api/register', [
            'name' => 'Driver',
            'email' => 'new@example.com',
            'phone' => '0123456789',
            'password' => 'longenough',
        ])->assertOk();
    }

    public function test_contact_form_is_throttled(): void
    {
        $form = ['name' => 'Visitor', 'email' => 'visitor@example.com', 'message' => 'Hello'];

        for ($i = 0; $i < 3; $i++) {
            $this->post('/contact', $form)->assertRedirect();
        }

        $this->post('/contact', $form)->assertStatus(429);
    }
}
