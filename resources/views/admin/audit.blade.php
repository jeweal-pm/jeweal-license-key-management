@extends('layouts.admin')
@section('title', 'Audit history')
@section('content')
<div class="mb-4"><div class="small text-uppercase text-success fw-semibold mb-2">Append-only records</div><h1 class="h2 page-title mb-1">Audit history</h1><p class="text-secondary mb-0">Sensitive values, activation keys, tokens, and credentials are excluded from audit summaries.</p></div>
<section class="panel-card p-3 p-lg-4"><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Time (UTC)</th><th>Action</th><th>Actor</th><th>Company</th><th>Result</th><th>Reason</th></tr></thead><tbody>
@forelse($events as $event)<tr><td class="small text-secondary text-nowrap">{{ $event->occurred_at }}</td><td class="fw-semibold">{{ str_replace('.', ' · ', $event->action) }}</td><td>{{ $event->actor_name ?? ucfirst($event->actor_kind) }}</td><td>{{ $event->company_name ?? '—' }}</td><td><span class="badge rounded-pill {{ $event->outcome === 'success' ? 'badge-soft' : 'text-bg-warning' }}">{{ $event->outcome }}</span></td><td class="small">{{ $event->reason ?: '—' }}</td></tr>@empty<tr><td colspan="6" class="text-center text-secondary py-5">No audit events recorded.</td></tr>@endforelse
</tbody></table></div><div class="pt-3">{{ $events->links() }}</div></section>
@endsection
