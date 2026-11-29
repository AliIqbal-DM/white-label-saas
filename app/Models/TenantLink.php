<?php

namespace App\Models;

use App\Enums\LinkType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A sidebar or footer link shown inside one tenant.
 * Stored centrally, like branding, so a central admin can edit it
 * without opening the tenant database.
 *
 * @property string $tenant_id
 * @property LinkType $type
 * @property string $label
 * @property string $url
 * @property string|null $icon
 * @property int $sort_order
 */
class TenantLink extends Model
{
    use CentralConnection;

    protected $fillable = [
        'tenant_id',
        'type',
        'label',
        'url',
        'icon',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'type' => LinkType::class,
            'sort_order' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
