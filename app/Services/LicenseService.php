<?php

namespace App\Services;

use App\Exceptions\LicenseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;

class LicenseService
{
    public function __construct(
        private readonly ActivationKeyFactory $keys,
        private readonly AuditWriter $audit,
        private readonly LicenseTokenSigner $signer,
    ) {}

    public function issue(array $data, string $idempotencyKey, ?string $adminId = null, ?string $membershipId = null, bool $allowOwnerGrant = false): array
    {
        $email = $this->canonicalEmail($data['email']);
        $startsAt = CarbonImmutable::parse($data['starts_at'] ?? now('UTC'), 'UTC');
        $expiresAt = CarbonImmutable::parse($data['expires_at'], 'UTC');
        if ($expiresAt->lessThanOrEqualTo($startsAt)) {
            throw new LicenseException('INVALID_LICENSE_TERM', 'The expiry must be after the start date.', 422);
        }

        if (! in_array($data['type'], ['paid', 'trial'], true)) {
            throw new LicenseException('INVALID_LICENSE_TYPE', 'Choose a valid license type.', 422);
        }

        $pepper = (string) config('license.idempotency_pepper');
        if (strlen($pepper) < 32 || strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 128) {
            throw new LicenseException('INVALID_IDEMPOTENCY_KEY', 'A valid Idempotency-Key header is required.', 400);
        }

        $idempotencyHash = hash_hmac('sha256', $idempotencyKey, $pepper);
        $requestFingerprint = hash('sha256', json_encode([
            'instance_id' => $data['instance_id'], 'email' => $email, 'type' => $data['type'],
            'starts_at' => $startsAt->format('Y-m-d H:i:s.u'), 'expires_at' => $expiresAt->format('Y-m-d H:i:s.u'),
        ], JSON_THROW_ON_ERROR));

        $result = DB::transaction(function () use ($data, $email, $startsAt, $expiresAt, $adminId, $membershipId, $allowOwnerGrant, $idempotencyHash, $requestFingerprint): array {
            $scope = 'license.issue';
            $idemQuery = DB::table('idempotency_records')->where('operation_scope', $scope)->where('idempotency_key_hash', $idempotencyHash);
            $adminId ? $idemQuery->where('admin_user_id', $adminId) : $idemQuery->where('customer_admin_membership_id', $membershipId);
            $existing = $idemQuery->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->request_fingerprint, $requestFingerprint)) {
                    throw new LicenseException('IDEMPOTENCY_KEY_REUSED', 'This idempotency key was used with different request data.', 409);
                }

                return ['license_id' => $existing->resource_id, 'replay' => true, 'key' => null, 'key_id' => null];
            }

            $instance = DB::table('instances')->where('instance_id', $data['instance_id'])->first();
            if (! $instance || $instance->status !== 'active') {
                throw new LicenseException('INVALID_INSTANCE', 'Select an active managed instance.', 422);
            }

            $company = DB::table('customer_companies')->where('id', $instance->customer_company_id)->first();
            if (! $company || $company->status !== 'active') {
                throw new LicenseException('COMPANY_UNAVAILABLE', 'The company is not active.', 409);
            }
            if ($membershipId) {
                $membership = DB::table('customer_admin_memberships')->where('id', $membershipId)
                    ->where('company_id', $company->id)->where('status', 'active')->where('is_super_admin', true)->first();
                if (! $membership) {
                    throw new LicenseException('TENANT_ACCESS_DENIED', 'The authenticated administrator does not belong to this company.', 403);
                }
            }

            $balance = DB::table('company_entitlement_balances')->where('company_id', $company->id)->lockForUpdate()->first();
            if (! $balance) {
                throw new LicenseException('ENTITLEMENT_BALANCE_MISSING', 'The company entitlement balance is not initialized.', 409);
            }

            $existingLicense = DB::table('licenses')->where('instance_id', $instance->id)->where('login_email', $email)->exists();
            if ($existingLicense) {
                throw new LicenseException('LICENSE_EXISTS', 'A license binding already exists for this email and instance.', 409);
            }

            if ($data['type'] === 'trial' && DB::table('licenses as l')
                ->join('license_terms as t', 't.license_id', '=', 'l.id')
                ->where('l.instance_id', $instance->id)->where('l.login_email', $email)
                ->where('t.license_type', 'trial')->exists()) {
                throw new LicenseException('TRIAL_ALREADY_USED', 'This account has already used its trial.', 409);
            }

            $id = (string) Str::uuid();
            $keyId = (string) Str::uuid();
            $key = $this->keys->generate();
            $masked = $this->keys->mask($key);
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            $available = (int) $balance->entitled_seats - (int) $balance->allocated_seats;

