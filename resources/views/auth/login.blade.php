<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Platform sign in</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="min-vh-100 d-flex align-items-center justify-content-center p-3">
<div class="panel-card p-4 p-md-5 w-100" style="max-width:460px">
    <div class="d-flex align-items-center gap-2 mb-4"><span class="brand-mark">L</span><span class="fw-semibold">License Desk</span></div>
    <div class="small text-uppercase text-success fw-semibold mb-2">Platform staff</div>
    <h1 class="h3 page-title mb-2">Sign in securely</h1><p class="text-secondary mb-4">Use your staff account. A one-time authenticator code is required.</p>
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('login.password') }}" class="vstack gap-3">@csrf
        <div><label class="form-label" for="email">Work email</label><input class="form-control" id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required autofocus></div>
        <div><label class="form-label" for="password">Password</label><input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required></div>
        <button class="btn btn-primary py-2 mt-2" type="submit">Continue</button>
    </form>
    <p class="small text-secondary mt-4 mb-0">Accounts are provisioned by the platform owner. Self-registration is disabled.</p>
</div>
</body></html>
