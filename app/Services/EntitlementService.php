<?php

namespace App\Services;

use App\Exceptions\LicenseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EntitlementService
{
    public function __construct(private readonly AuditWriter $audit) {}

    public function adjust(string $companyId, int $delta, string $reason, string $operationKey, string $adminId): void
    {
        if ($delta === 0 || trim($reason) === '' || strlen($operationKey) < 12) {
            throw new LicenseException('INVALID_ENTITLEMENT_ADJUSTMENT', 'Enter a non-zero quantity, reason, and operation key.', 422);
        }

        DB::transaction(function () use ($companyId, $delta, $reason, $operationKey, $adminId): void {
            $balance = DB::table('company_entitlement_balances')->where('company_id', $companyId)->lockForUpdate()->first();
            if (! $balance) {
                throw new LicenseException('COMPANY_NOT_FOUND', 'The company does not exist.', 404);
            }
            if (DB::table('entitlement_ledger')->where('source_operation_key', $operationKey)->exists()) {
                throw new LicenseException('DUPLICATE_ENTITLEMENT_OPERATION', 'This entitlement operation was already recorded.', 409);
            }
            $newTotal = (int) $balance->entitled_seats + $delta;
            if ($newTotal < (int) $balance->allocated_seats) {
                throw new LicenseException('ENTITLEMENT_BELOW_ALLOCATED', 'The adjustment cannot reduce seats below current allocations.', 409);
            }
            if ($newTotal < 0) {
                throw new LicenseException('INVALID_ENTITLEMENT_BALANCE', 'Entitlement balance cannot be negative.', 409);
            }

            $ledgerId = (string) Str::uuid();
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            DB::table('entitlement_ledger')->insert([
                'id' => $ledgerId, 'company_id' => $companyId, 'actor_admin_user_id' => $adminId,
                'source_type' => $delta > 0 ? 'owner_grant' : 'owner_adjustment',
                'source_operation_key' => $operationKey, 'quantity_delta' => $delta,
                'valid_from' => $now, 'reason' => $reason, 'created_at' => $now,
            ]);
            DB::table('company_entitlement_balances')->where('company_id', $companyId)->update([
                'entitled_seats' => $newTotal, 'revision' => DB::raw('revision + 1'), 'updated_at' => $now,
            ]);
            $this->audit->record('entitlement.adjust', [
                'admin_id' => $adminId, 'actor_kind' => 'admin', 'company_id' => $companyId,
                'ledger_id' => $ledgerId, 'reason' => $reason, 'summary' => ['quantity_delta' => $delta],
            ]);
        }, attempts: 3);
    }

    public function settlePayment(string $paymentId, string $reviewerId, string $reason, int $verifiedAmount, string $currency, string $settlementReference, ?string $bankCode = null): void
    {
        if (trim($reason) === '' || trim($settlementReference) === '') {
            throw new LicenseException('REASON_REQUIRED', 'A settlement reference and review reason are required.', 422);
        }

        $referencePepper = (string) config('license.bank_reference_pepper');
        if (strlen($referencePepper) < 32) {
            throw new LicenseException('SETTLEMENT_REVIEW_UNAVAILABLE', 'Settlement reference protection is not configured.', 503);
        }
        $referenceHmac = hash_hmac('sha256', mb_strtoupper(trim((string) $bankCode).'|'.trim($settlementReference)), $referencePepper);

        DB::transaction(function () use ($paymentId, $reviewerId, $reason, $verifiedAmount, $currency, $referenceHmac): void {
            $payment = DB::table('payment_transactions')->where('id', $paymentId)->lockForUpdate()->first();
            if (! $payment || $payment->status !== 'pending_verification') {
                throw new LicenseException('PAYMENT_NOT_REVIEWABLE', 'This payment is not awaiting review.', 409);
            }
            $order = DB::table('purchase_orders')->where('id', $payment->purchase_order_id)->lockForUpdate()->first();
            if (! $order || $verifiedAmount !== (int) $payment->amount_minor || strtoupper($currency) !== strtoupper($payment->currency)
                || $verifiedAmount !== (int) $order->total_amount_minor || strtoupper($currency) !== strtoupper($order->currency)) {
                throw new LicenseException('SETTLEMENT_MISMATCH', 'The cleared settlement does not match the order amount and currency.', 409);
            }
            if ($order->created_by_admin_user_id && $order->created_by_admin_user_id === $reviewerId) {
                throw new LicenseException('REVIEWER_CONFLICT', 'The order creator cannot approve its settlement.', 403);
            }

            $lines = DB::table('purchase_order_lines')->where('purchase_order_id', $order->id)->lockForUpdate()->get();
            if ($lines->isEmpty()) {
                throw new LicenseException('ORDER_HAS_NO_LINES', 'The order has no purchase lines.', 409);
            }
            if (DB::table('payment_transactions')->where('bank_reference_hmac', $referenceHmac)->where('id', '<>', $paymentId)->exists()) {
                throw new LicenseException('DUPLICATE_SETTLEMENT_REFERENCE', 'This bank/provider reference is already attached to another payment.', 409);
            }
            $balance = DB::table('company_entitlement_balances')->where('company_id', $order->company_id)->lockForUpdate()->first();
            if (! $balance) {
                throw new LicenseException('ENTITLEMENT_BALANCE_MISSING', 'The company balance is unavailable.', 409);
            }

            $now = now('UTC')->format('Y-m-d H:i:s.u');
            DB::table('payment_transactions')->where('id', $paymentId)->update(['status' => 'verified', 'bank_reference_hmac' => $referenceHmac, 'verified_at' => $now, 'updated_at' => $now]);
            DB::table('payment_reviews')->insert([
                'id' => (string) Str::uuid(), 'payment_transaction_id' => $paymentId,
                'reviewer_admin_user_id' => $reviewerId, 'decision' => 'verified',
                'verified_amount_minor' => $verifiedAmount, 'currency' => strtoupper($currency),
                'reason' => $reason, 'decided_at' => $now,
            ]);

            foreach ($lines as $line) {
                $op = 'payment:'.$paymentId.':line:'.$line->id;
                if (DB::table('entitlement_ledger')->where('source_operation_key', $op)->exists()) {
                    throw new LicenseException('DUPLICATE_ENTITLEMENT_GRANT', 'This payment already granted seats.', 409);
                }
                DB::table('entitlement_ledger')->insert([
                    'id' => (string) Str::uuid(), 'company_id' => $order->company_id,
                    'purchase_order_line_id' => $line->id, 'payment_transaction_id' => $paymentId,
                    'actor_admin_user_id' => $reviewerId, 'source_type' => 'verified_purchase',
                    'external_reference' => $payment->provider_transaction_id, 'source_operation_key' => $op,
                    'quantity_delta' => (int) $line->seat_quantity, 'valid_from' => $now,
                    'reason' => $reason, 'created_at' => $now,
                ]);
            }
            $grantTotal = (int) $lines->sum('seat_quantity');
            DB::table('company_entitlement_balances')->where('company_id', $order->company_id)->update([
                'entitled_seats' => (int) $balance->entitled_seats + $grantTotal,
                'revision' => DB::raw('revision + 1'), 'updated_at' => $now,
            ]);
            DB::table('purchase_orders')->where('id', $order->id)->update(['status' => 'fulfilled', 'updated_at' => $now]);
            $this->audit->record('payment.settlement_verified', [
                'admin_id' => $reviewerId, 'actor_kind' => 'admin', 'company_id' => $order->company_id,
                'purchase_order_id' => $order->id, 'payment_transaction_id' => $paymentId,
                'reason' => $reason, 'summary' => ['granted_seats' => $grantTotal, 'currency' => strtoupper($currency)],
            ]);
        }, attempts: 3);
    }

    public function rejectPayment(string $paymentId, string $reviewerId, string $reason): void
    {
        if (trim($reason) === '') {
            throw new LicenseException('REASON_REQUIRED', 'A rejection reason is required.', 422);
        }
        DB::transaction(function () use ($paymentId, $reviewerId, $reason): void {
            $payment = DB::table('payment_transactions')->where('id', $paymentId)->lockForUpdate()->first();
            if (! $payment || $payment->status !== 'pending_verification') {
                throw new LicenseException('PAYMENT_NOT_REVIEWABLE', 'This payment is not awaiting review.', 409);
            }
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            DB::table('payment_transactions')->where('id', $paymentId)->update(['status' => 'rejected', 'updated_at' => $now]);
            DB::table('purchase_orders')->where('id', $payment->purchase_order_id)->update(['status' => 'rejected', 'updated_at' => $now]);
            DB::table('payment_reviews')->insert([
                'id' => (string) Str::uuid(), 'payment_transaction_id' => $paymentId,
                'reviewer_admin_user_id' => $reviewerId, 'decision' => 'rejected', 'reason' => $reason, 'decided_at' => $now,
            ]);
            $this->audit->record('payment.settlement_rejected', ['admin_id' => $reviewerId, 'actor_kind' => 'admin', 'payment_transaction_id' => $paymentId, 'purchase_order_id' => $payment->purchase_order_id, 'reason' => $reason]);
        }, attempts: 3);
    }
}
