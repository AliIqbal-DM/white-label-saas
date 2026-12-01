<?php

namespace App\Models;

use App\Enums\TenantRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A tenant user lives in that tenant's database.
 * The tenant guard is only used after tenancy has been initialized.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /**
     * Role and is_owner are not fillable. ProvisionTenantJob and the user
     * actions assign them directly, so a request cannot promote someone
     * or claim ownership by sending those fields.
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => TenantRole::class,
            'is_owner' => 'boolean',
        ];
    }

    public function isOwner(): bool
    {
        return $this->is_owner === true;
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public function isAdmin(): bool
    {
        return $this->role === TenantRole::Admin;
    }

    public function isUser(): bool
    {
        return $this->role === TenantRole::User;
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'owner_id');
    }
}
