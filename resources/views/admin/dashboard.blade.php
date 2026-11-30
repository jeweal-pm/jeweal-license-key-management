@extends('layouts.admin')
@section('title', 'Overview')
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div><div class="small text-uppercase text-success fw-semibold mb-2">Control plane</div><h1 class="h2 page-title mb-1">Good day, {{ auth()->user()->name }}</h1><p class="text-secondary mb-0">A live view of companies, licensed seats, and payment reviews.</p></div>
    <div class="d-flex gap-2">@if(auth()->user()->hasPermission('tenant.manage'))<a class="btn btn-outline-secondary" href="{{ route('admin.companies.create') }}">Add company</a>@endif @if(auth()->user()->hasPermission('license.issue.direct'))<a class="btn btn-primary" href="{{ route('admin.licenses.create') }}">Issue a license</a>@endif</div>
</div>
<div class="row g-3 mb-4">
    @foreach([['Companies', $companies, $activeCompanies.' active'], ['Managed instances', $instances, 'Central registrations'], ['Licenses', $licenses, $pendingLicenses.' awaiting activation'], ['Seat capacity', $seats->allocated.' / '.$seats->entitled, 'Reserved + assigned']] as [$label, $value, $hint])
    <div class="col-6 col-xl-3"><div class="stat-card"><div class="stat-label">{{ $label }}</div><div class="stat-value mt-2">{{ $value }}</div><div class="small text-secondary mt-1">{{ $hint }}</div></div></div>
    @endforeach
</div>
<div class="row g-3">
    <div class="col-12 col-xl-8"><section class="panel-card p-3 p-lg-4 h-100"><div class="d-flex justify-content-between align-items-center mb-3"><div><h2 class="h5 mb-1">Recent activity</h2><p class="small text-secondary mb-0">Sensitive actions appear in the append-only audit trail.</p></div><a class="small text-decoration-none" href="{{ route('admin.audit') }}">View all →</a></div>
        <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Action</th><th>Actor</th><th>Outcome</th><th>Time (UTC)</th></tr></thead><tbody>
        @forelse($recentAudit as $event)<tr><td class="fw-semibold">{{ str_replace('.', ' · ', $event->action) }}</td><td>{{ $event->actor_name ?? ucfirst($event->actor_kind) }}</td><td><span class="badge rounded-pill {{ $event->outcome === 'success' ? 'badge-soft' : 'text-bg-warning' }}">{{ $event->outcome }}</span></td><td class="text-secondary small">{{ $event->occurred_at }}</td></tr>@empty<tr><td colspan="4" class="text-center text-secondary py-5">No activity recorded yet.</td></tr>@endforelse
        </tbody></table></div></section></div>
    <div class="col-12 col-xl-4"><section class="panel-card p-4 h-100"><div class="small text-uppercase text-success fw-semibold mb-2">Needs attention</div><h2 class="h5 mb-3">Payment review queue</h2><div class="display-5 fw-bold">{{ $pendingPayments }}</div><p class="text-secondary">Transfer evidence and B2B settlement stay pending until finance verifies the cleared funds.</p>@if(auth()->user()->hasPermission('payment.review'))<a class="btn btn-outline-secondary" href="{{ route('admin.orders') }}">Review orders</a>@endif</section></div>
</div>
@endsection
