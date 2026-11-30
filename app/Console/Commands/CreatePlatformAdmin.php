<?php

namespace App\Console\Commands;

use App\Models\AdminPermission;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Services\MfaTotp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CreatePlatformAdmin extends Command
{
    protected $signature = 'app:admin-create {email} {name} {role=finance}';
    protected $description = 'Provision a platform staff account with least-privilege role and required MFA.';

    public function handle(MfaTotp $totp): int
    {
        $permissionsByRole = [
            'finance' => ['payment.review', 'payment.refund.record', 'audit.view'],
            'operator' => ['tenant.manage', 'instance.manage', 'license.view', 'license.issue.direct', 'license.suspend', 'license.revoke', 'license.renew', 'audit.view'],
            'auditor' => ['license.view', 'audit.view'],
        ];
        $roleCode = (string) $this->argument('role');
        if (! isset($permissionsByRole[$roleCode])) {
            $this->components->error('Role must be finance, operator, or auditor. Root is created only by app:bootstrap-root.');
            return self::FAILURE;
        }
        if (! AdminUser::query()->exists() || ! AdminRole::where('code', 'root')->exists()) {
            $this->components->error('Bootstrap the platform owner first.');
            return self::FAILURE;
        }

        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || AdminUser::where('email_normalized', $email)->exists()) {
            $this->components->error('The email is invalid or already in use.');
            return self::FAILURE;
        }
        $password = $this->secret('Choose a strong staff password');
        if (strlen((string) $password) < 14) {
            $this->components->error('Use at least 14 characters for the initial password.');
            return self::FAILURE;
        }
        $secret = $totp->secret();

        DB::transaction(function () use ($email, $password, $secret, $roleCode, $permissionsByRole): void {
            foreach ($permissionsByRole[$roleCode] as $code) {
                AdminPermission::firstOrCreate(['code' => $code], ['description' => str_replace('.', ' ', $code)]);
            }
            $role = AdminRole::firstOrCreate(['code' => $roleCode], ['name' => ucfirst($roleCode)]);
            $role->permissions()->sync(AdminPermission::whereIn('code', $permissionsByRole[$roleCode])->pluck('id'));

            $admin = new AdminUser;
            $admin->name = (string) $this->argument('name');
            $admin->email = $email;
            $admin->email_normalized = $email;
            $admin->password = Hash::make((string) $password);
            $admin->status = 'active';
            $admin->mfa_secret_ciphertext = $secret;
            $admin->mfa_enabled_at = now('UTC');
            $admin->email_verified_at = now('UTC');
            $admin->save();
            $admin->roles()->attach($role->id, ['granted_at' => now('UTC')]);
        });

        $this->components->info('Staff account created. Configure its authenticator now:');
        $this->line($totp->provisioningUri($secret, $email));
        $this->warn('The MFA secret is shown only once. Store it in the approved authenticator.');
        return self::SUCCESS;
    }
}
