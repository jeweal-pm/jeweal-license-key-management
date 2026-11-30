<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\LicenseException;
use App\Http\Controllers\Controller;
use App\Services\AuditWriter;
use App\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TenantPortalController extends Controller
{
    public function __construct(private readonly LicenseService $licenses, private readonly AuditWriter $audit) {}

    public function balance(Request $request): JsonResponse
    {
        $companyId = $request->attributes->get('tenant_company_id');
        $balance = DB::table('company_entitlement_balances')->where('company_id', $companyId)->first();

        return response()->json([
            'granted' => (int) ($balance->entitled_seats ?? 0),
            'reserved' => DB::table('seat_allocations')->where('company_id', $companyId)->where('status', 'reserved')->sum('quantity'),
            'assigned' => DB::table('seat_allocations')->where('company_id', $companyId)->where('status', 'assigned')->sum('quantity'),
            'available' => max(0, (int) ($balance->entitled_seats ?? 0) - (int) ($balance->allocated_seats ?? 0)),
            'pending_orders' => DB::table('purchase_orders')->where('company_id', $companyId)->whereIn('status', ['submitted', 'payment_review', 'awaiting_payment'])->count(),
        ]);
    }

    public function licenses(Request $request): JsonResponse
    {
        $companyId = $request->attributes->get('tenant_company_id');
        $licenses = DB::table('licenses as l')->join('instances as i', 'i.id', '=', 'l.instance_id')
            ->leftJoin('license_terms as t', function ($join): void { $join->on('t.license_id', '=', 'l.id')->where('t.is_current', '=', 1); })
            ->where('l.customer_company_id', $companyId)
            ->select('l.id', 'l.login_email', 'l.status', 'l.activated_at', 'l.created_at', 'i.instance_id', 'i.display_name', 't.license_type', 't.starts_at', 't.expires_at')
            ->orderByDesc('l.created_at')->paginate(25);

        return response()->json($licenses);
    }

    public function issue(Request $request): JsonResponse
    {
        $data = $request->validate([
            'instance_id' => ['required', 'string', 'max:100'], 'email' => ['required', 'email', 'max:190'],
            'type' => ['required', 'in:paid,trial'], 'starts_at' => ['nullable', 'date'], 'expires_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $identity = $request->attributes->get('tenant_identity');
        $targetInstance = DB::table('instances')->where('instance_id', $data['instance_id'])
            ->where('customer_company_id', $identity->membership->company_id)->where('status', 'active')->exists();
        if (! $targetInstance) {
            return $this->error($request, 'INSTANCE_NOT_OWNED', 'This managed instance does not belong to the authenticated company.', 403);
        }

        try {
            $result = $this->licenses->issue($data, (string) $request->header('Idempotency-Key'), null, $identity->membership->id);
            return response()->json(['licenseId' => $result['license_id'], 'state' => $result['replay'] ? 'existing' : 'pending'], $result['replay'] ? 200 : 201);
        } catch (LicenseException $error) {
            return $this->error($request, $error->errorCode, $error->getMessage(), $error->httpStatus);
        }
    }

    public function cancel(Request $request, string $licenseId): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $membershipId = $request->attributes->get('tenant_membership_id');
        $license = DB::table('licenses')->where('id', $licenseId)->where('customer_company_id', $request->attributes->get('tenant_company_id'))->first();
        if (! $license) {
            return $this->error($request, 'LICENSE_NOT_FOUND', 'The license does not exist.', 404);
        }
        try {
            $this->licenses->releasePending($licenseId, $data['reason'], null, $membershipId);
            return response()->json(['state' => 'revoked']);
        } catch (LicenseException $error) {
            return $this->error($request, $error->errorCode, $error->getMessage(), $error->httpStatus);
        }
    }

    public function reissue(Request $request, string $licenseId): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $license = DB::table('licenses')->where('id', $licenseId)->where('customer_company_id', $request->attributes->get('tenant_company_id'))->first();
        if (! $license) {
            return $this->error($request, 'LICENSE_NOT_FOUND', 'The license does not exist.', 404);
        }
        try {
            return response()->json($this->licenses->reissuePendingKey($licenseId, $data['reason'], null, $request->attributes->get('tenant_membership_id')));
        } catch (LicenseException $error) {
            return $this->error($request, $error->errorCode, $error->getMessage(), $error->httpStatus);
        }
    }

    public function reassign(Request $request, string $licenseId): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190'], 'reason' => ['required', 'string', 'max:1000']]);
        $license = DB::table('licenses')->where('id', $licenseId)->where('customer_company_id', $request->attributes->get('tenant_company_id'))->first();
        if (! $license) {
            return $this->error($request, 'LICENSE_NOT_FOUND', 'The license does not exist.', 404);
        }
        try {
            $result = $this->licenses->reassign($licenseId, $data['email'], $data['reason'], null, $request->attributes->get('tenant_membership_id'));
            return response()->json($result, 201);
        } catch (LicenseException $error) {
            return $this->error($request, $error->errorCode, $error->getMessage(), $error->httpStatus);
        }
    }

    public function delivery(Request $request, string $licenseId): JsonResponse
    {
        $license = DB::table('licenses')->where('id', $licenseId)->where('customer_company_id', $request->attributes->get('tenant_company_id'))->first();
        if (! $license) {
            return $this->error($request, 'LICENSE_NOT_FOUND', 'The license does not exist.', 404);
        }
        $deliveries = DB::table('activation_key_deliveries as d')->join('activation_keys as k', 'k.id', '=', 'd.activation_key_id')
            ->where('k.license_id', $licenseId)->select('d.recipient_email', 'd.provider_code', 'd.delivery_status', 'd.safe_failure_code', 'd.queued_at', 'd.sent_at', 'd.delivered_at', 'd.failed_at', 'k.display_prefix', 'k.display_suffix', 'k.status as key_status')
            ->orderByDesc('d.queued_at')->get();
        return response()->json(['deliveries' => $deliveries]);
    }

    public function requestOrder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'seat_quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'channel' => ['required', 'in:bank_transfer,b2b_request,payment_gateway'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'details' => ['nullable', 'array'],
        ]);
        $companyId = $request->attributes->get('tenant_company_id');
        $membershipId = $request->attributes->get('tenant_membership_id');
        $idempotencyKey = (string) $request->header('Idempotency-Key');
        if (strlen($idempotencyKey) < 16 || strlen((string) config('license.idempotency_pepper')) < 32) {
            return $this->error($request, 'INVALID_IDEMPOTENCY_KEY', 'A valid Idempotency-Key is required.', 400);
        }
        $idempotencyHash = hash_hmac('sha256', $idempotencyKey, config('license.idempotency_pepper'));
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        try {
            $order = DB::transaction(function () use ($request, $data, $companyId, $membershipId, $idempotencyHash, $fingerprint): object {
                $existing = DB::table('idempotency_records')->where('customer_admin_membership_id', $membershipId)
                    ->where('operation_scope', 'purchase.request')->where('idempotency_key_hash', $idempotencyHash)->lockForUpdate()->first();
                if ($existing) {
                    if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
                        throw new LicenseException('IDEMPOTENCY_KEY_REUSED', 'The key was used for a different request.', 409);
                    }
                    return (object) ['id' => $existing->resource_id, 'replay' => true];
                }

                $id = (string) Str::uuid();
                $lineId = (string) Str::uuid();
                $number = 'REQ-'.now('UTC')->format('Ymd').'-'.strtoupper(Str::random(8));
                $now = now('UTC')->format('Y-m-d H:i:s.u');
                DB::table('purchase_orders')->insert([
                    'id' => $id, 'company_id' => $companyId, 'requested_by_customer_admin_membership_id' => $membershipId,
                    'order_number' => $number, 'channel' => $data['channel'], 'status' => 'submitted',
                    'currency' => $data['currency'], 'total_amount_minor' => 0,
                    'details' => json_encode($data['details'] ?? [], JSON_THROW_ON_ERROR), 'submitted_at' => $now,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('purchase_order_lines')->insert([
                    'id' => $lineId, 'purchase_order_id' => $id, 'product_code' => 'user-license',
                    'seat_quantity' => $data['seat_quantity'], 'unit_amount_minor' => 0,
                    'currency' => $data['currency'], 'created_at' => $now,
                ]);
                DB::table('idempotency_records')->insert([
                    'id' => (string) Str::uuid(), 'customer_admin_membership_id' => $membershipId,
                    'operation_scope' => 'purchase.request', 'idempotency_key_hash' => $idempotencyHash,
                    'request_fingerprint' => $fingerprint, 'resource_type' => 'purchase_order', 'resource_id' => $id,
                    'outcome_code' => 'SUBMITTED', 'created_at' => $now, 'expires_at' => now('UTC')->addDay(),
                ]);
                $this->audit->record('purchase_order.request', [
                    'actor_kind' => 'tenant_admin', 'membership_id' => $membershipId, 'company_id' => $companyId,
                    'purchase_order_id' => $id, 'summary' => ['order_number' => $number, 'seat_quantity' => (int) $data['seat_quantity'], 'channel' => $data['channel']],
                ]);
                return (object) ['id' => $id, 'replay' => false];
            }, attempts: 3);
        } catch (LicenseException $error) {
            return $this->error($request, $error->errorCode, $error->getMessage(), $error->httpStatus);
        }
        return response()->json(['orderId' => $order->id, 'status' => 'submitted'], $order->replay ? 200 : 201);
    }

    public function uploadProof(Request $request, string $orderId): JsonResponse
    {
        $file = $request->file('proof');
        $request->validate(['proof' => ['required', 'file', 'max:8192', 'mimes:jpg,jpeg,png,pdf']]);
        $companyId = $request->attributes->get('tenant_company_id');
        $order = DB::table('purchase_orders')->where('id', $orderId)->where('company_id', $companyId)->first();
        if (! $order) {
            return $this->error($request, 'ORDER_NOT_FOUND', 'The purchase request does not exist.', 404);
        }
        $payment = DB::table('payment_transactions')->where('purchase_order_id', $orderId)->where('status', 'pending_verification')->first();
        if (! $payment || $payment->method !== 'bank_transfer') {
            return $this->error($request, 'PAYMENT_NOT_READY', 'This order is not ready to accept bank-transfer evidence.', 409);
        }
        $mime = $file->getMimeType();
        if (! in_array($mime, config('license.allowed_proof_mimes'), true)) {
            return $this->error($request, 'INVALID_PROOF_TYPE', 'Only JPEG, PNG, and PDF evidence is accepted.', 422);
        }
        $pepper = (string) config('license.proof_fingerprint_pepper');
        if (strlen($pepper) < 32) {
            return $this->error($request, 'UPLOAD_UNAVAILABLE', 'Private proof storage is not configured.', 503);
        }
        $fingerprint = hash_hmac('sha256', hash_file('sha256', $file->getRealPath()), $pepper);
        if (DB::table('payment_proofs')->where('content_fingerprint_hmac', $fingerprint)->exists()) {
            return $this->error($request, 'DUPLICATE_PAYMENT_EVIDENCE', 'This evidence file has already been submitted.', 409);
        }
        $path = $file->store('quarantine/payment-proofs', 'local');
        if (! $path) {
            return $this->error($request, 'UPLOAD_FAILED', 'The evidence could not be stored.', 503);
        }

        $proofId = (string) Str::uuid();
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        DB::transaction(function () use ($payment, $orderId, $request, $path, $fingerprint, $mime, $file, $proofId, $now): void {
            DB::table('payment_proofs')->insert([
                'id' => $proofId, 'payment_transaction_id' => $payment->id,
                'uploaded_by_customer_admin_membership_id' => $request->attributes->get('tenant_membership_id'),
                'private_storage_object_id' => $path, 'content_fingerprint_hmac' => $fingerprint,
                'detected_media_type' => $mime, 'size_bytes' => $file->getSize(),
                'malware_scan_status' => 'quarantined', 'status' => 'quarantined', 'uploaded_at' => $now,
            ]);
            DB::table('payment_transactions')->where('id', $payment->id)->update(['status' => 'pending_verification', 'updated_at' => $now]);
            $this->audit->record('payment_proof.upload', [
                'actor_kind' => 'tenant_admin', 'membership_id' => $request->attributes->get('tenant_membership_id'),
                'company_id' => $request->attributes->get('tenant_company_id'), 'purchase_order_id' => $orderId,
                'payment_transaction_id' => $payment->id, 'proof_id' => $proofId,
                'summary' => ['mime' => $mime, 'size_bytes' => $file->getSize(), 'state' => 'quarantined'],
            ]);
        });

        return response()->json(['proofId' => $proofId, 'status' => 'quarantined'], 202);
    }

    private function error(Request $request, string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message], 'requestId' => $request->attributes->get('request_id')], $status);
    }
}
