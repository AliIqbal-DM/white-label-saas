<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * The only readable copy of the first admin's password. It is encrypted
 * with APP_KEY and deleted the first time the owner sets their own password.
 * Rotating APP_KEY makes this ciphertext unreadable. Callers catch
 * DecryptException and treat the copy as no longer available.
 *
 * CentralConnection: the owner changes their password on a tenant request,
 * where the default connection is the tenant database. This row is deleted
 * from that context, so the model has to stay on the central connection.
 */
class TenantAdminCredential extends Model
{
    use CentralConnection;

    protected $fillable = [
        'tenant_id',
        'user_id',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * False when the row cannot be decrypted, including after APP_KEY changes.
     */
    public function isReadable(): bool
    {
        try {
            return is_string($this->password) && $this->password !== '';
        } catch (DecryptException) {
            return false;
        }
    }
}
