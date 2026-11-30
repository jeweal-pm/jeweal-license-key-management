<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuditWriter
{
    public function record(string $action, array $context = []): void
    {
        DB::table('audit_events')->insert([
            'id' => (string) Str::uuid(),
            'actor_admin_user_id' => $context['admin_id'] ?? null,
            'actor_kind' => $context['actor_kind'] ?? 'system',
            'customer_company_id' => $context['company_id'] ?? null,
            'customer_admin_membership_id' => $context['membership_id'] ?? null,
            'instance_id' => $context['instance_id'] ?? null,
            'license_id' => $context['license_id'] ?? null,
            'purchase_order_id' => $context['purchase_order_id'] ?? null,
            'payment_transaction_id' => $context['payment_transaction_id'] ?? null,
            'entitlement_ledger_id' => $context['ledger_id'] ?? null,
            'payment_proof_id' => $context['proof_id'] ?? null,
            'signing_kid' => $context['signing_kid'] ?? null,
            'action' => $action,
            'outcome' => $context['outcome'] ?? 'success',
            'reason' => $context['reason'] ?? null,
            'request_id' => request()->attributes->get('request_id'),
            'redacted_change_summary' => isset($context['summary']) ? json_encode($context['summary'], JSON_THROW_ON_ERROR) : null,
            'occurred_at' => now('UTC')->format('Y-m-d H:i:s.u'),
        ]);
    }
}