            if ($available < 1) {
                if (! $allowOwnerGrant) {
                    throw new LicenseException('LICENSE_CAPACITY_EXCEEDED', 'No license seats are available.', 409);
                }

                $grantId = (string) Str::uuid();
                $operationKey = 'direct-issue:'.$id;
                DB::table('entitlement_ledger')->insert([
                    'id' => $grantId, 'company_id' => $company->id, 'actor_admin_user_id' => $adminId,
                    'source_type' => 'owner_grant', 'source_operation_key' => $operationKey,
                    'quantity_delta' => 1, 'valid_from' => $now,
                    'reason' => trim((string) ($data['reason'] ?? 'Direct staff license issue')),
                    'created_at' => $now,
                ]);
                DB::table('company_entitlement_balances')->where('company_id', $company->id)->update([
                    'entitled_seats' => DB::raw('entitled_seats + 1'), 'revision' => DB::raw('revision + 1'), 'updated_at' => $now,
                ]);
                $balance->entitled_seats++;
                $this->audit->record('entitlement.owner_grant.direct_issue', [
                    'admin_id' => $adminId, 'company_id' => $company->id, 'ledger_id' => $grantId,
                    'reason' => $data['reason'] ?? 'Direct staff license issue', 'summary' => ['quantity_delta' => 1],
                ]);
            }

            DB::table('licenses')->insert([
                'id' => $id, 'customer_company_id' => $company->id, 'instance_id' => $instance->id,
                'login_email' => $email, 'status' => 'pending', 'internal_note' => $data['note'] ?? null,
                'created_by_admin_user_id' => $adminId, 'issued_by_customer_admin_membership_id' => $membershipId,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('license_terms')->insert([
                'id' => (string) Str::uuid(), 'license_id' => $id, 'term_number' => 1,
                'license_type' => $data['type'], 'starts_at' => $startsAt->format('Y-m-d H:i:s.u'),
                'expires_at' => $expiresAt->format('Y-m-d H:i:s.u'), 'is_current' => true,
                'created_by_admin_user_id' => $adminId, 'created_at' => $now,
            ]);
            DB::table('seat_allocations')->insert([
                'id' => (string) Str::uuid(), 'company_id' => $company->id, 'license_id' => $id,
                'status' => 'reserved', 'quantity' => 1, 'allocated_by_customer_admin_membership_id' => $membershipId,
                'allocated_by_admin_user_id' => $adminId, 'allocated_at' => $now,
            ]);
            DB::table('company_entitlement_balances')->where('company_id', $company->id)->update([
                'allocated_seats' => DB::raw('allocated_seats + 1'), 'revision' => DB::raw('revision + 1'), 'updated_at' => $now,
            ]);
            DB::table('activation_keys')->insert([
                'id' => $keyId, 'license_id' => $id, 'key_hmac' => $this->keys->digest($key), 'pepper_version' => 'v1',
                'display_prefix' => $masked['prefix'], 'display_suffix' => $masked['suffix'], 'status' => 'issued',
                'issued_at' => $now, 'created_at' => $now,
            ]);
            DB::table('activation_key_deliveries')->insert([
                'id' => (string) Str::uuid(), 'activation_key_id' => $keyId, 'recipient_email' => $email,
                'delivery_status' => 'queued', 'queued_at' => $now,
            ]);

            DB::table('idempotency_records')->insert([
                'id' => (string) Str::uuid(), 'admin_user_id' => $adminId, 'customer_admin_membership_id' => $membershipId,
                'operation_scope' => $scope, 'idempotency_key_hash' => $idempotencyHash,
                'request_fingerprint' => $requestFingerprint, 'resource_type' => 'license', 'resource_id' => $id,
                'outcome_code' => 'ISSUED', 'created_at' => $now, 'expires_at' => now('UTC')->addDay()->format('Y-m-d H:i:s.u'),
            ]);

            $this->audit->record('license.issue', [
                'admin_id' => $adminId, 'actor_kind' => $membershipId ? 'tenant_admin' : 'admin',
                'membership_id' => $membershipId, 'company_id' => $company->id, 'instance_id' => $instance->id,
                'license_id' => $id, 'reason' => $data['reason'] ?? null,
                'summary' => ['email' => $email, 'type' => $data['type'], 'status' => 'pending'],
            ]);

            return ['license_id' => $id, 'replay' => false, 'key' => $key, 'key_id' => $keyId, 'prefix' => $masked['prefix'], 'suffix' => $masked['suffix']];
        }, attempts: 3);

        $result['delivery'] = $result['replay']
            ? 'replay'
            : $this->deliverKey($result['key_id'], $result['license_id'], $data['email'], $result['key'], $adminId, $membershipId);

        unset($result['key'], $result['key_id']);

