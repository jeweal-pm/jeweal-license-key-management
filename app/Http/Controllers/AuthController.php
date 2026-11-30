<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Services\AuditWriter;
use App\Services\MfaTotp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(private readonly AuditWriter $audit, private readonly MfaTotp $totp) {}

    public function showLogin(): View|RedirectResponse
    {
        return auth()->check() ? redirect()->route('admin.dashboard') : view('auth.login');
    }

    public function password(Request $request): RedirectResponse
    {
        $input = $request->validate(['email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string', 'max:255']]);
        $email = mb_strtolower(trim($input['email']));
        $bucket = 'admin-login:'.hash('sha256', $email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($bucket, 5)) {
            return back()->withErrors(['email' => 'Too many attempts. Please wait before trying again.'])->onlyInput('email');
        }

        $admin = AdminUser::where('email_normalized', $email)->first();
        if (! $admin || $admin->status !== 'active' || ! Hash::check($input['password'], $admin->password)) {
            RateLimiter::hit($bucket, 60);
            $this->audit->record('admin.login', ['actor_kind' => 'admin', 'outcome' => 'failure', 'summary' => ['reason' => 'invalid_credentials']]);
            return back()->withErrors(['email' => 'The email or password is incorrect.'])->onlyInput('email');
        }

        if (! $admin->mfa_enabled_at || ! $admin->mfa_secret_ciphertext) {
            return back()->withErrors(['email' => 'MFA setup is required. Ask the platform owner to complete account setup.'])->onlyInput('email');
        }

        $request->session()->put('mfa_pending_admin_id', $admin->id);
        $request->session()->regenerate();
        RateLimiter::clear($bucket);
        return redirect()->route('login.mfa');
    }

    public function showMfa(Request $request): View|RedirectResponse
    {
        return $request->session()->has('mfa_pending_admin_id') ? view('auth.mfa') : redirect()->route('login');
    }

    public function verifyMfa(Request $request): RedirectResponse
    {
        $input = $request->validate(['code' => ['required', 'regex:/^\d{6}$/']]);
        $id = $request->session()->get('mfa_pending_admin_id');
        $bucket = 'admin-mfa:'.hash('sha256', (string) $id.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($bucket, 5)) {
            return back()->withErrors(['code' => 'Too many attempts. Please wait before trying again.']);
        }

        $admin = AdminUser::whereKey($id)->where('status', 'active')->first();
        if (! $admin || ! $admin->mfa_secret_ciphertext || ! $this->totp->verify($admin->mfa_secret_ciphertext, $input['code'])) {
            RateLimiter::hit($bucket, 60);
            $this->audit->record('admin.mfa.verify', ['admin_id' => $id, 'actor_kind' => 'admin', 'outcome' => 'failure']);
            return back()->withErrors(['code' => 'The authenticator code is invalid.']);
        }

        Auth::login($admin);
        $request->session()->forget('mfa_pending_admin_id');
        $request->session()->regenerate();
        RateLimiter::clear($bucket);
        $admin->forceFill(['last_login_at' => now('UTC')])->save();
        $this->audit->record('admin.login', ['admin_id' => $admin->id, 'actor_kind' => 'admin']);
        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $admin = $request->user();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($admin) {
            $this->audit->record('admin.logout', ['admin_id' => $admin->id, 'actor_kind' => 'admin']);
        }
        return redirect()->route('login');
    }
}
