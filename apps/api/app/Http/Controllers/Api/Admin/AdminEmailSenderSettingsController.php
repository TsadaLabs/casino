<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\MailSenderSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminEmailSenderSettingsController extends Controller
{
    public function __construct(
        private readonly MailSenderSettingsService $mailSenderSettingsService,
    ) {
    }

    public function show(): JsonResponse
    {
        $payload = $this->mailSenderSettingsService->getAdminSettingsPayload();

        return response()->json([
            'data' => $payload,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'domain' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?=.{1,253}$)(?!-)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i',
            ],
            'local_part' => [
                'required',
                'string',
                'max:64',
                'regex:/^(?=.{1,64}$)[A-Za-z0-9.!#$%&\'*+\/=?^_`{|}~-]+$/',
            ],
            'display_name' => ['nullable', 'string', 'max:255'],
        ]);

        $this->mailSenderSettingsService->getAdminSettingsPayload();

        $settings = app(\App\Settings\MailSenderSettings::class);
        $settings->domain = strtolower(trim($validated['domain']));
        $settings->local_part = strtolower(trim($validated['local_part']));
        $settings->display_name = trim((string) ($validated['display_name'] ?? ''));
        $settings->save();

        $this->mailSenderSettingsService->applyRuntimeMailFromConfig();

        $payload = $this->mailSenderSettingsService->getAdminSettingsPayload();

        return response()->json([
            'data' => $payload,
        ]);
    }
}
