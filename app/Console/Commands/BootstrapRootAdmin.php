<?php

namespace App\Console\Commands;

use App\Models\AdminPermission;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Services\MfaTotp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class BootstrapRootAdmin extends Command
{
    protected $signature = 'app:bootstrap-root {email} {name}';
    protected $description = 'Create the first platform owner account with mandatory MFA.';

    public function handle(MfaTotp $totp): int
    {
        if (AdminUser::query()->exists()) {
            $this->components->error('Bootstrap is closed because an admin account already exists.');
            return self::FAILURE;
        }

        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->components->error('A valid email address is required.');
            return self::FAILURE;
        }

        $password = $this->secret('Choose a strong root password');
        if (strlen((string) $password) < 14) {
            $this->components->error('Use at least 14 characters for the initial password.');
            return self::FAILURE;
        }
        $secret = $totp->secret();

        DB::transaction(function () use ($email, $password, $secret): void {
            $permissions = [
                'tenant.manage', 'entitlement.grant', 'entitlement.adjust', 'license.issue.direct',
                'license.view', 'license.suspend', 'license.revoke', 'license.renew', 'instance.manage',
                'payment.review', 'payment.refund.record', 'audit.view', 'admin.manage', 'settings.manage', 'license.manage',
            ];
            foreach ($permissions as $code) {
                AdminPermission::firstOrCreate(['code' => $code], ['description' => str_replace('.', ' ', $code)]);
            }
            $role = AdminRole::firstOrCreate(['code' => 'root'], ['name' => 'Platform owner']);
            $role->permissions()->sync(AdminPermission::whereIn('code', $permissions)->pluck('id'));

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

        $this->components->info('Root account created. Scan or import this TOTP URI into an authenticator now:');
        $this->line($totp->provisioningUri($secret, $email));
        $this->warn('The MFA secret is shown only once. Store it in the approved authenticator before closing this terminal.');
        return self::SUCCESS;
    }
}
