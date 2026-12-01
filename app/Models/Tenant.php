<?php

namespace App\Models;

use App\Enums\LinkType;
use App\Enums\TenantStatus;
use App\Support\Branding\BrandingCache;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * A tenant owns one database and one or more domains.
 * The database, migrations, first admin, and branding are applied by
 * App\Jobs\ProvisionTenantJob, not while the tenant row is saved.
 *
 * @property TenantStatus $status
 * @property string|null $provisioning_step
 * @property string|null $provisioning_error
 * @property Carbon|null $provisioned_at
 * @property Carbon|null $suspended_at
 * @property-read Domain|null $primaryDomain
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    /**
     * Columns listed here are real table columns. Anything else is stored
     * in the JSON `data` column by the package, which would hide status
     * from a normal SQL update.
     *
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'status',
            'suspended_at',
            'provisioning_step',
            'provisioning_error',
            'provisioned_at',
            'created_at',
            'updated_at',
        ];
    }

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'suspended_at' => 'datetime',
            'provisioned_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The cached app name falls back to this column when no branding
        // row sets one. A rename has to drop that entry or the old name sticks.
        static::updated(function (Tenant $tenant) {
            if ($tenant->wasChanged('name')) {
                app(BrandingCache::class)->forget($tenant);
            }
        });
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::Active;
    }

    public function isSuspended(): bool
    {
        return $this->status === TenantStatus::Suspended;
    }

    public function isProvisioning(): bool
    {
        return $this->status === TenantStatus::Provisioning;
    }

    public function isFailed(): bool
    {
        return $this->status === TenantStatus::Failed;
    }

    public function branding(): HasOne
    {
        return $this->hasOne(TenantBranding::class);
    }

    public function adminCredential(): HasOne
    {
        return $this->hasOne(TenantAdminCredential::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(TenantLink::class)->orderBy('sort_order');
    }

    public function sidebarLinks(): HasMany
    {
        return $this->links()->where('type', LinkType::Sidebar->value);
    }

    public function footerLinks(): HasMany
    {
        return $this->links()->where('type', LinkType::Footer->value);
    }

    protected function primaryDomain(): Attribute
    {
        return Attribute::get(function () {
            return $this->domains->firstWhere('is_primary', true);
        });
    }
}
