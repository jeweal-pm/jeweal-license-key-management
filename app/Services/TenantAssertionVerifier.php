<?php

namespace App\Services;

use App\Exceptions\LicenseException;
use Illuminate\Support\Facades\DB;

class TenantAssertionVerifier
{
    public function verify(string $jwt, string $audience, bool $requireRecentMfa = true): object
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new LicenseException('INVALID_ACTOR_ASSERTION', 'The signed identity assertion is invalid.', 401);
        }

        [$headerPart, $payloadPart, $signaturePart] = $parts;
        $header = json_decode($this->decode($headerPart), true);
        $claims = json_decode($this->decode($payloadPart), true);
        $signature = $this->decode($signaturePart);
        $publicKey = base64_decode((string) config('license.actor_assertion_public_key'), true);

        if (! extension_loaded('sodium') || ! is_array($header) || ! is_array($claims) || ($header['alg'] ?? null) !== 'EdDSA'
            || strlen((string) $publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || ! sodium_crypto_sign_verify_detached($signature, $headerPart.'.'.$payloadPart, $publicKey)) {
            throw new LicenseException('INVALID_ACTOR_ASSERTION', 'The signed identity assertion is invalid.', 401);
        }

        $now = time();
        $issuer = (string) config('license.actor_assertion_issuer');
        if (($claims['iss'] ?? null) !== $issuer || ($claims['aud'] ?? null) !== $audience
            || ! isset($claims['exp'], $claims['iat'], $claims['jti'], $claims['sub'], $claims['instance'], $claims['tenant_id'])
            || (int) $claims['exp'] <= $now || (int) $claims['exp'] > $now + 600 || (int) $claims['exp'] <= (int) $claims['iat']
            || (int) $claims['iat'] > $now + 30
            || (int) $claims['iat'] < $now - 600 || strlen((string) $claims['jti']) < 16) {
            throw new LicenseException('INVALID_ACTOR_ASSERTION', 'The signed identity assertion is invalid or expired.', 401);
        }

        if ($requireRecentMfa && (! isset($claims['mfa_verified_at']) || (int) $claims['mfa_verified_at'] > $now + 30 || (int) $claims['mfa_verified_at'] < $now - 600)) {
            throw new LicenseException('MFA_REQUIRED', 'Recent multi-factor authentication is required.', 403);
        }

        $instance = DB::table('instances')->where('instance_id', $claims['instance'])->first();
        if (! $instance || $instance->status !== 'active' || $instance->customer_company_id !== $claims['tenant_id']) {
            throw new LicenseException('INVALID_ACTOR_ASSERTION', 'The signed identity assertion is invalid.', 401);
        }

        $principal = DB::table('customer_admin_principals')->where('provider_issuer', $issuer)
            ->where('provider_subject', $claims['sub'])->where('status', 'active')->first();
        $membership = $principal ? DB::table('customer_admin_memberships')
            ->where('customer_admin_principal_id', $principal->id)->where('company_id', $instance->customer_company_id)
            ->where('status', 'active')->where('is_super_admin', true)->first() : null;
        if (! $membership) {
            throw new LicenseException('TENANT_ACCESS_DENIED', 'The identity has no active license administrator membership.', 403);
        }

        $pepper = (string) config('license.idempotency_pepper');
        if (strlen($pepper) < 32) {
            throw new LicenseException('SSO_UNAVAILABLE', 'Tenant identity verification is not configured.', 503);
        }
        $jtiHash = hash_hmac('sha256', (string) $claims['jti'], $pepper);
        try {
            DB::table('idempotency_records')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'customer_admin_membership_id' => $membership->id,
                'operation_scope' => 'actor-assertion.'.$audience,
                'idempotency_key_hash' => $jtiHash,
                'request_fingerprint' => hash('sha256', $jwt),
                'resource_type' => 'instance', 'resource_id' => $instance->id,
                'outcome_code' => 'ASSERTION_CONSUMED',
                'created_at' => now('UTC'), 'expires_at' => now('UTC')->addMinutes(15),
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            throw new LicenseException('ASSERTION_REPLAYED', 'The signed identity assertion has already been used.', 401);
        }

        return (object) ['principal' => $principal, 'membership' => $membership, 'instance' => $instance, 'claims' => $claims];
    }

    private function decode(string $value): string
    {
        $padding = strlen($value) % 4;
        $decoded = base64_decode(strtr($value.($padding ? str_repeat('=', 4 - $padding) : ''), '-_', '+/'), true);
        if ($decoded === false) {
            throw new LicenseException('INVALID_ACTOR_ASSERTION', 'The signed identity assertion is invalid.', 401);
        }

        return $decoded;
    }
}
