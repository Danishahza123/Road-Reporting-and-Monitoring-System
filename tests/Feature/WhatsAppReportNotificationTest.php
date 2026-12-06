<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppReportNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_report_edit_sends_a_whatsapp_template_notification(): void
    {
        config([
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
            'services.whatsapp.api_version' => 'v23.0',
            'services.whatsapp.phone_number_id' => 'test-phone-id',
            'services.whatsapp.access_token' => 'test-access-token',
            'services.whatsapp.template' => 'report_update',
            'services.whatsapp.language' => 'en',
        ]);

        Http::fake([
            'https://graph.facebook.com/*' => Http::response([
                'messages' => [['id' => 'wamid.test']],
            ], 200),
        ]);

        $reportOwner = User::factory()->create([
            'name' => 'Road User',
            'phone' => '+60123456789',
        ]);
        $admin = User::factory()->create(['role' => 'admin']);
        $report = Report::create([
            'user_id' => $reportOwner->id,
            'location' => 'Jalan Test',
            'description' => 'Pothole reported',
            'severity' => 'high',
            'status' => 'new',
        ]);

        Sanctum::actingAs($admin);

        $this->patchJson('/api/reports/'.$report->id, [
            'status' => 'approved',
            'severity' => 'critical',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        Http::assertSent(function ($request) use ($report) {
            $body = $request->data();
            $parameters = $body['template']['components'][0]['parameters'] ?? [];
            $summary = $parameters[3]['text'] ?? '';

            return $request->url() === 'https://graph.facebook.com/v23.0/test-phone-id/messages'
                && $request->hasHeader('Authorization', 'Bearer test-access-token')
                && $body['messaging_product'] === 'whatsapp'
                && $body['to'] === '60123456789'
                && $body['type'] === 'template'
                && $body['template']['name'] === 'report_update'
                && ($parameters[1]['text'] ?? null) === (string) $report->id
                && ($parameters[2]['text'] ?? null) === 'approved'
                && str_contains($summary, 'status')
                && str_contains($summary, 'severity');
        });
    }
}
