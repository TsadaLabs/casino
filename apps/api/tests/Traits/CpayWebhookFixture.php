<?php

namespace Tests\Traits;

trait CpayWebhookFixture
{
    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendEncryptedPayload(string $walletId, array $payload)
    {
        $finalSalt = 'salt-for-body';
        $token = $this->makeJwt([
            'id' => $walletId,
            'salt' => $this->encryptCryptoJsAes($finalSalt, $walletId),
            'exp' => time() + 300,
        ]);

        return $this->postJson('/api/hooks/cpay', [
            'data' => $this->encryptCryptoJsAes(json_encode($payload, JSON_THROW_ON_ERROR), $finalSalt),
        ], [
            'Authorization' => 'Bearer '.$token,
        ]);
    }

    private function makeJwt(array $payload): string
    {
        $header = ['alg' => 'HS256', 'typ' => 'JWT'];

        return implode('.', [
            $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR)),
            $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR)),
            $this->base64UrlEncode('signature'),
        ]);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function encryptCryptoJsAes(string $plaintext, string $password): string
    {
        $salt = '12345678';
        ['key' => $key, 'iv' => $iv] = $this->evpKdf($password, $salt);
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

        return base64_encode('Salted__'.$salt.$ciphertext);
    }

    /**
     * @return array{key: string, iv: string}
     */
    private function evpKdf(string $password, string $salt, int $keySizeWords = 8, int $ivSizeWords = 4): array
    {
        $targetSize = ($keySizeWords + $ivSizeWords) * 4;
        $derivedBytes = '';
        $block = '';

        while (strlen($derivedBytes) < $targetSize) {
            $block = md5($block.$password.$salt, true);
            $derivedBytes .= $block;
        }

        return [
            'key' => substr($derivedBytes, 0, $keySizeWords * 4),
            'iv' => substr($derivedBytes, $keySizeWords * 4, $ivSizeWords * 4),
        ];
    }
}
