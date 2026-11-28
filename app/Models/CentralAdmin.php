<?php

namespace App\Models;

use App\Enums\CentralRole;
use Database\Factories\CentralAdminFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A central admin lives in the platform database.
 * CentralConnection keeps that true even when a tenant is initialized.
 */
class CentralAdmin extends Authenticatable
{
    /** @use HasFactory<CentralAdminFactory> */
    use CentralConnection, HasFactory;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => CentralRole::class,
        ];
    }
}
