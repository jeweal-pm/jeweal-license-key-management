<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Company license portal</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="min-vh-100 d-flex align-items-center justify-content-center p-3"><main class="panel-card p-4 p-md-5 w-100" style="max-width:540px">
    <div class="d-flex align-items-center gap-2 mb-4"><span class="brand-mark">L</span><span class="fw-semibold">Company License Portal</span></div>
    <div class="small text-uppercase text-success fw-semibold mb-2">GMS identity federation</div><h1 class="h3 page-title">Sign in with your company account</h1><p class="text-secondary">This portal verifies a short-lived, signed assertion from your registered GMS identity provider. Passwords are never entered or stored here.</p>
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @if(config('license.portal_start_url'))<a class="btn btn-primary w-100 py-2" href="{{ config('license.portal_start_url') }}">Continue to GMS sign in</a>@else<div class="alert alert-warning mb-0">GMS SSO is not configured yet. Set <code>GMS_SSO_START_URL</code>, the trusted issuer/public key, audience, and callback integration before enabling customer access.</div>@endif
    <p class="small text-secondary mt-4 mb-0">A company Super Admin membership must be provisioned by the platform owner before first sign in.</p>
</main></body></html>
