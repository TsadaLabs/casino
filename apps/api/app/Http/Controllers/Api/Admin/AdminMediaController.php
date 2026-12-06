<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use JsonException;

class AdminMediaController extends Controller
{
    private const MAX_IMAGE_SIZE = 10 * 1024 * 1024;

    private const UPLOAD_TTL_SECONDS = 300;

    private const SCOPES = [
        'banners',
        'branding',
        'categories',
        'games',
        'publishers',
    ];

    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function presign(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['required', 'string', Rule::in(self::SCOPES)],
            'mime_type' => ['required', 'string', Rule::in(array_keys(self::MIME_EXTENSIONS))],
            'size' => ['required', 'integer', 'min:1', 'max:'.self::MAX_IMAGE_SIZE],
        ]);

        $mimeType = (string) $validated['mime_type'];
        $expiresAt = now()->addSeconds(self::UPLOAD_TTL_SECONDS);
        $path = sprintf(
            'media/%s/%s/%s.%s',
            $validated['scope'],
            now()->format('Y/m'),
            Str::uuid(),
            self::MIME_EXTENSIONS[$mimeType],
        );

        $disk = Storage::disk('s3');
        $upload = $disk->temporaryUploadUrl($path, $expiresAt, [
            'ContentType' => $mimeType,
            'CacheControl' => 'public, max-age=31536000, immutable',
        ]);

        $uploadToken = Crypt::encryptString(json_encode([
            'path' => $path,
            'mime_type' => $mimeType,
            'size' => (int) $validated['size'],
            'user_id' => (int) $request->user()->getAuthIdentifier(),
            'expires_at' => $expiresAt->getTimestamp(),
        ], JSON_THROW_ON_ERROR));

        return response()->json([
            'data' => [
                'path' => $path,
                'upload_url' => $upload['url'],
                'headers' => $this->browserUploadHeaders($upload['headers'] ?? [], $mimeType),
                'public_url' => $disk->url($path),
                'upload_token' => $uploadToken,
                'expires_at' => $expiresAt->toIso8601String(),
            ],
        ]);
    }

    public function complete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'upload_token' => ['required', 'string', 'max:8192'],
        ]);

        $upload = $this->decodeUploadToken((string) $validated['upload_token']);

        if ($upload['user_id'] !== (int) $request->user()->getAuthIdentifier()) {
            throw ValidationException::withMessages([
                'upload_token' => ['This upload belongs to another administrator.'],
            ]);
        }

        if ($upload['expires_at'] < now()->getTimestamp()) {
            throw ValidationException::withMessages([
                'upload_token' => ['The image upload has expired.'],
            ]);
        }

        $disk = Storage::disk('s3');

        if (! $disk->exists($upload['path'])) {
            throw ValidationException::withMessages([
                'upload_token' => ['The uploaded image was not found in storage.'],
            ]);
        }

        $actualSize = $disk->size($upload['path']);

        if ($actualSize !== $upload['size']) {
            $disk->delete($upload['path']);

            throw ValidationException::withMessages([
                'upload_token' => ['The uploaded image size does not match the signed request.'],
            ]);
        }

        $actualMimeType = $disk->mimeType($upload['path']);

        if (is_string($actualMimeType) && $actualMimeType !== $upload['mime_type']) {
            $disk->delete($upload['path']);

            throw ValidationException::withMessages([
                'upload_token' => ['The uploaded file type does not match the signed request.'],
            ]);
        }

        return response()->json([
            'message' => 'Image upload completed.',
            'data' => [
                'path' => $upload['path'],
                'url' => $disk->url($upload['path']),
                'mime_type' => $upload['mime_type'],
                'size' => $actualSize,
            ],
        ]);
    }

    /**
     * @param  array<string, string|list<string>>  $headers
     * @return array<string, string>
     */
    private function browserUploadHeaders(array $headers, string $mimeType): array
    {
        $browserHeaders = [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ];

        foreach ($headers as $name => $value) {
            if (in_array(strtolower($name), ['host', 'content-length'], true)) {
                continue;
            }

            $browserHeaders[$name] = is_array($value) ? implode(', ', $value) : $value;
        }

        return $browserHeaders;
    }

    /**
     * @return array{path: string, mime_type: string, size: int, user_id: int, expires_at: int}
     */
    private function decodeUploadToken(string $token): array
    {
        try {
            $payload = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw ValidationException::withMessages([
                'upload_token' => ['The image upload token is invalid.'],
            ]);
        }

        if (
            ! is_array($payload)
            || ! is_string($payload['path'] ?? null)
            || ! preg_match('#^media/(banners|branding|categories|games|publishers)/\d{4}/\d{2}/[0-9a-f-]{36}\.(jpg|png|webp)$#', $payload['path'])
            || ! is_string($payload['mime_type'] ?? null)
            || ! array_key_exists($payload['mime_type'], self::MIME_EXTENSIONS)
            || ! is_int($payload['size'] ?? null)
            || $payload['size'] < 1
            || $payload['size'] > self::MAX_IMAGE_SIZE
            || ! is_int($payload['user_id'] ?? null)
            || ! is_int($payload['expires_at'] ?? null)
        ) {
            throw ValidationException::withMessages([
                'upload_token' => ['The image upload token is invalid.'],
            ]);
        }

        return $payload;
    }
}
