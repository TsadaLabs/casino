<?php

namespace App\Services\FrontendTracking;

use App\Models\FrontendSession;
use App\Models\Visitor;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class FrontendTrackingBootstrapService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function bootstrap(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $now = now();

            $visitorId = (string) $payload['visitorId'];
            $sessionId = (string) $payload['sessionId'];
            $userId = isset($payload['userId']) && is_numeric($payload['userId']) ? (int) $payload['userId'] : null;

            $visitor = Visitor::query()->where('visitor_id', $visitorId)->first();
            $visitorCreated = false;

            if (! $visitor instanceof Visitor) {
                $visitor = Visitor::query()->create([
                    'visitor_id' => $visitorId,
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                    'first_user_agent' => $this->normalizeNullableString($payload['userAgent'] ?? null),
                    'first_ip' => $this->normalizeNullableString($payload['ip'] ?? null),
                    'first_country' => $this->normalizeCountry($payload['country'] ?? null),
                ]);

                $visitorCreated = true;

                Log::info('frontend_tracking.visitor.created', [
                    'visitor_id' => $visitorId,
                ]);
            } else {
                $visitor->forceFill([
                    'last_seen_at' => $now,
                ])->save();

                Log::info('frontend_tracking.visitor.reused', [
                    'visitor_id' => $visitorId,
                ]);
            }

            $session = FrontendSession::query()->where('session_id', $sessionId)->first();
            $sessionCreated = false;

            if (! $session instanceof FrontendSession) {
                $isFirstSessionForVisitor = ! FrontendSession::query()
                    ->where('visitor_id', $visitor->id)
                    ->exists();

                $attribution = is_array($payload['attribution'] ?? null)
                    ? $payload['attribution']
                    : [];

                $session = FrontendSession::query()->create([
                    'session_id' => $sessionId,
                    'visitor_id' => $visitor->id,
                    'user_id' => $userId,
                    'started_at' => $now,
                    'last_activity_at' => $now,
                    'entry_url' => $this->normalizeNullableString($payload['fullUrl'] ?? null),
                    'entry_path' => $this->normalizeNullableString($payload['path'] ?? null),
                    'entry_referrer' => $this->normalizeNullableString($payload['referrer'] ?? null),
                    'entry_user_agent' => $this->normalizeNullableString($payload['userAgent'] ?? null),
                    'entry_accept_language' => $this->normalizeNullableString($payload['acceptLanguage'] ?? null),
                    'entry_ip' => $this->normalizeNullableString($payload['ip'] ?? null),
                    'entry_country' => $this->normalizeCountry($payload['country'] ?? null),
                    'entry_cf_ray' => $this->normalizeNullableString($payload['cfRay'] ?? null),
                    'utm_source' => $this->normalizeNullableString(Arr::get($attribution, 'utmSource')),
                    'utm_medium' => $this->normalizeNullableString(Arr::get($attribution, 'utmMedium')),
                    'utm_campaign' => $this->normalizeNullableString(Arr::get($attribution, 'utmCampaign')),
                    'utm_content' => $this->normalizeNullableString(Arr::get($attribution, 'utmContent')),
                    'utm_term' => $this->normalizeNullableString(Arr::get($attribution, 'utmTerm')),
                    'gclid' => $this->normalizeNullableString(Arr::get($attribution, 'gclid')),
                    'fbclid' => $this->normalizeNullableString(Arr::get($attribution, 'fbclid')),
                    'ttclid' => $this->normalizeNullableString(Arr::get($attribution, 'ttclid')),
                    'msclkid' => $this->normalizeNullableString(Arr::get($attribution, 'msclkid')),
                    'affiliate_code' => $this->normalizeNullableString(Arr::get($attribution, 'affiliateCode')),
                    'promo_code' => $this->normalizeNullableString(Arr::get($attribution, 'promoCode')),
                    'is_first_session_for_visitor' => $isFirstSessionForVisitor,
                ]);

                $sessionCreated = true;

                Log::info('frontend_tracking.session.created', [
                    'session_id' => $sessionId,
                    'visitor_id' => $visitorId,
                    'is_first_session_for_visitor' => $isFirstSessionForVisitor,
                ]);
            } else {
                if ((int) $session->visitor_id !== (int) $visitor->id) {
                    Log::warning('frontend_tracking.session.visitor_mismatch', [
                        'session_id' => $sessionId,
                        'visitor_id' => $visitorId,
                        'existing_visitor_db_id' => (int) $session->visitor_id,
                        'incoming_visitor_db_id' => (int) $visitor->id,
                    ]);

                    throw new ConflictHttpException('Session already belongs to another visitor.');
                }

                $updates = [
                    'last_activity_at' => $now,
                ];

                if ($session->user_id === null && $userId !== null) {
                    $updates['user_id'] = $userId;
                }

                $session->forceFill($updates)->save();

                Log::info('frontend_tracking.session.reused', [
                    'session_id' => $sessionId,
                    'visitor_id' => $visitorId,
                    'user_id_attached' => array_key_exists('user_id', $updates),
                ]);
            }

            return [
                'visitor' => $visitor,
                'session' => $session,
                'visitorCreated' => $visitorCreated,
                'sessionCreated' => $sessionCreated,
            ];
        });
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizeCountry(mixed $value): ?string
    {
        $country = $this->normalizeNullableString($value);

        if (! is_string($country)) {
            return null;
        }

        return strtoupper($country);
    }
}