        return $result;
    }

    public function lookup(string $instanceUuid, string $email): array
    {
        $license = $this->licenseForIdentity($instanceUuid, $email);
        if (! $license) {
            return ['state' => 'none'];
        }
        $term = $this->currentTerm($license->id);
        if ($term && now('UTC')->gte($term->expires_at)) {
            return ['state' => 'expired', 'token' => $this->tokenFor($license, $email, 'expired')];
        }
        if ($license->status === 'pending') {
            return ['state' => 'pending'];
        }
        if ($license->status !== 'active') {
            return ['state' => $license->status, 'token' => $this->tokenFor($license, $email)];
        }

        if (! $term || now('UTC')->lt($term->starts_at) || now('UTC')->gte($term->expires_at)) {
            return ['state' => 'expired', 'token' => $this->tokenFor($license, $email, 'expired')];
        }

        return ['state' => 'active', 'token' => $this->tokenFor($license, $email)];
    }

    public function activate(string $instanceUuid, string $email, string $rawKey): string
    {
        $canonical = $this->canonicalEmail($email);
        $digest = $this->keys->digest($rawKey);
        $this->assertActivationNotLocked($instanceUuid, $canonical);

        try {
            return DB::transaction(function () use ($instanceUuid, $canonical, $digest): string {
            $license = DB::table('licenses')->where('instance_id', $instanceUuid)->where('login_email', $canonical)->lockForUpdate()->first();
            if (! $license) {
                throw new LicenseException('INVALID_KEY', 'The activation key is invalid.', 400);
            }
            $key = DB::table('activation_keys')->where('license_id', $license->id)->whereIn('status', ['issued', 'activated'])->orderByDesc('issued_at')->lockForUpdate()->first();
            if (! $key || ! hash_equals($key->key_hmac, $digest)) {
                throw new LicenseException('INVALID_KEY', 'The activation key is invalid.', 400);
            }

            if ($key->status === 'activated' && $license->status === 'active') {
                $term = $this->currentTerm($license->id);
                if (! $term || now('UTC')->gte($term->expires_at)) {
                    throw new LicenseException('INVALID_KEY', 'The activation key is invalid.', 400);
                }
                return $this->signer->sign($this->tokenClaims($license, $canonical, $term, 'active'));
            }
            if ($key->status !== 'issued') {
                throw new LicenseException('INVALID_KEY', 'The activation key is invalid.', 400);
            }

            $term = $this->currentTerm($license->id);
            if ($license->status !== 'pending' || ! $term || now('UTC')->lt($term->starts_at) || now('UTC')->gte($term->expires_at)) {
                throw new LicenseException('INVALID_KEY', 'The activation key is invalid.', 400);
            }

            $token = $this->signer->sign($this->tokenClaims($license, $canonical, $term, 'active'));
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            DB::table('activation_keys')->where('id', $key->id)->update(['status' => 'activated', 'activated_at' => $now]);
            DB::table('licenses')->where('id', $license->id)->update(['status' => 'active', 'activated_at' => $now, 'updated_at' => $now]);
            DB::table('seat_allocations')->where('license_id', $license->id)->where('status', 'reserved')->update(['status' => 'assigned']);
            DB::table('activation_key_deliveries')->where('activation_key_id', $key->id)->where('delivery_status', 'sent')->update(['delivery_status' => 'delivered', 'delivered_at' => $now]);
            $this->clearActivationFailures($instanceUuid, $canonical);
            $this->audit->record('license.activate', ['actor_kind' => 'instance', 'company_id' => $license->customer_company_id, 'instance_id' => $instanceUuid, 'license_id' => $license->id]);

                return $token;
            }, attempts: 3);
        } catch (LicenseException $error) {
            if ($error->errorCode === 'INVALID_KEY') {
                $this->recordActivationFailure($instanceUuid, $canonical);
            }
            throw $error;
        }
    }

    public function refresh(string $instanceUuid, string $email): string
    {
        $canonical = $this->canonicalEmail($email);
        $license = $this->licenseForIdentity($instanceUuid, $canonical);
        if (! $license) {
            throw new LicenseException('LICENSE_NOT_FOUND', 'No license exists for this account.', 404);
        }

        return $this->tokenFor($license, $canonical);
    }

    public function releasePending(string $licenseId, string $reason, ?string $adminId = null, ?string $membershipId = null): void
    {
        DB::transaction(function () use ($licenseId, $reason, $adminId, $membershipId): void {
            $license = DB::table('licenses')->where('id', $licenseId)->lockForUpdate()->first();
            if (! $license || $license->status !== 'pending') {
                throw new LicenseException('INVALID_LICENSE_STATE', 'Only a pending license can be released.', 409);
            }

            $allocation = DB::table('seat_allocations')->where('license_id', $licenseId)->lockForUpdate()->first();
            if ($allocation && in_array($allocation->status, ['reserved', 'assigned'], true)) {
                DB::table('seat_allocations')->where('id', $allocation->id)->update(['status' => 'released', 'released_at' => now('UTC'), 'release_reason' => $reason]);
                DB::table('company_entitlement_balances')->where('company_id', $license->customer_company_id)->update([
                    'allocated_seats' => DB::raw('allocated_seats - 1'), 'revision' => DB::raw('revision + 1'), 'updated_at' => now('UTC'),
                ]);
            }
            DB::table('activation_keys')->where('license_id', $licenseId)->where('status', 'issued')->update(['status' => 'revoked', 'revoked_at' => now('UTC')]);
            DB::table('activation_key_deliveries')->whereIn('activation_key_id', function ($query) use ($licenseId): void {
                $query->select('id')->from('activation_keys')->where('license_id', $licenseId);
            })->where('delivery_status', 'queued')->update([
                'delivery_status' => 'failed', 'failed_at' => now('UTC'), 'safe_failure_code' => 'LICENSE_REVOKED',
                'encrypted_key_payload' => null, 'payload_expires_at' => null,
            ]);
            DB::table('licenses')->where('id', $licenseId)->update(['status' => 'revoked', 'revoked_at' => now('UTC'), 'updated_at' => now('UTC')]);
            $this->audit->record('license.revoke', ['admin_id' => $adminId, 'actor_kind' => $membershipId ? 'tenant_admin' : 'admin', 'membership_id' => $membershipId, 'company_id' => $license->customer_company_id, 'instance_id' => $license->instance_id, 'license_id' => $licenseId, 'reason' => $reason]);
        }, attempts: 3);
    }

    public function changeState(string $licenseId, string $status, string $reason, ?string $adminId = null, ?string $membershipId = null): void
    {
        if (! in_array($status, ['active', 'suspended', 'revoked'], true) || trim($reason) === '') {
            throw new LicenseException('INVALID_LICENSE_STATE', 'Choose a valid status and provide a reason.', 422);
        }

        DB::transaction(function () use ($licenseId, $status, $reason, $adminId, $membershipId): void {
            $license = DB::table('licenses')->where('id', $licenseId)->lockForUpdate()->first();
            if (! $license || $license->status === 'revoked' || ($status === 'active' && ! in_array($license->status, ['pending', 'suspended'], true)) || ($status === 'suspended' && ! in_array($license->status, ['pending', 'active'], true)) || ($status === 'revoked' && ! in_array($license->status, ['pending', 'active', 'suspended'], true))) {
                throw new LicenseException('INVALID_LICENSE_STATE', 'This license cannot be changed.', 409);
            }
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            if ($status === 'active') {
                $term = DB::table('license_terms')->where('license_id', $licenseId)->where('is_current', true)->lockForUpdate()->first();
                if (! $term || now('UTC')->lt($term->starts_at) || now('UTC')->gte($term->expires_at)) {
                    throw new LicenseException('INVALID_LICENSE_TERM', 'Only a license within its current term can be activated.', 409);
                }
                $allocation = DB::table('seat_allocations')->where('license_id', $licenseId)->whereIn('status', ['reserved', 'assigned'])->lockForUpdate()->first();
                if (! $allocation) {
                    throw new LicenseException('SEAT_NOT_ALLOCATED', 'This license has no reserved seat and cannot be activated.', 409);
                }
                DB::table('seat_allocations')->where('id', $allocation->id)->update(['status' => 'assigned']);
                DB::table('activation_keys')->where('license_id', $licenseId)->where('status', 'issued')->update(['status' => 'activated', 'activated_at' => $now]);
                DB::table('activation_key_deliveries')->whereIn('activation_key_id', function ($query) use ($licenseId): void {
                    $query->select('id')->from('activation_keys')->where('license_id', $licenseId);
                })->where('delivery_status', 'queued')->update([
                    'delivery_status' => 'failed', 'failed_at' => $now, 'safe_failure_code' => 'ADMIN_ACTIVATED',
                    'encrypted_key_payload' => null, 'payload_expires_at' => null,
                ]);
                DB::table('licenses')->where('id', $licenseId)->update([
                    'status' => 'active', 'activated_at' => $license->activated_at ?: $now, 'suspended_at' => null, 'updated_at' => $now,
                ]);
            } else {
                DB::table('licenses')->where('id', $licenseId)->update([
                    'status' => $status,
                    'suspended_at' => $status === 'suspended' ? $now : null,
                    'revoked_at' => $status === 'revoked' ? $now : null,
                    'updated_at' => $now,
                ]);
            }
            if ($status === 'revoked') {
                DB::table('activation_keys')->where('license_id', $licenseId)->whereIn('status', ['issued', 'activated'])->update(['status' => 'revoked', 'revoked_at' => $now]);
                DB::table('activation_key_deliveries')->whereIn('activation_key_id', function ($query) use ($licenseId): void {
                    $query->select('id')->from('activation_keys')->where('license_id', $licenseId);
                })->where('delivery_status', 'queued')->update([
                    'delivery_status' => 'failed', 'failed_at' => $now, 'safe_failure_code' => 'LICENSE_REVOKED',
                    'encrypted_key_payload' => null, 'payload_expires_at' => null,
                ]);
                $allocation = DB::table('seat_allocations')->where('license_id', $licenseId)->whereIn('status', ['reserved', 'assigned'])->lockForUpdate()->first();
                if ($allocation) {
                    DB::table('seat_allocations')->where('id', $allocation->id)->update(['status' => 'released', 'released_at' => $now, 'release_reason' => $reason]);
                    DB::table('company_entitlement_balances')->where('company_id', $license->customer_company_id)->update([
                        'allocated_seats' => DB::raw('allocated_seats - 1'), 'revision' => DB::raw('revision + 1'), 'updated_at' => $now,
                    ]);
                }
            }
            $this->audit->record($status === 'active' ? 'license.admin_activate' : 'license.'.$status, [
                'admin_id' => $adminId, 'actor_kind' => $membershipId ? 'tenant_admin' : 'admin', 'membership_id' => $membershipId,
                'company_id' => $license->customer_company_id, 'instance_id' => $license->instance_id,
                'license_id' => $licenseId, 'reason' => $reason, 'summary' => ['status' => $status, 'admin_override' => $status === 'active'],
            ]);
        }, attempts: 3);
    }

    public function reassign(string $licenseId, string $replacementEmail, string $reason, ?string $adminId = null, ?string $membershipId = null): array
    {
        $email = $this->canonicalEmail($replacementEmail);
        if (trim($reason) === '') {
            throw new LicenseException('REASON_REQUIRED', 'A reason is required.', 422);
        }

        $result = DB::transaction(function () use ($licenseId, $email, $reason, $adminId, $membershipId): array {
            $source = DB::table('licenses')->where('id', $licenseId)->lockForUpdate()->first();
            $setting = DB::table('platform_security_settings')->lockForUpdate()->first();
            if (! $source || $source->status !== 'active' || ! $setting?->allow_license_reassignment) {
                throw new LicenseException('REASSIGNMENT_DISABLED', 'License reassignment is not available.', 409);
            }
            $term = $this->currentTerm($source->id);
            if (! $term || now('UTC')->gte($term->expires_at)) {
                throw new LicenseException('LICENSE_EXPIRED', 'An expired license cannot be reassigned.', 409);
            }
            if (DB::table('licenses')->where('instance_id', $source->instance_id)->where('login_email', $email)->exists()) {
                throw new LicenseException('LICENSE_EXISTS', 'A license binding already exists for this email and instance.', 409);
            }

            $balance = DB::table('company_entitlement_balances')->where('company_id', $source->customer_company_id)->lockForUpdate()->first();
            $allocation = DB::table('seat_allocations')->where('license_id', $source->id)->whereIn('status', ['reserved', 'assigned'])->lockForUpdate()->first();
            if (! $balance || ! $allocation) {
                throw new LicenseException('SEAT_ALLOCATION_MISSING', 'The source license has no active seat allocation.', 409);
            }

            $now = now('UTC')->format('Y-m-d H:i:s.u');
            $targetId = (string) Str::uuid();
            $targetKeyId = (string) Str::uuid();
            $transferId = (string) Str::uuid();
            $plainKey = $this->keys->generate();
            $masked = $this->keys->mask($plainKey);

            DB::table('licenses')->where('id', $source->id)->update(['status' => 'revoked', 'revoked_at' => $now, 'updated_at' => $now]);
            DB::table('activation_keys')->where('license_id', $source->id)->whereIn('status', ['issued', 'activated'])->update(['status' => 'revoked', 'revoked_at' => $now]);
            DB::table('activation_key_deliveries')->whereIn('activation_key_id', function ($query) use ($source): void {
                $query->select('id')->from('activation_keys')->where('license_id', $source->id);
            })->where('delivery_status', 'queued')->update([
                'delivery_status' => 'failed', 'failed_at' => $now, 'safe_failure_code' => 'LICENSE_REASSIGNED',
                'encrypted_key_payload' => null, 'payload_expires_at' => null,
            ]);
            DB::table('seat_allocations')->where('id', $allocation->id)->update(['status' => 'released', 'released_at' => $now, 'release_reason' => 'reassigned: '.$reason]);

            DB::table('licenses')->insert([
                'id' => $targetId, 'customer_company_id' => $source->customer_company_id, 'instance_id' => $source->instance_id,
                'login_email' => $email, 'status' => 'pending', 'created_by_admin_user_id' => $adminId,
                'issued_by_customer_admin_membership_id' => $membershipId, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('license_terms')->insert([
                'id' => (string) Str::uuid(), 'license_id' => $targetId, 'term_number' => 1,
                'license_type' => $term->license_type, 'starts_at' => $now, 'expires_at' => $term->expires_at,
                'is_current' => true, 'created_by_admin_user_id' => $adminId, 'created_at' => $now,
            ]);
            DB::table('seat_allocations')->insert([
                'id' => (string) Str::uuid(), 'company_id' => $source->customer_company_id, 'license_id' => $targetId,
                'status' => 'reserved', 'quantity' => 1, 'allocated_by_customer_admin_membership_id' => $membershipId,
                'allocated_by_admin_user_id' => $adminId, 'allocated_at' => $now,
            ]);
            DB::table('activation_keys')->insert([
                'id' => $targetKeyId, 'license_id' => $targetId, 'key_hmac' => $this->keys->digest($plainKey),
                'pepper_version' => 'v1', 'display_prefix' => $masked['prefix'], 'display_suffix' => $masked['suffix'],
                'status' => 'issued', 'issued_at' => $now, 'created_at' => $now,
            ]);
            DB::table('activation_key_deliveries')->insert([
                'id' => (string) Str::uuid(), 'activation_key_id' => $targetKeyId, 'recipient_email' => $email,
                'delivery_status' => 'queued', 'queued_at' => $now,
            ]);
            DB::table('license_transfer_events')->insert([
                'id' => $transferId, 'company_id' => $source->customer_company_id, 'source_license_id' => $source->id,
                'target_license_id' => $targetId, 'actor_customer_admin_membership_id' => $membershipId,
                'changed_by_admin_user_id' => $adminId, 'carried_expiry_at' => $term->expires_at,
                'reason' => $reason, 'transferred_at' => $now,
            ]);
            DB::table('company_entitlement_balances')->where('company_id', $source->customer_company_id)->update([
                'revision' => DB::raw('revision + 1'), 'updated_at' => $now,
            ]);
            $this->audit->record('license.reassign', [
                'admin_id' => $adminId, 'actor_kind' => $membershipId ? 'tenant_admin' : 'admin',
                'membership_id' => $membershipId, 'company_id' => $source->customer_company_id,
                'instance_id' => $source->instance_id, 'license_id' => $source->id, 'reason' => $reason,
                'summary' => ['target_license_id' => $targetId, 'replacement_email' => $email, 'expires_at' => $term->expires_at],
            ]);

            return ['license_id' => $targetId, 'key_id' => $targetKeyId, 'key' => $plainKey];
        }, attempts: 3);

        $result['delivery'] = $this->deliverKey($result['key_id'], $result['license_id'], $email, $result['key'], $adminId, $membershipId);
        unset($result['key'], $result['key_id']);
        return $result;
    }

    public function reissuePendingKey(string $licenseId, string $reason, ?string $adminId = null, ?string $membershipId = null): array
    {
        if (trim($reason) === '') {
            throw new LicenseException('REASON_REQUIRED', 'A reason is required.', 422);
        }
        $result = DB::transaction(function () use ($licenseId, $reason, $adminId, $membershipId): array {
            $license = DB::table('licenses')->where('id', $licenseId)->lockForUpdate()->first();
            if (! $license || $license->status !== 'pending') {
                throw new LicenseException('INVALID_LICENSE_STATE', 'Only a pending license can receive a replacement key.', 409);
            }
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            DB::table('activation_keys')->where('license_id', $licenseId)->where('status', 'issued')->update(['status' => 'revoked', 'revoked_at' => $now]);
            DB::table('activation_key_deliveries')->whereIn('activation_key_id', function ($query) use ($licenseId): void {
                $query->select('id')->from('activation_keys')->where('license_id', $licenseId);
            })->where('delivery_status', 'queued')->update([
                'delivery_status' => 'failed', 'failed_at' => $now, 'safe_failure_code' => 'KEY_REPLACED',
                'encrypted_key_payload' => null, 'payload_expires_at' => null,
            ]);
            $keyId = (string) Str::uuid();
            $key = $this->keys->generate();
            $masked = $this->keys->mask($key);
            DB::table('activation_keys')->insert([
                'id' => $keyId, 'license_id' => $licenseId, 'key_hmac' => $this->keys->digest($key),
                'pepper_version' => 'v1', 'display_prefix' => $masked['prefix'], 'display_suffix' => $masked['suffix'],
                'status' => 'issued', 'issued_at' => $now, 'created_at' => $now,
            ]);
            DB::table('activation_key_deliveries')->insert([
                'id' => (string) Str::uuid(), 'activation_key_id' => $keyId, 'recipient_email' => $license->login_email,
                'delivery_status' => 'queued', 'queued_at' => $now,
            ]);
            $this->audit->record('activation_key.reissue', [
                'admin_id' => $adminId, 'actor_kind' => $membershipId ? 'tenant_admin' : 'admin', 'membership_id' => $membershipId,
                'company_id' => $license->customer_company_id, 'instance_id' => $license->instance_id,
                'license_id' => $licenseId, 'reason' => $reason,
            ]);
            return ['key_id' => $keyId, 'key' => $key, 'email' => $license->login_email];
        }, attempts: 3);
        $delivery = $this->deliverKey($result['key_id'], $licenseId, $result['email'], $result['key'], $adminId, $membershipId);
        return ['license_id' => $licenseId, 'delivery' => $delivery];
    }

    public function flushQueuedActivationEmails(?string $adminId = null): array
    {
        $queued = DB::table('activation_key_deliveries as d')->join('activation_keys as k', 'k.id', '=', 'd.activation_key_id')->join('licenses as l', 'l.id', '=', 'k.license_id')
            ->where('d.delivery_status', 'queued')->whereNotNull('d.encrypted_key_payload')
            ->where('d.payload_expires_at', '>', now('UTC'))->where('k.status', 'issued')->where('l.status', 'pending')
            ->select('d.activation_key_id', 'd.recipient_email', 'd.encrypted_key_payload', 'k.license_id')->orderBy('d.queued_at')->limit(100)->get();
        $sent = 0;
        $failed = 0;
        foreach ($queued as $delivery) {
            try {
                $key = Crypt::decryptString($delivery->encrypted_key_payload);
                $this->deliverKey($delivery->activation_key_id, $delivery->license_id, $delivery->recipient_email, $key, $adminId, null);
                $sent++;
            } catch (\Throwable) {
                DB::transaction(function () use ($delivery, $adminId): void {
                    $now = now('UTC')->format('Y-m-d H:i:s.u');
                    DB::table('activation_keys')->where('id', $delivery->activation_key_id)->where('status', 'issued')->update(['status' => 'revoked', 'revoked_at' => $now]);
                    $updated = DB::table('activation_key_deliveries')->where('activation_key_id', $delivery->activation_key_id)->where('delivery_status', 'queued')->update([
                        'delivery_status' => 'failed', 'failed_at' => $now, 'safe_failure_code' => 'QUEUED_KEY_UNREADABLE',
                        'encrypted_key_payload' => null, 'payload_expires_at' => null,
                    ]);
                    if ($updated) {
                        $license = DB::table('licenses')->where('id', $delivery->license_id)->first();
                        $this->audit->record('activation_key.delivery_failed', [
                            'admin_id' => $adminId, 'actor_kind' => 'admin', 'company_id' => $license?->customer_company_id,
                            'instance_id' => $license?->instance_id, 'license_id' => $delivery->license_id,
                            'outcome' => 'failure', 'summary' => ['failure_code' => 'QUEUED_KEY_UNREADABLE'],
                        ]);
                    }
                });
                $failed++;
            }
        }

        $expired = DB::table('activation_key_deliveries as d')->join('activation_keys as k', 'k.id', '=', 'd.activation_key_id')
            ->where('d.delivery_status', 'queued')->whereNotNull('d.encrypted_key_payload')
            ->where('d.payload_expires_at', '<=', now('UTC'))->where('k.status', 'issued')
            ->select('d.activation_key_id', 'k.license_id')->limit(500)->get();
        foreach ($expired as $delivery) {
            DB::transaction(function () use ($delivery): void {
                $now = now('UTC')->format('Y-m-d H:i:s.u');
                DB::table('activation_keys')->where('id', $delivery->activation_key_id)->where('status', 'issued')->update(['status' => 'revoked', 'revoked_at' => $now]);
                DB::table('activation_key_deliveries')->where('activation_key_id', $delivery->activation_key_id)->where('delivery_status', 'queued')->update([
                    'delivery_status' => 'failed', 'failed_at' => $now, 'safe_failure_code' => 'QUEUED_KEY_EXPIRED', 'encrypted_key_payload' => null, 'payload_expires_at' => null,
                ]);
            });
        }

        return ['sent' => $sent, 'failed' => $failed, 'expired' => $expired->count()];
    }

    private function deliverKey(string $keyId, string $licenseId, string $recipient, string $plainKey, ?string $adminId, ?string $membershipId): string
    {
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        try {
            $emailEnabled = (bool) DB::table('platform_security_settings')->where('id', 1)->value('activation_email_enabled');
            if (! $emailEnabled) {
                DB::table('activation_key_deliveries')->where('activation_key_id', $keyId)->where('delivery_status', 'queued')->update([
                    'encrypted_key_payload' => Crypt::encryptString($plainKey), 'payload_expires_at' => now('UTC')->addDay()->format('Y-m-d H:i:s.u'),
                ]);
                return 'queued';
            }
            if (in_array(config('mail.default'), ['log', 'array'], true)) {
                throw new \RuntimeException('The configured mailer does not deliver activation keys. Configure a private mail transport.');
            }
            Mail::raw("Your GMS license activation key is:\n\n{$plainKey}\n\nThis key can only be activated once for your account and managed instance. If you did not request it, contact your company administrator.", function ($message) use ($recipient): void {
                $message->to($recipient)->subject('Your GMS license activation key');
            });
            DB::table('activation_key_deliveries')->where('activation_key_id', $keyId)->update([
                'provider_code' => config('mail.default'), 'delivery_status' => 'sent', 'sent_at' => $now,
                'encrypted_key_payload' => null, 'payload_expires_at' => null,
            ]);
            return 'sent';
        } catch (\Throwable $error) {
            DB::transaction(function () use ($keyId, $licenseId, $error, $now, $adminId, $membershipId): void {
                DB::table('activation_keys')->where('id', $keyId)->where('status', 'issued')->update(['status' => 'revoked', 'revoked_at' => $now]);
                DB::table('activation_key_deliveries')->where('activation_key_id', $keyId)->update([
                    'delivery_status' => 'failed', 'failed_at' => $now, 'safe_failure_code' => 'MAIL_TRANSPORT_FAILED',
                    'encrypted_key_payload' => null, 'payload_expires_at' => null,
                ]);
                $license = DB::table('licenses')->where('id', $licenseId)->first();
                $this->audit->record('activation_key.delivery_failed', [
                    'admin_id' => $adminId, 'actor_kind' => $membershipId ? 'tenant_admin' : 'admin', 'membership_id' => $membershipId,
                    'company_id' => $license?->customer_company_id, 'instance_id' => $license?->instance_id,
                    'license_id' => $licenseId, 'outcome' => 'failure', 'summary' => ['failure_code' => 'MAIL_TRANSPORT_FAILED'],
                ]);
            });
            report($error);
            throw new LicenseException('KEY_DELIVERY_FAILED', 'The key email could not be delivered. Reissue a new key after checking mail settings.', 503);
        } finally {
            if (function_exists('sodium_memzero')) {
                sodium_memzero($plainKey);
            }
        }
    }

    private function licenseForIdentity(string $instanceUuid, string $email): ?object
    {
        return DB::table('licenses')->where('instance_id', $instanceUuid)->where('login_email', $this->canonicalEmail($email))->first();
    }

    private function currentTerm(string $licenseId): ?object
    {
        return DB::table('license_terms')->where('license_id', $licenseId)->where('is_current', true)->first();
    }

    private function tokenFor(object $license, string $email, ?string $overrideStatus = null): string
    {
        $term = $this->currentTerm($license->id);
        $status = $overrideStatus ?? $license->status;
        if ($term && now('UTC')->gte($term->expires_at)) {
            $status = 'expired';
        }

        return $this->signer->sign($this->tokenClaims($license, $email, $term, $status));
    }

    private function tokenClaims(object $license, string $email, ?object $term, string $status): array
    {
        $issuedAt = time();

        return [
            'sub' => $email,
            'instance' => DB::table('instances')->where('id', $license->instance_id)->value('instance_id'),
            'type' => $term?->license_type ?? 'paid',
            'status' => $status,
            'license_expires_at' => $term?->expires_at ? strtotime($term->expires_at.' UTC') : null,
            'iat' => $issuedAt,
            'exp' => $issuedAt + (int) config('license.token_ttl_seconds'),
        ];
    }

    private function canonicalEmail(string $email): string
    {
        $canonical = mb_strtolower(trim($email));
        if (! filter_var($canonical, FILTER_VALIDATE_EMAIL)) {
            throw new LicenseException('INVALID_EMAIL', 'Enter a valid login email.', 422);
        }

        return $canonical;
    }

    private function activationBucket(string $instanceUuid, string $email): ?string
    {
        $pepper = (string) config('license.rate_limit_pepper');
        if (strlen($pepper) < 32) {
            return null;
        }
        return hash_hmac('sha256', $instanceUuid.'|'.$email, $pepper);
    }

    private function assertActivationNotLocked(string $instanceUuid, string $email): void
    {
        $bucket = $this->activationBucket($instanceUuid, $email);
        if (! $bucket) {
            throw new LicenseException('SERVICE_UNAVAILABLE', 'Activation rate limiting is not configured.', 503);
        }
        $row = DB::table('activation_rate_buckets')->where('bucket_hash', $bucket)->first();
        if ($row && $row->locked_until && now('UTC')->lt($row->locked_until)) {
            throw new LicenseException('RATE_LIMITED', 'Too many activation attempts. Try again later.', 429);
        }
    }

    private function recordActivationFailure(string $instanceUuid, string $email): void
    {
        $bucket = $this->activationBucket($instanceUuid, $email);
        if (! $bucket) {
            return;
        }
        DB::transaction(function () use ($bucket, $instanceUuid): void {
            $now = now('UTC');
            $row = DB::table('activation_rate_buckets')->where('bucket_hash', $bucket)->lockForUpdate()->first();
            if (! $row) {
                DB::table('activation_rate_buckets')->insert([
                    'bucket_hash' => $bucket, 'instance_id' => $instanceUuid, 'failed_attempts' => 1,
                    'window_started_at' => $now, 'expires_at' => $now->copy()->addDay(),
                ]);
                return;
            }

            $withinWindow = $now->lt(CarbonImmutable::parse($row->window_started_at, 'UTC')->addMinute());
            $attempts = $withinWindow ? (int) $row->failed_attempts + 1 : 1;
            DB::table('activation_rate_buckets')->where('bucket_hash', $bucket)->update([
                'failed_attempts' => $attempts,
                'window_started_at' => $withinWindow ? $row->window_started_at : $now,
                'locked_until' => $attempts >= 3 ? $now->copy()->addMinute() : null,
                'expires_at' => $now->copy()->addDay(),
            ]);
        });
    }

    private function clearActivationFailures(string $instanceUuid, string $email): void
    {
        $bucket = $this->activationBucket($instanceUuid, $email);
        if ($bucket) {
            DB::table('activation_rate_buckets')->where('bucket_hash', $bucket)->delete();
        }
    }
}
