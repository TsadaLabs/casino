<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

class AdminMediaUploadTest extends TestCase
{
    use RefreshAllDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3', ['url' => 'https://cdn.example.com']);
    }

    public function test_only_admins_can_request_an_image_upload(): void
    {
        $payload = [
            'scope' => 'banners',
            'mime_type' => 'image/png',
            'size' => 68,
        ];

        $this->postJson('/api/admin/media/images/presign', $payload)->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(['role' => 'player']));

        $this->postJson('/api/admin/media/images/presign', $payload)->assertForbidden();
    }

    public function test_admin_can_request_and_complete_a_direct_image_upload(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
        $this->assertIsString($image);

        $presign = $this->postJson('/api/admin/media/images/presign', [
            'scope' => 'banners',
            'mime_type' => 'image/png',
            'size' => strlen($image),
        ]);

        $presign
            ->assertOk()
            ->assertJsonPath('data.headers.Content-Type', 'image/png')
            ->assertJsonPath('data.headers.Cache-Control', 'public, max-age=31536000, immutable')
            ->assertJsonStructure([
                'data' => ['path', 'upload_url', 'headers', 'public_url', 'upload_token', 'expires_at'],
            ]);

        $path = (string) $presign->json('data.path');
        $this->assertMatchesRegularExpression('#^media/banners/\d{4}/\d{2}/[0-9a-f-]{36}\.png$#', $path);

        Storage::disk('s3')->put($path, $image);

        $this->postJson('/api/admin/media/images/complete', [
            'upload_token' => $presign->json('data.upload_token'),
        ])
            ->assertOk()
            ->assertJsonPath('data.path', $path)
            ->assertJsonPath('data.mime_type', 'image/png')
            ->assertJsonPath('data.size', strlen($image));
    }

    public function test_presign_rejects_unsupported_files_and_large_images(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->postJson('/api/admin/media/images/presign', [
            'scope' => 'banners',
            'mime_type' => 'image/svg+xml',
            'size' => 1024,
        ])->assertUnprocessable()->assertJsonValidationErrors(['mime_type']);

        $this->postJson('/api/admin/media/images/presign', [
            'scope' => 'unknown',
            'mime_type' => 'image/png',
            'size' => (10 * 1024 * 1024) + 1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['scope', 'size']);
    }

    public function test_admin_can_request_a_branding_image_upload(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $response = $this->postJson('/api/admin/media/images/presign', [
            'scope' => 'branding',
            'mime_type' => 'image/webp',
            'size' => 1024,
        ])->assertOk();

        $this->assertMatchesRegularExpression(
            '#^media/branding/\d{4}/\d{2}/[0-9a-f-]{36}\.webp$#',
            (string) $response->json('data.path'),
        );
    }

    public function test_complete_rejects_and_deletes_an_upload_with_the_wrong_size(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $presign = $this->postJson('/api/admin/media/images/presign', [
            'scope' => 'banners',
            'mime_type' => 'image/png',
            'size' => 100,
        ])->assertOk();

        $path = (string) $presign->json('data.path');
        Storage::disk('s3')->put($path, 'not-an-image');

        $this->postJson('/api/admin/media/images/complete', [
            'upload_token' => $presign->json('data.upload_token'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['upload_token']);

        Storage::disk('s3')->assertMissing($path);
    }

    public function test_another_admin_cannot_complete_the_upload(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $presign = $this->postJson('/api/admin/media/images/presign', [
            'scope' => 'banners',
            'mime_type' => 'image/webp',
            'size' => 1024,
        ])->assertOk();

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->postJson('/api/admin/media/images/complete', [
            'upload_token' => $presign->json('data.upload_token'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['upload_token']);
    }
}
