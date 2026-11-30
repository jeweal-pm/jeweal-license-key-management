<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InstanceCredentialAuthenticator
{
    public function authenticate(?string $instanceId, ?string $credential): ?object
    {
        if (! $instanceId || ! $credential || ! str_contains($credential, '.')) {
            return null;
        }

        [$credentialId, $secret] = explode('.', $credential, 2);
        if ($credentialId === '' || strlen($secret) < 32) {
            return null;
        }

        $instance = DB::table('instances')->where('instance_id', $instanceId)->first();
        if (! $instance) {
            return null;
        }

        $row = DB::table('instance_credentials')
            ->where('instance_id', $instance->id)
            ->where('credential_id', $credentialId)
            ->whereIn('status', ['active', 'overlap'])
            ->where('valid_from', '<=', now('UTC'))
            ->where(function ($query): void {
                $query->whereNull('valid_until')->orWhere('valid_until', '>', now('UTC'));
            })
            ->first();

        $pepper = (string) config('license.instance_pepper');
        if (! $row || strlen($pepper) < 32 || ! hash_equals($row->secret_hash, hash_hmac('sha256', $secret, $pepper))) {
            return null;
        }

        DB::table('instance_credentials')->where('id', $row->id)
            ->where(function ($query): void {
                $query->whereNull('last_used_at')->orWhere('last_used_at', '<', now('UTC')->subMinutes(5));
            })
            ->update(['last_used_at' => now('UTC')]);

        return $instance;
    }

    public function issue(string $instanceId): array
    {
        $secret = bin2hex(random_bytes(32));
        $credentialId = strtolower(Str::random(16));
        $pepper = (string) config('license.instance_pepper');
        if (strlen($pepper) < 32) {
            throw new \RuntimeException('Instance credential pepper is not configured.');
        }

        return ['id' => $credentialId, 'secret' => $credentialId.'.'.$secret, 'hash' => hash_hmac('sha256', $secret, $pepper)];
    }
}
