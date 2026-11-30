@extends('layouts.admin')
@section('title', 'Create order')
@section('content')
<div class="mb-4"><a class="small text-decoration-none" href="{{ route('admin.orders') }}">← Orders</a><h1 class="h2 page-title mt-2">Create a purchase order</h1><p class="text-secondary">A staff-created order still requires independent settlement review before seats are granted.</p></div>
<div class="panel-card p-4 p-lg-5" style="max-width:800px"><form method="post" action="{{ route('admin.orders.store') }}" class="row g-3">@csrf
    <div class="col-12"><label class="form-label" for="company_id">Company</label><select class="form-select" id="company_id" name="company_id" required><option value="">Select company</option>@foreach($companies as $company)<option value="{{ $company->id }}">{{ $company->display_name }} · {{ $company->company_code }}</option>@endforeach</select></div>
    <div class="col-md-6"><label class="form-label" for="channel">Purchase channel</label><select class="form-select" id="channel" name="channel"><option value="bank_transfer">Bank transfer</option><option value="b2b_request">B2B invoice / purchase order</option><option value="payment_gateway" disabled>Payment gateway (provider not configured)</option></select></div>
    <div class="col-md-3"><label class="form-label" for="seat_quantity">Seats</label><input class="form-control" type="number" min="1" max="100000" id="seat_quantity" name="seat_quantity" required></div>
    <div class="col-md-3"><label class="form-label" for="term_months">Term months</label><input class="form-control" type="number" min="1" max="120" id="term_months" name="term_months"></div>
    <div class="col-md-6"><label class="form-label" for="unit_amount_minor">Price per seat (minor units)</label><input class="form-control" type="number" min="0" max="1000000000" id="unit_amount_minor" name="unit_amount_minor" required><div class="form-text">Example: USD 12.50 is 1250 cents.</div></div>
    <div class="col-md-6"><label class="form-label" for="currency">Currency</label><input class="form-control text-uppercase" id="currency" name="currency" value="USD" maxlength="3" required></div>
    <div class="col-12"><label class="form-label" for="reason">Order reason / reference</label><textarea class="form-control" id="reason" name="reason" rows="2" required></textarea></div>
    <div class="col-12 d-flex justify-content-end gap-2"><a class="btn btn-light" href="{{ route('admin.orders') }}">Cancel</a><button class="btn btn-primary">Create order</button></div>
</form></div>
@endsection
