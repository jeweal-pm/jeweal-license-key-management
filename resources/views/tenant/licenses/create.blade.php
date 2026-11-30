@extends('layouts.tenant')
@section('title', 'Add licensed user')
@section('content')
<div class="mb-4"><a class="small text-decoration-none" href="{{ route('tenant.licenses') }}">← Licensed users</a><h1 class="h2 page-title mt-2">Add a licensed user</h1><p class="text-secondary">The license service reserves one company seat, creates a one-time key, and emails it to the user's GMS login address.</p></div>
<div class="panel-card p-4 p-lg-5" style="max-width:800px"><form method="post" action="{{ route('tenant.licenses.store') }}" class="row g-3">@csrf
    <div class="col-12"><label class="form-label" for="instance_id">Managed GMS instance</label><select class="form-select" id="instance_id" name="instance_id" required><option value="">Choose instance</option>@foreach($instances as $instance)<option value="{{ $instance->instance_id }}">{{ $instance->display_name }} · {{ $instance->instance_id }}</option>@endforeach</select></div>
    <div class="col-md-8"><label class="form-label" for="email">GMS login email</label><input class="form-control" type="email" id="email" name="email" maxlength="190" required><div class="form-text">This email must match the user's GMS login.</div></div>
    <div class="col-md-4"><label class="form-label" for="type">License type</label><select class="form-select" id="type" name="type"><option value="paid">Paid</option><option value="trial">Trial</option></select></div>
    <div class="col-md-6"><label class="form-label" for="starts_at">Starts at (UTC)</label><input class="form-control" type="datetime-local" id="starts_at" name="starts_at" value="{{ now('UTC')->format('Y-m-d\TH:i') }}"></div>
    <div class="col-md-6"><label class="form-label" for="expires_at">Expires at (UTC)</label><input class="form-control" type="datetime-local" id="expires_at" name="expires_at" required></div>
    <div class="col-12"><label class="form-label" for="note">Internal note <span class="text-secondary">(optional)</span></label><textarea class="form-control" id="note" name="note" rows="2" maxlength="2000"></textarea></div>
    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
    <div class="col-12"><div class="alert alert-info small mb-0">{{ $instances->count() }} active managed instance(s) · available seat balance is checked again when you submit.</div></div>
    <div class="col-12 d-flex justify-content-end gap-2"><a class="btn btn-light" href="{{ route('tenant.licenses') }}">Cancel</a><button class="btn btn-primary">Reserve seat and email key</button></div>
</form></div>
@endsection
