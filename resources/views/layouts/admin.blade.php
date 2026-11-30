<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'License Control') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="app-shell d-flex">
    <aside class="sidebar flex-shrink-0 p-3" data-sidebar>
        <a href="{{ route('admin.dashboard') }}" class="d-flex align-items-center gap-2 text-decoration-none text-white px-2 py-3 mb-4">
            <span class="brand-mark">L</span><span class="fw-semibold">License Desk</span>
        </a>
        <div class="text-uppercase small fw-semibold px-2 mb-2 opacity-50">Workspace</div>
        <nav class="d-grid gap-1">
            @if(auth()->user()->hasPermission('audit.view')) <a class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><span>⌂</span> Overview</a>@endif
            @if(auth()->user()->hasPermission('tenant.manage')) <a class="{{ request()->routeIs('admin.companies*') ? 'active' : '' }}" href="{{ route('admin.companies') }}"><span>▦</span> Companies</a>@endif
            @if(auth()->user()->hasPermission('license.view')) <a class="{{ request()->routeIs('admin.licenses*') ? 'active' : '' }}" href="{{ route('admin.licenses') }}"><span>✳</span> Licenses</a>@endif
            @if(auth()->user()->hasPermission('payment.review')) <a class="{{ request()->routeIs('admin.orders*') ? 'active' : '' }}" href="{{ route('admin.orders') }}"><span>◇</span> Orders & payments</a>@endif
            @if(auth()->user()->hasPermission('audit.view')) <a class="{{ request()->routeIs('admin.audit') ? 'active' : '' }}" href="{{ route('admin.audit') }}"><span>≋</span> Audit history</a>@endif
            @if(auth()->user()->hasPermission('settings.manage')) <a class="{{ request()->routeIs('admin.settings') ? 'active' : '' }}" href="{{ route('admin.settings') }}"><span>⚙</span> Security settings</a>@endif
            <a class="{{ request()->routeIs('admin.guide') ? 'active' : '' }}" href="{{ route('admin.guide') }}"><span>?</span> คู่มือภาษาไทย</a>
        </nav>
        <div class="mt-auto pt-5 px-2 small opacity-50">Central licensing · v2 API</div>
    </aside>

    <div class="flex-grow-1 min-w-0">
        <header class="topbar d-flex align-items-center justify-content-between px-3 px-lg-4">
            <div class="d-flex align-items-center gap-3">
                <button type="button" class="btn btn-light mobile-menu" data-sidebar-toggle aria-label="Open navigation">☰</button>
                <span class="small text-secondary">Platform control plane</span>
            </div>
            <div class="d-flex align-items-center gap-3">
                <div class="text-end d-none d-sm-block"><div class="small fw-semibold">{{ auth()->user()->name }}</div><div class="small text-secondary">{{ auth()->user()->email }}</div></div>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Sign out</button></form>
            </div>
        </header>
        <main class="container-fluid px-3 px-lg-4 py-4 py-lg-5">
            @if(session('status')) <div class="alert alert-success border-0 shadow-sm" role="status">{{ session('status') }}</div>@endif
            @if($errors->any()) <div class="alert alert-danger border-0 shadow-sm" role="alert"><div class="fw-semibold mb-1">Please review the highlighted information</div><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
