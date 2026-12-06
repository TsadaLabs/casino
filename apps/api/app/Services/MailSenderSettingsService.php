<?php

namespace App\Services;

use App\Settings\MailSenderSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class MailSenderSettingsService
{
    /**
     * @return array{domain: string, local_part: string, display_name: string, from_address: string, source: string}
     */
    public function getAdminSettingsPayload(): array
    {
        $this->ensureSettingsRowsExist();

        try {
            $settings = app(MailSenderSettings::class);
            $sender = $this->getEffectiveSender();

            return [
                'domain' => (string) $settings->domain,
                'local_part' => (string) $settings->local_part,
                'display_name' => (string) $settings->display_name,
                'from_address' => $sender['from_address'],
                'source' => $sender['source'],
            ];
        } catch (Throwable) {
            $fallbackAddress = (string) config('mail.from.address', 'hello@example.com');
            $fallbackName = (string) config('mail.from.name', 'Example');
            [$fallbackLocalPart, $fallbackDomain] = $this->splitAddress($fallbackAddress);

            return [
                'domain' => $fallbackDomain,
                'local_part' => $fallbackLocalPart,
                'display_name' => $fallbackName,
                'from_address' => $fallbackAddress,
                'source' => 'env_fallback',
            ];
        }
    }

    /**
     * @return array{domain: string, local_part: string, display_name: string, from_address: string, source: string}
     */
    public function getEffectiveSender(): array
    {
        $this->ensureSettingsRowsExist();

        $fallbackAddress = (string) config('mail.from.address', 'hello@example.com');
        $fallbackName = (string) config('mail.from.name', 'Example');

        $fallback = [
            'domain' => '',
            'local_part' => '',
            'display_name' => $fallbackName,
            'from_address' => $fallbackAddress,
            'source' => 'env_fallback',
        ];

        if (!$this->canReadSettingsTable()) {
            return $fallback;
        }

        try {
            $settings = app(MailSenderSettings::class);

            $domain = $this->normalizeDomain($settings->domain ?? '');
            $localPart = $this->normalizeLocalPart($settings->local_part ?? '');

            if ($domain === '' || $localPart === '') {
                return $fallback;
            }

            $displayName = trim((string) ($settings->display_name ?? ''));

            return [
                'domain' => $domain,
                'local_part' => $localPart,
                'display_name' => $displayName !== '' ? $displayName : $fallbackName,
                'from_address' => $localPart . '@' . $domain,
                'source' => 'db_settings',
            ];
        } catch (Throwable) {
            return $fallback;
        }
    }

    public function applyRuntimeMailFromConfig(): void
    {
        $sender = $this->getEffectiveSender();

        config([
            'mail.from.address' => $sender['from_address'],
            'mail.from.name' => $sender['display_name'],
        ]);
    }

    private function canReadSettingsTable(): bool
    {
        try {
            return Schema::hasTable('settings');
        } catch (Throwable) {
            return false;
        }
    }

    private function ensureSettingsRowsExist(): void
    {
        if (!$this->canReadSettingsTable()) {
            return;
        }

        $now = now();

        $defaults = [
            ['group' => 'mail_sender', 'name' => 'domain', 'value' => 'example.com'],
            ['group' => 'mail_sender', 'name' => 'local_part', 'value' => 'no-reply'],
            ['group' => 'mail_sender', 'name' => 'display_name', 'value' => (string) config('mail.from.name', 'Example')],
        ];

        foreach ($defaults as $item) {
            $existing = DB::table('settings')
                ->where('group', $item['group'])
                ->where('name', $item['name'])
                ->exists();

            if ($existing) {
                continue;
            }

            DB::table('settings')->insert([
                'group' => $item['group'],
                'name' => $item['name'],
                'payload' => json_encode($item['value'], JSON_UNESCAPED_UNICODE),
                'locked' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitAddress(string $address): array
    {
        if (!str_contains($address, '@')) {
            return ['', ''];
        }

        [$localPart, $domain] = explode('@', $address, 2);

        return [
            strtolower(trim($localPart)),
            strtolower(trim($domain)),
        ];
    }

    private function normalizeDomain(string $domain): string
    {
        $normalized = strtolower(trim($domain));
        $normalized = preg_replace('/^https?:\/\//i', '', $normalized) ?? $normalized;
        $normalized = trim($normalized, " \t\n\r\0\x0B/");

        if ($normalized === '') {
            return '';
        }

        if (!preg_match('/^(?=.{1,253}$)(?!-)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $normalized)) {
            return '';
        }

        return $normalized;
    }

    private function normalizeLocalPart(string $localPart): string
    {
        $normalized = strtolower(trim($localPart));

        if ($normalized === '') {
            return '';
        }

        if (!preg_match('/^(?=.{1,64}$)[a-z0-9.!#$%&\'*+\/=?^_`{|}~-]+$/', $normalized)) {
            return '';
        }

        return $normalized;
    }
}
