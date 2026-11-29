<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * White-label colours and files for one tenant.
 * CentralConnection keeps the row on the platform database while a tenant
 * request is initialized, because the default connection is the tenant one then.
 *
 * @property string $tenant_id
 * @property string $app_name
 * @property string|null $logo_path
 * @property string|null $favicon_path
 * @property string $primary_color
 * @property string $accent_color
 * @property string|null $support_email
 */
class TenantBranding extends Model
{
    use CentralConnection;

    protected $fillable = [
        'tenant_id',
        'app_name',
        'logo_path',
        'favicon_path',
        'primary_color',
        'accent_color',
        'support_email',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
