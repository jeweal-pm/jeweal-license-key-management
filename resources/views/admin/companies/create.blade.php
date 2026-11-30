@extends('layouts.admin')
@section('title', 'Register company')
@section('content')
<div class="mb-4"><a class="small text-decoration-none" href="{{ route('admin.companies') }}">← Companies</a><h1 class="h2 page-title mt-2">Register a company</h1><p class="text-secondary">New tenants start unverified with zero seats. Verify the organization before registering instances.</p></div>
<div class="panel-card p-4 p-lg-5" style="max-width:760px"><form method="post" action="{{ route('admin.companies.store') }}" class="row g-3">@csrf
    <div class="col-md-6"><label class="form-label" for="company_code">Company code</label><input class="form-control" id="company_code" name="company_code" value="{{ old('company_code') }}" maxlength="40" required><div class="form-text">Unique internal identifier, letters/numbers/dashes.</div></div>
    <div class="col-md-6"><label class="form-label" for="display_name">Display name</label><input class="form-control" id="display_name" name="display_name" value="{{ old('display_name') }}" maxlength="150" required></div>
    <div class="col-12"><label class="form-label" for="legal_name">Legal name</label><input class="form-control" id="legal_name" name="legal_name" value="{{ old('legal_name') }}" maxlength="190" required></div>
    <div class="col-12"><label class="form-label" for="billing_contact_email">Billing contact email <span class="text-secondary">(optional)</span></label><input class="form-control" type="email" id="billing_contact_email" name="billing_contact_email" value="{{ old('billing_contact_email') }}" maxlength="190"></div>
    <div class="col-12 d-flex justify-content-end gap-2 pt-2"><a class="btn btn-light" href="{{ route('admin.companies') }}">Cancel</a><button class="btn btn-primary" type="submit">Register company</button></div>
</form></div>
@endsection
