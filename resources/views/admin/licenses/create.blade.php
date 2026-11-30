@extends('layouts.admin')
@section('title', 'Issue license')
@section('content')
<div class="mb-4"><a class="small text-decoration-none" href="{{ route('admin.licenses') }}">← Licenses</a><h1 class="h2 page-title mt-2">Issue a user license</h1><p class="text-secondary">The selected email receives a one-time activation key. The full key is never displayed to staff.</p></div>
<div class="panel-card p-4 p-lg-5" style="max-width:820px"><form method="post" action="{{ route('admin.licenses.store') }}" class="row g-3">@csrf
    <div class="col-12"><label class="form-label" for="instance_id">Managed instance</label><select class="form-select" id="instance_id" name="instance_id" required><option value="">Select an instance</option>@foreach($instances as $instance)<option value="{{ $instance->instance_id }}" @selected(old('instance_id') === $instance->instance_id)>{{ $instance->company_name }} · {{ $instance->instance_name }} ({{ $instance->instance_id }})</option>@endforeach</select></div>
    <div class="col-md-8"><label class="form-label" for="email">GMS login email</label><input class="form-control" type="email" id="email" name="email" value="{{ old('email') }}" maxlength="190" required><div class="form-text">This is the canonical GMS login email, not a separate contact address.</div></div>
    <div class="col-md-4"><label class="form-label" for="type">License type</label><select class="form-select" id="type" name="type" required><option value="paid">Paid</option><option value="trial" @selected(old('type') === 'trial')>Trial</option></select></div>
    <div class="col-md-6"><label class="form-label" for="starts_at">Starts at (UTC)</label><input class="form-control" type="datetime-local" id="starts_at" name="starts_at" value="{{ old('starts_at', now('UTC')->format('Y-m-d\TH:i')) }}"></div>
    <div class="col-md-6"><label class="form-label" for="expires_at">Expires at (UTC)</label><input class="form-control" type="datetime-local" id="expires_at" name="expires_at" value="{{ old('expires_at') }}" required></div>
    <div class="col-12"><label class="form-label" for="reason">Issuance reason</label><textarea class="form-control" id="reason" name="reason" rows="2" required>{{ old('reason') }}</textarea><div class="form-text">If no seat is available, direct staff issuance creates a one-seat owner grant in the same transaction.</div></div>
    <div class="col-12"><label class="form-label" for="note">Internal note <span class="text-secondary">(optional)</span></label><textarea class="form-control" id="note" name="note" rows="2">{{ old('note') }}</textarea></div>
    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">
    <div class="col-12 d-flex justify-content-end gap-2 pt-2"><a class="btn btn-light" href="{{ route('admin.licenses') }}">Cancel</a><button class="btn btn-primary" type="submit">Issue and email key</button></div>
</form></div>
@endsection
