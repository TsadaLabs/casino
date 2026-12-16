<?php

namespace Tests\Contracts;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminMediaWriteTest extends AdminStorageCase
{
    private const PRESIGN = 'media/images/presign';

    private const COMPLETE = 'media/images/complete';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    private int $step = 0;

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE media_uploads (digest text PRIMARY KEY, user_id bigint NOT NULL, path text UNIQUE NOT NULL, size integer NOT NULL, mime text NOT NULL, expires bigint NOT NULL)');
        $this->createRateLimits();
        Storage::disk('s3')->buildTemporaryUploadUrlsUsing(fn ($path, $expires) => [
            'url' => 'https://upload.example.test/'.$path.'?expiration='.$expires->getTimestamp(),
            'headers' => ['Host' => 'upload.example.test', 'Content-Length' => ['68']],
        ]);
    }

    private function requestUpload(?string $token, array $input, int $status): array
    {
        $body = $this->adminRequest($token, 'POST', self::PRESIGN, $input, $status);
        $data = $body['data'] ?? [];
        if ($status === 200) {
            $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$input['mime_type']];
            $this->assertMatchesRegularExpression('#^media/'.$input['scope'].'/\d{4}/\d{2}/[0-9a-f-]{36}\.'.$ext.'$#D', $data['path']);
            $expires = Carbon::parse($data['expires_at'])->getTimestamp();
            $this->assertLessThan(12, abs(now()->getTimestamp() + 300 - $expires));
            $this->assertSame('https://upload.example.test/'.$data['path'].'?expiration='.$expires, $data['upload_url']);
            $this->assertSame('https://assets.example.test/'.$data['path'], $data['public_url']);
            $this->assertTrue(is_string($data['upload_token']) && $data['upload_token'] !== '');
            foreach (['upload_token', 'expires_at', 'public_url', 'upload_url', 'path'] as $field) {
                $body['data'][$field] = '<checked>';
            }
        }
        $this->recordResults('presign-'.$this->step++, ['response' => $body]);

        return $data;
    }

    private function complete(string $token, array $upload, int $status, bool $exists): void
    {
        $body = $this->adminRequest($token, 'POST', self::COMPLETE, ['upload_token' => $upload['upload_token']], $status);
        $this->assertSame($exists, in_array($upload['path'], $this->storedPaths(), true));
        if ($status === 200) {
            $this->assertSame($upload['path'], $body['data']['path']);
            $this->assertSame($upload['public_url'], $body['data']['url']);
            $body['data']['path'] = $body['data']['url'] = '<checked>';
        }
        $this->recordResults('complete-'.$this->step++, ['response' => $body, 'exists' => $exists]);
    }

    public function test_admin_upload_scope_owner_expiry_content_checks_and_cleanup(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $other = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $png = base64_decode(self::PNG, true);
        $input = ['scope' => 'banners', 'mime_type' => 'image/png', 'size' => strlen($png)];
        $this->requestUpload(null, $input, 401);
        $this->requestUpload($player, $input, 403);
        $this->requestUpload($admin, [], 422);
        foreach ([['scope' => 'unknown', 'size' => 10485761], ['mime_type' => 'image/svg+xml'], ['size' => 0]] as $invalid) {
            $this->requestUpload($admin, $invalid + $input, 422);
        }
        foreach (['branding', 'categories', 'games', 'publishers'] as $scope) {
            $this->requestUpload($admin, ['scope' => $scope, 'mime_type' => 'image/webp', 'size' => 10485760], 200);
        }
        $upload = $this->requestUpload($admin, $input, 200);
        $this->complete($admin, ['upload_token' => 'invalid', 'path' => 'missing'], 422, false);
        $this->complete($admin, $upload, 422, false);
        $this->storeObject($upload['path'], $png);
        $this->complete($other, $upload, 422, true);
        $this->complete($admin, $upload, 200, true);
        $this->complete($admin, $upload, 200, true);
        $wrong = $this->requestUpload($admin, ['size' => 12] + $input, 200);
        $this->storeObject($wrong['path'], $png);
        $this->complete($admin, $wrong, 422, false);
        $wrong = $this->requestUpload($admin, ['mime_type' => 'image/jpeg'] + $input, 200);
        $this->storeObject($wrong['path'], $png);
        $this->complete($admin, $wrong, 422, false);
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            DB::table('media_uploads')->where('path', $upload['path'])->update(['expires' => now()->subSecond()->getTimestamp()]);
        } else {
            $this->travel(6)->minutes();
        }
        $this->complete($admin, $upload, 422, true);
    }

    public function test_media_budget_is_shared_across_both_actions_for_one_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $other = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        for ($i = 0; $i < 30; $i++) {
            $this->adminRequest($admin, 'POST', $i % 2 ? self::PRESIGN : self::COMPLETE, [], 422);
        }
        $this->requestUpload($admin, [], 429);
        $this->requestUpload($other, [], 422);
    }
}
