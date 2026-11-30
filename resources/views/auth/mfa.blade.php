<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Verify MFA</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="min-vh-100 d-flex align-items-center justify-content-center p-3">
<div class="panel-card p-4 p-md-5 w-100" style="max-width:460px">
    <div class="small text-uppercase text-success fw-semibold mb-2">Second factor</div><h1 class="h3 page-title">Verify your sign-in</h1><p class="text-secondary mb-4">Enter the current six-digit code from your authenticator app.</p>
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('login.mfa.verify') }}" class="vstack gap-3">@csrf
        <div><label class="form-label" for="code">Authenticator code</label><input class="form-control form-control-lg text-center font-monospace" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus></div>
        <button class="btn btn-primary py-2" type="submit">Verify and sign in</button>
    </form>
</div></body></html>
