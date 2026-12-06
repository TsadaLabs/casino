<?php

namespace App\Services;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TermiiSmsSender implements SmsSender
{
    public function send(string $phone, string $message): void
    {
        $apiKey = trim((string) config('services.termii.api_key'));
        $baseUrl = rtrim((string) config('services.termii.base_url'), '/');
        $senderId = trim((string) config('services.termii.sender_id'));

        if ($apiKey === '' || $baseUrl === '' || $senderId === '') {
            throw new RuntimeException('Phone OTP delivery is not configured.');
        }

        Http::acceptJson()
            ->timeout(10)
            ->post($baseUrl.'/api/sms/send', [
                'api_key' => $apiKey,
                'to' => ltrim($phone, '+'),
                'from' => $senderId,
                'sms' => $message,
                'type' => 'plain',
                'channel' => (string) config('services.termii.channel', 'generic'),
            ])
            ->throw();
    }
}
