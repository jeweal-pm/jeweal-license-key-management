<?php

namespace App\Services;

use RuntimeException;

class LicenseTokenSigner
{
    public function sign(array $claims): string
    {
        if (! extension_loaded('sodium')) {
            throw new RuntimeException('The sodium extension is required for Ed25519 signing.');
        }

        $encodedSecret = (string) config('license.signing_secret_key');
        $secretKey = base64_decode($encodedSecret, true);
        $kid = (string) config('license.signing_kid');

        if ($secretKey === false || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES || $kid === '') {
            throw new RuntimeException('License signing is not configured.');
        }

        $header = ['alg' => 'EdDSA', 'typ' => 'JWT', 'kid' => $kid];
        $payload = array_merge([
            'iss' => (string) config('license.issuer'),
            'aud' => (string) config('license.audience'),
            'contract_version' => 2,
            'kid' => $kid,
        ], $claims);

        $input = $this->base64Url(json_encode($header, JSON_THROW_ON_ERROR)).'.'.$this->base64Url(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = sodium_crypto_sign_detached($input, $secretKey);

        return $input.'.'.$this->base64Url($signature);
    }

    public function publicKey(): string
    {
        $secretKey = base64_decode((string) config('license.signing_secret_key'), true);
        if ($secretKey === false || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('License signing is not configured.');
        }

        return sodium_crypto_sign_publickey_from_secretkey($secretKey);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
