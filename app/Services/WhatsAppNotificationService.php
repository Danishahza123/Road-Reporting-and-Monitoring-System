<?php

namespace App\Services;

use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppNotificationService
{
    /** Send a templated report update, if WhatsApp is configured for this user. */
    public function sendReportUpdate(User $user, Report $report, string $summary): void
    {
        $config = config('services.whatsapp');

        if (empty($config['phone_number_id']) || empty($config['access_token'])) {
            Log::info('WhatsApp report notification skipped because the Cloud API is not configured.', [
                'report_id' => $report->id,
                'user_id' => $user->id,
            ]);
            return;
        }

        if (empty($user->phone)) {
            Log::warning('WhatsApp report notification skipped because the user has no phone number.', [
                'report_id' => $report->id,
                'user_id' => $user->id,
            ]);
            return;
        }

        $recipient = preg_replace('/[^\d]/', '', $user->phone);
        if (!$recipient) {
            Log::warning('WhatsApp report notification skipped because the user phone number is invalid.', [
                'report_id' => $report->id,
                'user_id' => $user->id,
            ]);
            return;
        }

        $url = sprintf(
            '%s/%s/%s/messages',
            rtrim($config['base_url'], '/'),
            $config['api_version'],
            $config['phone_number_id']
        );

        try {
            $response = Http::withToken($config['access_token'])
                ->acceptJson()
                ->timeout($config['timeout'])
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $recipient,
                    'type' => 'template',
                    'template' => [
                        'name' => $config['template'],
                        'language' => ['code' => $config['language']],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => [
                                ['type' => 'text', 'text' => $user->name],
                                ['type' => 'text', 'text' => (string) $report->id],
                                ['type' => 'text', 'text' => (string) $report->status],
                                ['type' => 'text', 'text' => $summary],
                            ],
                        ]],
                    ],
                ]);

            if (!$response->successful()) {
                Log::warning('WhatsApp report notification was rejected by the provider.', [
                    'report_id' => $report->id,
                    'user_id' => $user->id,
                    'http_status' => $response->status(),
                    'provider_response' => $response->json(),
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('WhatsApp report notification could not be sent.', [
                'report_id' => $report->id,
                'user_id' => $user->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
