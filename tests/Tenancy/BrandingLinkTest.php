<?php

namespace Tests\Tenancy;

use App\Actions\Branding\DeleteLink;
use App\Actions\Branding\MoveLink;
use App\Actions\Branding\SaveLink;
use App\Models\Tenant;
use App\Models\TenantLink;
use Illuminate\Validation\ValidationException;

class BrandingLinkTest extends TenantTestCase
{
    public function test_sidebar_and_footer_links_stop_at_their_limits(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $save = app(SaveLink::class);

        foreach (range(1, 10) as $number) {
            $save($tenant, [
                'type' => 'sidebar',
                'label' => "Side {$number}",
                'url' => '/side-'.$number,
                'icon' => 'link',
            ]);
        }

        foreach (range(1, 8) as $number) {
            $save($tenant, [
                'type' => 'footer',
                'label' => "Foot {$number}",
                'url' => 'https://acme.test/foot-'.$number,
            ]);
        }

        $this->assertSame(range(1, 10), $this->orders($tenant, 'sidebar'));
        $this->assertSame(range(1, 8), $this->orders($tenant, 'footer'));

        try {
            $save($tenant, [
                'type' => 'sidebar',
                'label' => 'Extra',
                'url' => '/extra',
            ]);
            $this->fail('The sidebar limit should reject another link.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('label', $exception->errors());
        }

        try {
            $save($tenant, [
                'type' => 'footer',
                'label' => 'Extra',
                'url' => '/extra',
            ]);
            $this->fail('The footer limit should reject another link.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('label', $exception->errors());
        }

        $first = $tenant->sidebarLinks()->first();
        $save($tenant, [
            'type' => 'sidebar',
            'label' => 'Renamed',
            'url' => '/renamed',
            'icon' => 'home',
        ], $first);

        $this->assertSame('Renamed', $first->fresh()->label);
        $this->assertSame(10, $tenant->sidebarLinks()->count());

        try {
            $save($tenant, [
                'type' => 'sidebar',
                'label' => 'Script',
                'url' => 'javascript:alert(1)',
            ]);
            $this->fail('A javascript URL must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('url', $exception->errors());
        }
    }

    public function test_reordering_and_deleting_links_stays_contiguous(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $save = app(SaveLink::class);
        $links = [];

        foreach (['Alpha', 'Bravo', 'Charlie'] as $label) {
            $links[$label] = $save($tenant, [
                'type' => 'sidebar',
                'label' => $label,
                'url' => '/'.strtolower($label),
                'icon' => 'link',
            ]);
        }

        app(MoveLink::class)($tenant, $links['Charlie'], 'up');
        $this->assertSame(['Alpha', 'Charlie', 'Bravo'], $this->labels($tenant));
        $this->assertSame([1, 2, 3], $this->orders($tenant, 'sidebar'));

        app(MoveLink::class)($tenant, $links['Alpha']->fresh(), 'down');
        $this->assertSame(['Charlie', 'Alpha', 'Bravo'], $this->labels($tenant));
        $this->assertSame([1, 2, 3], $this->orders($tenant, 'sidebar'));

        app(MoveLink::class)($tenant, $links['Charlie']->fresh(), 'up');
        $this->assertSame(['Charlie', 'Alpha', 'Bravo'], $this->labels($tenant));

        app(DeleteLink::class)($tenant, $links['Alpha']->fresh());
        $this->assertSame(['Charlie', 'Bravo'], $this->labels($tenant));
        $this->assertSame([1, 2], $this->orders($tenant, 'sidebar'));
        $this->assertNull(TenantLink::query()->find($links['Alpha']->id));
    }

    /**
     * @return list<int>
     */
    private function orders(Tenant $tenant, string $type): array
    {
        $relation = $type === 'sidebar' ? 'sidebarLinks' : 'footerLinks';

        return $tenant->{$relation}()->get()->pluck('sort_order')->all();
    }

    /**
     * @return list<string>
     */
    private function labels(Tenant $tenant): array
    {
        return $tenant->sidebarLinks()->get()->pluck('label')->all();
    }
}
