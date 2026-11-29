<?php

namespace App\Actions\Branding;

use App\Models\Tenant;
use App\Models\TenantLink;
use App\Support\Branding\LinkOrder;
use Illuminate\Validation\ValidationException;

class DeleteLink
{
    public function __construct(private LinkOrder $order) {}

    public function __invoke(Tenant $tenant, TenantLink $link): void
    {
        if ($link->tenant_id !== $tenant->getTenantKey()) {
            throw ValidationException::withMessages([
                'label' => 'This link belongs to another tenant.',
            ]);
        }

        $type = $link->type;
        $link->delete();
        $this->order->resequence($tenant, $type);
    }
}
