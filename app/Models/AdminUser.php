<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class AdminUser extends Authenticatable
{
    use HasUuids, Notifiable;

    protected $table = 'admin_users';

    protected $fillable = ['name', 'email', 'email_normalized', 'password', 'status'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret_ciphertext'];

    protected array $permissionCache = [];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'mfa_enabled_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'mfa_secret_ciphertext' => 'encrypted',
        ];
    }

    public function roles()
    {
        return $this->belongsToMany(AdminRole::class, 'admin_user_roles', 'admin_user_id', 'admin_role_id')
            ->withPivot(['granted_by_admin_user_id', 'granted_at']);
    }

    public function hasPermission(string $permission): bool
    {
        return $this->permissionCache[$permission] ??= $this->roles()
            ->whereHas('permissions', fn ($query) => $query->where('code', $permission))
            ->exists();
    }
}
