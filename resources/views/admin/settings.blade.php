@extends('layouts.admin')
@section('title', 'Security settings')
@section('content')
<div class="mb-4"><div class="small text-uppercase text-success fw-semibold mb-2">Platform security</div><h1 class="h2 page-title mb-1">Security settings</h1><p class="text-secondary">Owner-controlled switches require a reason, fresh MFA, and an audit event.</p></div>
<section class="panel-card p-4 p-lg-5" style="max-width:780px">
<form method="post" action="{{ route('admin.settings.update') }}" class="vstack gap-3">@csrf @method('PUT')
    <div class="border rounded-3 p-3">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-3"><div><h2 class="h5 mb-1">Activation email</h2><p class="text-secondary small mb-0">When disabled, new keys are stored encrypted. They can be emailed for 24 hours; queue processing then invalidates expired keys.</p></div><span class="badge rounded-pill {{ $settings->activation_email_enabled ? 'badge-soft' : 'text-bg-secondary' }}">{{ $settings->activation_email_enabled ? 'Enabled' : 'Disabled' }}</span></div>
        <div class="form-check form-switch"><input type="hidden" name="activation_email_enabled" value="0"><input class="form-check-input" type="checkbox" role="switch" id="activation_email_enabled" name="activation_email_enabled" value="1" @checked($settings->activation_email_enabled)><label class="form-check-label" for="activation_email_enabled">Enable activation email delivery</label></div>
        @error('activation_email_enabled')<div class="text-danger small mt-2">{{ $message }}</div>@enderror
        @if(in_array(config('mail.default'), ['log', 'array'], true))<div class="form-text mt-2">Configure SMTP or another private mail transport before enabling email. Current mailer is a non-delivery driver.</div>@endif
    </div>
    <div class="border rounded-3 p-3">
        <div class="d-flex justify-content-between align-items-start gap-3 mb-3"><div><h2 class="h5 mb-1">License reassignment</h2><p class="text-secondary small mb-0">Allow a company Super Admin to transfer an active license to a replacement email using the same seat and exact remaining expiry.</p></div><span class="badge rounded-pill {{ $settings->allow_license_reassignment ? 'badge-soft' : 'text-bg-secondary' }}">{{ $settings->allow_license_reassignment ? 'Enabled' : 'Disabled' }}</span></div>
        <div class="form-check form-switch"><input type="hidden" name="allow_license_reassignment" value="0"><input class="form-check-input" type="checkbox" role="switch" id="allow_license_reassignment" name="allow_license_reassignment" value="1" @checked($settings->allow_license_reassignment)><label class="form-check-label" for="allow_license_reassignment">Enable license reassignment</label></div>
    </div>
    <div><label class="form-label" for="reason">Reason for change</label><textarea class="form-control" id="reason" name="reason" rows="3" required></textarea></div>
    <div><label class="form-label" for="mfa_code">Confirm with authenticator code</label><input class="form-control font-monospace" id="mfa_code" name="mfa_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></div>
    <button class="btn btn-primary align-self-start">Save security setting</button>
</form><hr><dl class="row small mb-0"><dt class="col-4 text-secondary">Revision</dt><dd class="col-8">{{ $settings->revision }}</dd><dt class="col-4 text-secondary">Last updated</dt><dd class="col-8">{{ $settings->updated_at ?: 'Never' }}</dd><dt class="col-4 text-secondary">Updated by</dt><dd class="col-8">{{ $settings->updated_by_admin_user_id ?: 'System default' }}</dd></dl></section>
@endsection
