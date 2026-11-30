<?php

namespace App\Http\Controllers;

use App\Exceptions\LicenseException;
use App\Services\AuditWriter;
use App\Services\LicenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TenantAreaController extends Controller
{
    public function __construct(private readonly LicenseService $licenses, private readonly AuditWriter $audit) {}

    public function dashboard(Request $request): View
    {
        $companyId = $request->attributes->get('tenant_company_id');
        $balance = DB::table('company_entitlement_balances')->where('company_id', $companyId)->first();
        return view('tenant.dashboard', [
            'company' => DB::table('customer_companies')->where('id', $companyId)->first(),
            'membership' => $request->attributes->get('tenant_membership'),
            'balance' => $balance,
            'reserved' => DB::table('seat_allocations')->where('company_id', $companyId)->where('status', 'reserved')->sum('quantity'),
            'assigned' => DB::table('seat_allocations')->where('company_id', $companyId)->where('status', 'assigned')->sum('quantity'),
            'licenses' => DB::table('licenses as l')->join('instances as i', 'i.id', '=', 'l.instance_id')
                ->leftJoin('license_terms as t', function ($join): void { $join->on('t.license_id', '=', 'l.id')->where('t.is_current', '=', 1); })
                ->where('l.customer_company_id', $companyId)->select('l.*', 'i.instance_id as public_instance_id', 'i.display_name as instance_name', 't.license_type', 't.expires_at')
                ->orderByDesc('l.created_at')->limit(10)->get(),
            'orders' => DB::table('purchase_orders')->where('company_id', $companyId)->orderByDesc('created_at')->limit(5)->get(),
        ]);
    }

    public function licenses(Request $request): View
    {
        $companyId = $request->attributes->get('tenant_company_id');
        return view('tenant.licenses.index', ['reassignmentEnabled' => (bool) DB::table('platform_security_settings')->where('id', 1)->value('allow_license_reassignment'), 'licenses' => DB::table('licenses as l')->join('instances as i', 'i.id', '=', 'l.instance_id')
            ->leftJoin('license_terms as t', function ($join): void { $join->on('t.license_id', '=', 'l.id')->where('t.is_current', '=', 1); })
            ->where('l.customer_company_id', $companyId)->select('l.*', 'i.instance_id as public_instance_id', 'i.display_name as instance_name', 't.license_type', 't.expires_at')
            ->orderByDesc('l.created_at')->paginate(25)]);
    }

    public function createLicense(Request $request): View
    {
        $companyId = $request->attributes->get('tenant_company_id');
        return view('tenant.licenses.create', ['instances' => DB::table('instances')->where('customer_company_id', $companyId)->where('status', 'active')->orderBy('display_name')->get()]);
    }

    public function storeLicense(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'instance_id' => ['required', 'string', 'max:100'], 'email' => ['required', 'email', 'max:190'],
            'type' => ['required', 'in:paid,trial'], 'starts_at' => ['nullable', 'date'], 'expires_at' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:2000'], 'idempotency_key' => ['required', 'uuid'],
        ]);
        $companyId = $request->attributes->get('tenant_company_id');
        $instance = DB::table('instances')->where('instance_id', $data['instance_id'])->where('customer_company_id', $companyId)->where('status', 'active')->first();
        if (! $instance) {
            return back()->withErrors(['instance_id' => 'Choose one of your company’s active managed instances.'])->withInput();
        }
        try {
            $result = $this->licenses->issue($data, $data['idempotency_key'], null, $request->session()->get('tenant_membership_id'));
        } catch (LicenseException $error) {
            return back()->withErrors(['email' => $error->getMessage()])->withInput();
        }
        return redirect()->route('tenant.licenses')->with('status', $result['replay'] ? 'The previous request already created this license.' : 'License issued and key emailed. The full key is not shown in the portal.');
    }

    public function licenseAction(Request $request, string $licenseId): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:reissue,cancel,reassign'], 'reason' => ['required', 'string', 'max:1000'],
            'replacement_email' => ['nullable', 'required_if:action,reassign', 'email', 'max:190'],
        ]);
        $companyId = $request->attributes->get('tenant_company_id');
        $license = DB::table('licenses')->where('id', $licenseId)->where('customer_company_id', $companyId)->first();
        if (! $license) {
            abort(404);
        }
        $membershipId = $request->session()->get('tenant_membership_id');
        try {
            if ($data['action'] === 'reissue') {
                $this->licenses->reissuePendingKey($licenseId, $data['reason'], null, $membershipId);
            } elseif ($data['action'] === 'cancel') {
                $this->licenses->releasePending($licenseId, $data['reason'], null, $membershipId);
            } else {
                $this->licenses->reassign($licenseId, $data['replacement_email'], $data['reason'], null, $membershipId);
            }
        } catch (LicenseException $error) {
            return back()->withErrors(['action' => $error->getMessage()]);
        }
        return back()->with('status', 'The license action was recorded.');
    }

    public function orders(Request $request): View
    {
        return view('tenant.orders.index', ['orders' => DB::table('purchase_orders as o')->leftJoin('payment_transactions as p', 'p.purchase_order_id', '=', 'o.id')
            ->where('o.company_id', $request->attributes->get('tenant_company_id'))
            ->select('o.*', 'p.id as payment_id', 'p.status as payment_status', 'p.method as payment_method')
            ->orderByDesc('o.created_at')->paginate(25)]);
    }

    public function createOrder(): View
    {
        return view('tenant.orders.create');
    }

    public function storeOrder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'seat_quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'channel' => ['required', 'in:bank_transfer,b2b_request,payment_gateway'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'details' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        if ($data['channel'] === 'payment_gateway') {
            return back()->withErrors(['channel' => 'No payment provider has been selected or configured yet.'])->withInput();
        }
        $companyId = $request->attributes->get('tenant_company_id');
        $membershipId = $request->session()->get('tenant_membership_id');
        $pepper = (string) config('license.idempotency_pepper');
        if (strlen($pepper) < 32) {
            return back()->withErrors(['idempotency_key' => 'Order requests are not configured.'])->withInput();
        }
        $idempotencyHash = hash_hmac('sha256', $data['idempotency_key'], $pepper);
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        try {
            DB::transaction(function () use ($data, $companyId, $membershipId, $idempotencyHash, $fingerprint): void {
                $existing = DB::table('idempotency_records')->where('customer_admin_membership_id', $membershipId)->where('operation_scope', 'purchase.request')->where('idempotency_key_hash', $idempotencyHash)->lockForUpdate()->first();
                if ($existing) {
                    if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
                        throw new LicenseException('IDEMPOTENCY_KEY_REUSED', 'This request key was used with different information.', 409);
                    }
                    return;
                }
                $id = (string) Str::uuid();
                $now = now('UTC')->format('Y-m-d H:i:s.u');
                DB::table('purchase_orders')->insert([
                    'id' => $id, 'company_id' => $companyId, 'requested_by_customer_admin_membership_id' => $membershipId,
                    'order_number' => 'REQ-'.now('UTC')->format('Ymd').'-'.strtoupper(Str::random(8)),
                    'channel' => $data['channel'], 'status' => 'submitted', 'currency' => $data['currency'],
                    'total_amount_minor' => 0, 'details' => json_encode(['notes' => $data['details'] ?? null], JSON_THROW_ON_ERROR),
                    'submitted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('purchase_order_lines')->insert([
                    'id' => (string) Str::uuid(), 'purchase_order_id' => $id, 'product_code' => 'user-license',
                    'seat_quantity' => $data['seat_quantity'], 'unit_amount_minor' => 0, 'currency' => $data['currency'], 'created_at' => $now,
                ]);
                DB::table('idempotency_records')->insert([
                    'id' => (string) Str::uuid(), 'customer_admin_membership_id' => $membershipId,
                    'operation_scope' => 'purchase.request', 'idempotency_key_hash' => $idempotencyHash,
                    'request_fingerprint' => $fingerprint, 'resource_type' => 'purchase_order', 'resource_id' => $id,
                    'outcome_code' => 'SUBMITTED', 'created_at' => $now, 'expires_at' => now('UTC')->addDay(),
                ]);
                $this->audit->record('purchase_order.request', [
                    'actor_kind' => 'tenant_admin', 'membership_id' => $membershipId, 'company_id' => $companyId,
                    'purchase_order_id' => $id, 'summary' => ['quantity' => (int) $data['seat_quantity'], 'channel' => $data['channel']],
                ]);
            }, attempts: 3);
        } catch (LicenseException $error) {
            return back()->withErrors(['seat_quantity' => $error->getMessage()])->withInput();
        }
        return redirect()->route('tenant.orders')->with('status', 'Purchase request sent. It does not create seats until settlement is verified.');
    }

    public function uploadProof(Request $request, string $orderId): RedirectResponse
    {
        $request->validate(['proof' => ['required', 'file', 'max:8192', 'mimes:jpg,jpeg,png,pdf']]);
        $companyId = $request->attributes->get('tenant_company_id');
        $order = DB::table('purchase_orders')->where('id', $orderId)->where('company_id', $companyId)->first();
        $payment = $order ? DB::table('payment_transactions')->where('purchase_order_id', $orderId)->where('status', 'pending_verification')->first() : null;
        if (! $order || ! $payment || $payment->method !== 'bank_transfer') {
            return back()->withErrors(['proof' => 'This order is not accepting bank transfer evidence.']);
        }
        $file = $request->file('proof');
        $mime = $file->getMimeType();
        if (! in_array($mime, config('license.allowed_proof_mimes'), true)) {
            return back()->withErrors(['proof' => 'Only JPEG, PNG, and PDF files are accepted.']);
        }
        $pepper = (string) config('license.proof_fingerprint_pepper');
        if (strlen($pepper) < 32) {
            return back()->withErrors(['proof' => 'Private file storage is not configured.']);
        }
        $fingerprint = hash_hmac('sha256', hash_file('sha256', $file->getRealPath()), $pepper);
        if (DB::table('payment_proofs')->where('content_fingerprint_hmac', $fingerprint)->exists()) {
            return back()->withErrors(['proof' => 'This evidence file has already been submitted.']);
        }
        $path = $file->store('quarantine/payment-proofs', 'local');
        if (! $path) {
            return back()->withErrors(['proof' => 'The file could not be stored.']);
        }
        $proofId = (string) Str::uuid();
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        try {
            DB::transaction(function () use ($request, $payment, $path, $fingerprint, $mime, $file, $proofId, $now, $companyId, $orderId): void {
                DB::table('payment_proofs')->insert([
                    'id' => $proofId, 'payment_transaction_id' => $payment->id,
                    'uploaded_by_customer_admin_membership_id' => $request->session()->get('tenant_membership_id'),
                    'private_storage_object_id' => $path, 'content_fingerprint_hmac' => $fingerprint,
                    'detected_media_type' => $mime, 'size_bytes' => $file->getSize(), 'malware_scan_status' => 'quarantined',
                    'status' => 'quarantined', 'uploaded_at' => $now,
                ]);
                $this->audit->record('payment_proof.upload', [
                    'actor_kind' => 'tenant_admin', 'membership_id' => $request->session()->get('tenant_membership_id'),
                    'company_id' => $companyId, 'purchase_order_id' => $orderId, 'payment_transaction_id' => $payment->id,
                    'proof_id' => $proofId, 'summary' => ['mime' => $mime, 'size_bytes' => $file->getSize(), 'status' => 'quarantined'],
                ]);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        return back()->with('status', 'Proof received in private quarantine. Finance will review it after the configured safety checks.');
    }
}
