<?php

namespace App\Actions\Branding;

use App\Models\Tenant;
use App\Models\TenantLink;
use App\Support\Branding\BrandingCache;
use App\Support\Branding\LinkOrder;
use Illuminate\Validation\ValidationException;

class MoveLink
{
    public function __construct(private LinkOrder $order, private BrandingCache $cache) {}

    public function __invoke(Tenant $tenant, TenantLink $link, string $direction): void
    {
        if (! in_array($direction, ['up', 'down'], true)) {
            throw ValidationException::withMessages([
                'direction' => 'A link moves up or down.',
            ]);
        }

        if ($link->tenant_id !== $tenant->getTenantKey()) {
            throw ValidationException::withMessages([
                'label' => 'This link belongs to another tenant.',
            ]);
        }

        $this->order->move($tenant, $link, $direction);
        $this->cache->forget($tenant);
    }
}
