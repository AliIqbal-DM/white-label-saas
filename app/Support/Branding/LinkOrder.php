<?php

namespace App\Support\Branding;

use App\Enums\LinkType;
use App\Models\Tenant;
use App\Models\TenantLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sidebar and footer links keep a contiguous sort_order starting at 1.
 */
class LinkOrder
{
    public function move(Tenant $tenant, TenantLink $link, string $direction): void
    {
        $links = $this->ordered($tenant, $link->type);
        $index = $links->search(fn (TenantLink $item) => $item->is($link));

        if ($index === false) {
            return;
        }

        $target = $direction === 'up' ? $index - 1 : $index + 1;
        $items = $links->values()->all();

        if ($target >= 0 && $target < count($items)) {
            [$items[$index], $items[$target]] = [$items[$target], $items[$index]];
        }

        $this->write($items);
    }

    public function resequence(Tenant $tenant, LinkType $type): void
    {
        $this->write($this->ordered($tenant, $type)->all());
    }

    /**
     * @return Collection<int, TenantLink>
     */
    private function ordered(Tenant $tenant, LinkType $type): Collection
    {
        return $tenant->links()
            ->where('type', $type->value)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<int, TenantLink>  $links
     */
    private function write(array $links): void
    {
        DB::transaction(function () use ($links) {
            foreach (array_values($links) as $index => $link) {
                $order = $index + 1;

                if ($link->sort_order !== $order) {
                    $link->update(['sort_order' => $order]);
                }
            }
        });
    }
}
