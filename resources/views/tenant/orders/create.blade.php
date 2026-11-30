@extends('layouts.tenant')
@section('title', 'Purchase request')
@section('content')
<div class="mb-4"><a class="small text-decoration-none" href="{{ route('tenant.orders') }}">← Purchase requests</a><h1 class="h2 page-title mt-2">Request more seats</h1><p class="text-secondary">A request is not a payment and does not increase available capacity.</p></div>
<div class="panel-card p-4 p-lg-5" style="max-width:760px"><form method="post" action="{{ route('tenant.orders.store') }}" class="row g-3">@csrf
    <div class="col-md-4"><label class="form-label" for="seat_quantity">Seat quantity</label><input class="form-control" type="number" min="1" max="100000" id="seat_quantity" name="seat_quantity" required></div>
    <div class="col-md-4"><label class="form-label" for="channel">Purchase channel</label><select class="form-select" id="channel" name="channel"><option value="bank_transfer">Bank transfer</option><option value="b2b_request">B2B purchase order</option></select></div>
    <div class="col-md-4"><label class="form-label" for="currency">Currency</label><input class="form-control text-uppercase" id="currency" name="currency" value="USD" maxlength="3" required></div>
    <div class="col-12"><label class="form-label" for="details">Purchase details <span class="text-secondary">(optional)</span></label><textarea class="form-control" id="details" name="details" rows="3" maxlength="2000" placeholder="Purchase order reference, billing requirements, or questions"></textarea></div>
    <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
    <div class="col-12"><div class="alert alert-warning small mb-0">Finance will prepare a quote/instructions. Uploading a transfer slip will not grant seats until the funds are independently verified.</div></div>
    <div class="col-12 d-flex justify-content-end gap-2"><a class="btn btn-light" href="{{ route('tenant.orders') }}">Cancel</a><button class="btn btn-primary">Send request</button></div>
</form></div>
@endsection
