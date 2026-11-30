<?php

namespace App\Http\Controllers;

use App\Exceptions\LicenseException;
use App\Services\AuditWriter;
use App\Services\EntitlementService;
use App\Services\InstanceCredentialAuthenticator;
use App\Services\LicenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function __construct(
        private readonly AuditWriter $audit,
        private readonly EntitlementService $entitlements,
        private readonly InstanceCredentialAuthenticator $credentials,
        private readonly LicenseService $licenses,
    ) {}

    public function dashboard(): View
    {
        return view('admin.dashboard', [
            'companies' => DB::table('customer_companies')->count(),
            'activeCompanies' => DB::table('customer_companies')->where('status', 'active')->count(),
            'instances' => DB::table('instances')->where('status', 'active')->count(),
            'licenses' => DB::table('licenses')->count(),
            'pendingLicenses' => DB::table('licenses')->where('status', 'pending')->count(),
            'pendingPayments' => DB::table('payment_transactions')->where('status', 'pending_verification')->count(),
            'seats' => DB::table('company_entitlement_balances')->selectRaw('COALESCE(SUM(entitled_seats),0) as entitled, COALESCE(SUM(allocated_seats),0) as allocated')->first(),
            'recentAudit' => DB::table('audit_events as a')->leftJoin('admin_users as u', 'u.id', '=', 'a.actor_admin_user_id')
                ->select('a.*', 'u.name as actor_name')->orderByDesc('a.occurred_at')->limit(8)->get(),
        ]);
    }

    public function companies(): View
    {
        return view('admin.companies.index', ['companies' => DB::table('customer_companies as c')
            ->leftJoin('company_entitlement_balances as b', 'b.company_id', '=', 'c.id')
            ->select('c.*', 'b.entitled_seats', 'b.allocated_seats')
            ->orderByDesc('c.created_at')->paginate(20)->withQueryString()]);
    }

    public function createCompany(): View
    {
        return view('admin.companies.create');
    }

    public function storeCompany(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_code' => ['required', 'alpha_dash', 'max:40', 'unique:customer_companies,company_code'],
            'legal_name' => ['required', 'string', 'max:190'],
            'display_name' => ['required', 'string', 'max:150'],
            'billing_contact_email' => ['nullable', 'email', 'max:190'],
        ]);
        DB::transaction(function () use ($data, $request): void {
            $id = (string) Str::uuid();
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            DB::table('customer_companies')->insert([
                'id' => $id, 'company_code' => strtoupper($data['company_code']),
                'legal_name' => trim($data['legal_name']), 'display_name' => trim($data['display_name']),
                'status' => 'pending_verification',
                'billing_contact_email' => isset($data['billing_contact_email']) ? mb_strtolower(trim($data['billing_contact_email'])) : null,
                'created_by_admin_user_id' => $request->user()->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('company_entitlement_balances')->insert(['company_id' => $id, 'entitled_seats' => 0, 'allocated_seats' => 0, 'revision' => 0, 'updated_at' => $now]);
            $this->audit->record('company.create', ['admin_id' => $request->user()->id, 'actor_kind' => 'admin', 'company_id' => $id, 'summary' => ['company_code' => strtoupper($data['company_code'])]]);
        });

        return redirect()->route('admin.companies')->with('status', 'Company registered. Verify the company before adding managed instances.');
    }

    public function showCompany(string $companyId): View
    {
        $company = DB::table('customer_companies')->where('id', $companyId)->firstOrFail();
        $balance = DB::table('company_entitlement_balances')->where('company_id', $companyId)->first();

        return view('admin.companies.show', [
            'company' => $company, 'balance' => $balance,
            'instances' => DB::table('instances')->where('customer_company_id', $companyId)->orderBy('display_name')->get(),
            'ledger' => DB::table('entitlement_ledger')->where('company_id', $companyId)->orderByDesc('created_at')->limit(30)->get(),
            'orders' => DB::table('purchase_orders')->where('company_id', $companyId)->orderByDesc('created_at')->limit(10)->get(),
        ]);
    }

    public function verifyCompany(Request $request, string $companyId): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $companyId, $data): void {
            $changed = DB::table('customer_companies')->where('id', $companyId)->where('status', 'pending_verification')->update([
                'status' => 'active', 'verified_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            abort_unless($changed, 409, 'Company is not awaiting verification.');
            $this->audit->record('company.verify', ['admin_id' => $request->user()->id, 'actor_kind' => 'admin', 'company_id' => $companyId, 'reason' => $data['reason']]);
        });

        return back()->with('status', 'Company verified and activated.');
    }

    public function storeInstance(Request $request, string $companyId): Response
    {
        $data = $request->validate([
            'instance_id' => ['required', 'alpha_dash', 'max:100', 'unique:instances,instance_id'],
            'display_name' => ['required', 'string', 'max:150'],
            'customer_reference' => ['nullable', 'string', 'max:120'],
            'allowed_ip' => ['nullable', 'ip'],
        ]);
        $company = DB::table('customer_companies')->where('id', $companyId)->where('status', 'active')->first();
        abort_unless($company, 404);
        $credential = $this->credentials->issue($data['instance_id']);

        $instanceUuid = DB::transaction(function () use ($company, $data, $credential, $request): string {
            $id = (string) Str::uuid();
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            DB::table('instances')->insert([
                'id' => $id, 'customer_company_id' => $company->id, 'instance_id' => $data['instance_id'],
                'display_name' => trim($data['display_name']), 'customer_reference' => $data['customer_reference'] ?? null,
                'allowed_ip' => $data['allowed_ip'] ?? null,
                'status' => 'active', 'created_by_admin_user_id' => $request->user()->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('instance_credentials')->insert([
                'id' => (string) Str::uuid(), 'instance_id' => $id, 'credential_id' => $credential['id'],
                'secret_hash' => $credential['hash'], 'pepper_version' => 'v1', 'status' => 'active',
                'valid_from' => $now, 'created_by_admin_user_id' => $request->user()->id, 'created_at' => $now,
            ]);
            $this->audit->record('instance.create', ['admin_id' => $request->user()->id, 'actor_kind' => 'admin', 'company_id' => $company->id, 'instance_id' => $id]);
            return $id;
        });

        return response()->view('admin.instances.created', [
            'instanceId' => $data['instance_id'], 'companyId' => $company->id,
            'credential' => $credential['secret'], 'rotated' => false,
        ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }

    public function rotateInstanceCredential(Request $request, string $instanceId): Response
    {
        $credential = null;
        $instance = null;

        DB::transaction(function () use ($request, $instanceId, &$credential, &$instance): void {
            $instance = DB::table('instances')->where('id', $instanceId)->lockForUpdate()->firstOrFail();
            $credential = $this->credentials->issue($instance->instance_id);
            $now = now('UTC')->format('Y-m-d H:i:s.u');

            $revokedCount = DB::table('instance_credentials')->where('instance_id', $instance->id)
                ->whereIn('status', ['active', 'overlap'])
                ->update(['status' => 'revoked', 'valid_until' => $now, 'revoked_at' => $now]);

            DB::table('instance_credentials')->insert([
                'id' => (string) Str::uuid(), 'instance_id' => $instance->id, 'credential_id' => $credential['id'],
                'secret_hash' => $credential['hash'], 'pepper_version' => 'v1', 'status' => 'active',
                'valid_from' => $now, 'created_by_admin_user_id' => $request->user()->id, 'created_at' => $now,
            ]);

            $this->audit->record('instance.credential.rotate', [
                'admin_id' => $request->user()->id, 'actor_kind' => 'admin',
                'company_id' => $instance->customer_company_id, 'instance_id' => $instance->id,
                'summary' => ['revoked_credentials' => $revokedCount],
            ]);
        });

        return response()->view('admin.instances.created', [
            'instanceId' => $instance->instance_id, 'companyId' => $instance->customer_company_id,
            'credential' => $credential['secret'], 'rotated' => true,
        ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Pragma', 'no-cache');
    }

    public function updateInstanceIp(Request $request, string $instanceId): RedirectResponse
    {
        $data = $request->validate(['allowed_ip' => ['nullable', 'ip']]);
        $instance = DB::transaction(function () use ($request, $instanceId, $data): object {
            $instance = DB::table('instances')->where('id', $instanceId)->lockForUpdate()->firstOrFail();
            $allowedIp = filled($data['allowed_ip'] ?? null) ? trim($data['allowed_ip']) : null;
            $now = now('UTC')->format('Y-m-d H:i:s.u');

            DB::table('instances')->where('id', $instance->id)->update(['allowed_ip' => $allowedIp, 'updated_at' => $now]);
            $this->audit->record('instance.ip.update', [
                'admin_id' => $request->user()->id, 'actor_kind' => 'admin',
                'company_id' => $instance->customer_company_id, 'instance_id' => $instance->id,
                'summary' => ['allowed_ip' => $allowedIp],
            ]);

            return $instance;
        });

        return back()->with('status', $instance->display_name.' IP mapping updated.');
    }

    public function adjustEntitlement(Request $request, string $companyId): RedirectResponse
    {
        $data = $request->validate([
            'quantity_delta' => ['required', 'integer', 'between:-100000,100000', 'not_in:0'],
            'reason' => ['required', 'string', 'max:1000'],
            'operation_key' => ['required', 'uuid'],
        ]);
        try {
            $this->entitlements->adjust($companyId, (int) $data['quantity_delta'], $data['reason'], 'owner:'.$data['operation_key'], $request->user()->id);
        } catch (LicenseException $error) {
            return back()->withErrors(['quantity_delta' => $error->getMessage()])->withInput();
        }
        return back()->with('status', 'Entitlement ledger updated.');
    }

    public function bootstrapTenantAdmin(Request $request, string $companyId): RedirectResponse
    {
        $data = $request->validate([
            'provider_subject' => ['required', 'string', 'max:255'],
            'login_email' => ['required', 'email', 'max:190'],
            'display_name' => ['required', 'string', 'max:150'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'mfa_code' => ['required', 'regex:/^\d{6}$/'],
        ]);
        $admin = $request->user();
        abort_unless($admin->mfa_secret_ciphertext && app(\App\Services\MfaTotp::class)->verify($admin->mfa_secret_ciphertext, $data['mfa_code']), 403, 'MFA verification failed.');
        $issuer = (string) config('license.actor_assertion_issuer');
        abort_if($issuer === '', 503, 'Configure the trusted GMS identity issuer before onboarding tenant administrators.');

        try {
            DB::transaction(function () use ($companyId, $data, $admin, $issuer): void {
                $company = DB::table('customer_companies')->where('id', $companyId)->lockForUpdate()->first();
                abort_unless($company && $company->status === 'active', 404);
                $principal = DB::table('customer_admin_principals')->where('provider_issuer', $issuer)
                    ->where('provider_subject', trim($data['provider_subject']))->lockForUpdate()->first();
                $now = now('UTC')->format('Y-m-d H:i:s.u');
                if (! $principal) {
                    $principalId = (string) Str::uuid();
                    DB::table('customer_admin_principals')->insert([
                        'id' => $principalId, 'identity_provider' => config('license.portal_identity_provider'),
                        'provider_issuer' => $issuer, 'provider_subject' => trim($data['provider_subject']),
                        'login_email' => mb_strtolower(trim($data['login_email'])), 'display_name' => trim($data['display_name']),
                        'status' => 'active', 'created_at' => $now,
                    ]);
                } else {
                    $principalId = $principal->id;
                    DB::table('customer_admin_principals')->where('id', $principalId)->update([
                        'login_email' => mb_strtolower(trim($data['login_email'])), 'display_name' => trim($data['display_name']), 'status' => 'active',
                    ]);
                }
                $existing = DB::table('customer_admin_memberships')->where('customer_admin_principal_id', $principalId)->where('company_id', $companyId)->first();
                if ($existing) {
                    throw new LicenseException('MEMBERSHIP_EXISTS', 'This identity already has a membership for the company.', 409);
                }
                $hasPrimary = DB::table('customer_admin_memberships')->where('company_id', $companyId)->where('status', 'active')->where('is_primary', true)->exists();
                $membershipId = (string) Str::uuid();
                DB::table('customer_admin_memberships')->insert([
                    'id' => $membershipId, 'customer_admin_principal_id' => $principalId, 'company_id' => $companyId,
                    'status' => 'active', 'is_super_admin' => true, 'is_primary' => ! $hasPrimary,
                    'granted_by_admin_user_id' => $admin->id, 'granted_at' => $now,
                ]);
                foreach (['tenant.license.view', 'tenant.user.create', 'tenant.license.issue', 'tenant.order.create', 'tenant.payment.submit'] as $permission) {
                    DB::table('customer_admin_permissions')->insert([
                        'customer_admin_membership_id' => $membershipId, 'permission_code' => $permission,
                        'granted_by_admin_user_id' => $admin->id, 'granted_at' => $now,
                    ]);
                }
                $this->audit->record('tenant_admin.bootstrap', [
                    'admin_id' => $admin->id, 'actor_kind' => 'admin', 'company_id' => $companyId,
                    'membership_id' => $membershipId, 'reason' => $data['reason'],
                    'summary' => ['identity_provider' => config('license.portal_identity_provider'), 'is_primary' => ! $hasPrimary],
                ]);
            }, attempts: 3);
        } catch (LicenseException $error) {
            return back()->withErrors(['provider_subject' => $error->getMessage()]);
        }

        return back()->with('status', 'Verified company Super Admin membership provisioned.');
    }

    public function licenses(Request $request): View
    {
        $query = DB::table('licenses as l')->join('instances as i', 'i.id', '=', 'l.instance_id')
            ->join('customer_companies as c', 'c.id', '=', 'l.customer_company_id')
            ->leftJoin('license_terms as t', function ($join): void { $join->on('t.license_id', '=', 'l.id')->where('t.is_current', '=', 1); })
            ->select('l.*', 'i.instance_id as public_instance_id', 'i.display_name as instance_name', 'c.display_name as company_name', 't.license_type', 't.expires_at');
        if ($request->filled('q')) {
            $needle = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $request->query('q'))).'%';
            $query->where(function ($where) use ($needle): void { $where->where('l.login_email', 'like', $needle)->orWhere('c.display_name', 'like', $needle)->orWhere('i.instance_id', 'like', $needle); });
        }
        if ($request->filled('status')) {
            $query->where('l.status', $request->query('status'));
        }
        return view('admin.licenses.index', ['licenses' => $query->orderByDesc('l.created_at')->paginate(25)->withQueryString()]);
    }

    public function createLicense(): View
    {
        return view('admin.licenses.create', ['instances' => DB::table('instances as i')->join('customer_companies as c', 'c.id', '=', 'i.customer_company_id')
            ->where('i.status', 'active')->where('c.status', 'active')->select('i.instance_id', 'i.display_name as instance_name', 'c.display_name as company_name')->orderBy('c.display_name')->get()]);
    }

    public function storeLicense(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'instance_id' => ['required', 'string', 'max:100', 'exists:instances,instance_id'],
            'email' => ['required', 'email', 'max:190'], 'type' => ['required', 'in:paid,trial'],
            'starts_at' => ['nullable', 'date'], 'expires_at' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:1000'], 'note' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        try {
            $isOwner = $request->user()->roles()->where('code', 'root')->exists();
            $result = $this->licenses->issue($data, $data['idempotency_key'], $request->user()->id, null, $isOwner);
        } catch (LicenseException $error) {
            return back()->withErrors(['email' => $error->getMessage()])->withInput();
        }
        $deliveryMessage = match ($result['delivery']) {
            'queued' => 'The activation key is securely queued until activation emails are enabled.',
            'replay' => 'This request was already processed; no new key was created.',
            default => 'The key was sent to the user email.',
        };
        return redirect()->route('admin.licenses')->with('status', "License {$result['license_id']} was issued. {$deliveryMessage} The full key is never shown here.");
    }

    public function changeLicense(Request $request, string $licenseId): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:activate,suspend,revoke,reissue,reassign'], 'reason' => ['required', 'string', 'max:1000'], 'replacement_email' => ['nullable', 'required_if:action,reassign', 'email', 'max:190']]);
        $delivery = null;
        try {
            if ($data['action'] === 'reissue') {
                $delivery = $this->licenses->reissuePendingKey($licenseId, $data['reason'], $request->user()->id)['delivery'];
            } elseif ($data['action'] === 'reassign') {
                $setting = DB::table('platform_security_settings')->where('id', 1)->value('allow_license_reassignment');
                abort_unless($setting, 409, 'License reassignment is disabled.');
                $delivery = $this->licenses->reassign($licenseId, $data['replacement_email'], $data['reason'], $request->user()->id)['delivery'];
            } else {
                $state = ['activate' => 'active', 'suspend' => 'suspended', 'revoke' => 'revoked'][$data['action']];
                $this->licenses->changeState($licenseId, $state, $data['reason'], $request->user()->id);
            }
        } catch (LicenseException $error) {
            return back()->withErrors(['action' => $error->getMessage()]);
        }
        $message = match ($data['action']) {
            'activate' => 'License activated by an administrator.',
            'reissue', 'reassign' => $delivery === 'queued' ? 'Key saved securely and queued until activation emails are enabled.' : 'License action recorded; key email sent.',
            default => 'License action recorded.',
        };
        return back()->with('status', $message);
    }

    public function orders(): View
    {
        return view('admin.orders.index', ['orders' => DB::table('purchase_orders as o')
            ->join('customer_companies as c', 'c.id', '=', 'o.company_id')
            ->leftJoin('payment_transactions as p', 'p.purchase_order_id', '=', 'o.id')
            ->select('o.*', 'c.display_name as company_name', 'p.id as payment_id', 'p.status as payment_status', 'p.method as payment_method')
            ->orderByDesc('o.created_at')->paginate(25)]);
    }

    public function createOrder(): View
    {
        return view('admin.orders.create', ['companies' => DB::table('customer_companies')->where('status', 'active')->orderBy('display_name')->get()]);
    }

    public function storeOrder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'uuid', 'exists:customer_companies,id'],
            'channel' => ['required', 'in:bank_transfer,b2b_request'],
            'seat_quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'unit_amount_minor' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'term_months' => ['nullable', 'integer', 'between:1,120'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $orderId = (string) Str::uuid();
        $paymentId = (string) Str::uuid();
        $lineId = (string) Str::uuid();
        $orderNumber = 'LIC-'.now('UTC')->format('Ymd').'-'.strtoupper(Str::random(8));
        $total = (int) $data['seat_quantity'] * (int) $data['unit_amount_minor'];
        abort_if($total > PHP_INT_MAX, 422, 'Order total is too large.');
        DB::transaction(function () use ($data, $orderId, $paymentId, $lineId, $orderNumber, $total, $request): void {
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            DB::table('purchase_orders')->insert([
                'id' => $orderId, 'company_id' => $data['company_id'], 'created_by_admin_user_id' => $request->user()->id,
                'order_number' => $orderNumber, 'channel' => $data['channel'], 'status' => 'payment_review',
                'currency' => $data['currency'], 'total_amount_minor' => $total, 'submitted_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('purchase_order_lines')->insert([
                'id' => $lineId, 'purchase_order_id' => $orderId, 'product_code' => 'user-license',
                'seat_quantity' => $data['seat_quantity'], 'unit_amount_minor' => $data['unit_amount_minor'],
                'currency' => $data['currency'], 'term_months' => $data['term_months'] ?? null, 'created_at' => $now,
            ]);
            DB::table('payment_transactions')->insert([
                'id' => $paymentId, 'purchase_order_id' => $orderId,
                'method' => $data['channel'] === 'b2b_request' ? 'b2b_invoice' : 'bank_transfer',
                'status' => 'pending_verification', 'amount_minor' => $total, 'currency' => $data['currency'],
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('purchase_order_reviews')->insert([
                'id' => (string) Str::uuid(), 'purchase_order_id' => $orderId, 'reviewer_admin_user_id' => $request->user()->id,
                'decision' => 'created', 'reason' => $data['reason'], 'decided_at' => $now,
            ]);
            $this->audit->record('purchase_order.create', [
                'admin_id' => $request->user()->id, 'actor_kind' => 'admin', 'company_id' => $data['company_id'],
                'purchase_order_id' => $orderId, 'payment_transaction_id' => $paymentId,
                'reason' => $data['reason'], 'summary' => ['order_number' => $orderNumber, 'seat_quantity' => (int) $data['seat_quantity']],
            ]);
        });
        return redirect()->route('admin.orders')->with('status', 'Order created. Seats will be granted only after verified settlement.');
    }

    public function quoteOrder(Request $request, string $orderId): RedirectResponse
    {
        $data = $request->validate([
            'unit_amount_minor' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
            'term_months' => ['nullable', 'integer', 'between:1,120'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            DB::transaction(function () use ($request, $orderId, $data): void {
                $order = DB::table('purchase_orders')->where('id', $orderId)->lockForUpdate()->first();
                if (! $order || $order->status !== 'submitted') {
                    throw new LicenseException('ORDER_NOT_QUOTABLE', 'Only a new purchase request can be quoted.', 409);
                }
                if ($order->channel === 'payment_gateway') {
                    throw new LicenseException('PAYMENT_PROVIDER_UNCONFIGURED', 'No payment gateway has been selected or configured yet.', 409);
                }
                $line = DB::table('purchase_order_lines')->where('purchase_order_id', $orderId)->lockForUpdate()->first();
                if (! $line) {
                    throw new LicenseException('ORDER_HAS_NO_LINES', 'The purchase request has no line items.', 409);
                }
                $total = (int) $line->seat_quantity * (int) $data['unit_amount_minor'];
                if ($total > PHP_INT_MAX) {
                    throw new LicenseException('ORDER_TOTAL_TOO_LARGE', 'The order total is too large.', 422);
                }
                $now = now('UTC')->format('Y-m-d H:i:s.u');
                DB::table('purchase_order_lines')->where('id', $line->id)->update([
                    'unit_amount_minor' => $data['unit_amount_minor'], 'currency' => $data['currency'], 'term_months' => $data['term_months'] ?? null,
                ]);
                DB::table('purchase_orders')->where('id', $orderId)->update([
                    'currency' => $data['currency'], 'total_amount_minor' => $total, 'status' => 'awaiting_payment', 'updated_at' => $now,
                ]);
                DB::table('payment_transactions')->insert([
                    'id' => (string) Str::uuid(), 'purchase_order_id' => $orderId,
                    'method' => $order->channel === 'b2b_request' ? 'b2b_invoice' : 'bank_transfer',
                    'status' => 'pending_verification', 'amount_minor' => $total, 'currency' => $data['currency'],
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                DB::table('purchase_order_reviews')->insert([
                    'id' => (string) Str::uuid(), 'purchase_order_id' => $orderId,
                    'reviewer_admin_user_id' => $request->user()->id, 'decision' => 'quoted',
                    'reason' => $data['reason'], 'decided_at' => $now,
                ]);
                $this->audit->record('purchase_order.quote', [
                    'admin_id' => $request->user()->id, 'actor_kind' => 'admin', 'company_id' => $order->company_id,
                    'purchase_order_id' => $orderId, 'reason' => $data['reason'],
                    'summary' => ['unit_amount_minor' => (int) $data['unit_amount_minor'], 'currency' => $data['currency']],
                ]);
            }, attempts: 3);
        } catch (LicenseException $error) {
            return back()->withErrors(['decision' => $error->getMessage()]);
        }
        return back()->with('status', 'Quote recorded. The customer may submit transfer evidence; seats remain unavailable until settlement is verified.');
    }

    public function reviewPayment(Request $request, string $paymentId): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:verified,rejected'], 'reason' => ['required', 'string', 'max:1000'],
            'verified_amount_minor' => ['required_if:decision,verified', 'integer', 'min:0'],
            'currency' => ['required_if:decision,verified', 'regex:/^[A-Z]{3}$/'],
            'settlement_reference' => ['required_if:decision,verified', 'string', 'max:190'],
            'bank_code' => ['nullable', 'string', 'max:40'],
        ]);
        try {
            if ($data['decision'] === 'verified') {
                $this->entitlements->settlePayment($paymentId, $request->user()->id, $data['reason'], (int) $data['verified_amount_minor'], $data['currency'], $data['settlement_reference'], $data['bank_code'] ?? null);
            } else {
                $this->entitlements->rejectPayment($paymentId, $request->user()->id, $data['reason']);
            }
        } catch (LicenseException $error) {
            return back()->withErrors(['decision' => $error->getMessage()]);
        }
        return back()->with('status', 'Payment decision recorded.');
    }

    public function settings(): View
    {
        return view('admin.settings', ['settings' => DB::table('platform_security_settings')->where('id', 1)->first()]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'allow_license_reassignment' => ['nullable', 'boolean'],
            'activation_email_enabled' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'max:1000'],
            'mfa_code' => ['required', 'regex:/^\d{6}$/'],
        ]);
        abort_unless($request->user()->mfa_secret_ciphertext && app(\App\Services\MfaTotp::class)->verify($request->user()->mfa_secret_ciphertext, $data['mfa_code']), 403, 'MFA verification failed.');
        $emailEnabled = (bool) ($data['activation_email_enabled'] ?? false);
        if ($emailEnabled && in_array(config('mail.default'), ['log', 'array'], true)) {
            return back()->withErrors(['activation_email_enabled' => 'Configure a private SMTP or mail provider before enabling activation emails.'])->withInput();
        }
        DB::transaction(function () use ($data, $request, $emailEnabled): void {
            $settings = DB::table('platform_security_settings')->where('id', 1)->lockForUpdate()->first();
            $enabled = (bool) ($data['allow_license_reassignment'] ?? false);
            DB::table('platform_security_settings')->where('id', 1)->update([
                'allow_license_reassignment' => $enabled, 'activation_email_enabled' => $emailEnabled, 'revision' => $settings->revision + 1,
                'updated_by_admin_user_id' => $request->user()->id, 'update_reason' => $data['reason'], 'updated_at' => now('UTC'),
            ]);
            $this->audit->record('settings.security', [
                'admin_id' => $request->user()->id, 'actor_kind' => 'admin', 'reason' => $data['reason'],
                'summary' => ['allow_license_reassignment' => $enabled, 'activation_email_enabled' => $emailEnabled, 'revision' => $settings->revision + 1],
            ]);
        });
        $queued = $emailEnabled ? $this->licenses->flushQueuedActivationEmails($request->user()->id) : null;
        $message = $queued
            ? "Security setting updated. Queued activation emails: {$queued['sent']} sent, {$queued['failed']} failed, {$queued['expired']} expired."
            : 'Security setting updated.';
        return back()->with('status', $message);
    }

    public function audit(): View
    {
        return view('admin.audit', ['events' => DB::table('audit_events as a')->leftJoin('admin_users as u', 'u.id', '=', 'a.actor_admin_user_id')
            ->leftJoin('customer_companies as c', 'c.id', '=', 'a.customer_company_id')
            ->select('a.*', 'u.name as actor_name', 'c.display_name as company_name')
            ->orderByDesc('a.occurred_at')->paginate(50)]);
    }
}
