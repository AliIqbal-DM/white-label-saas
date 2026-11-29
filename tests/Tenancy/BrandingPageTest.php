<?php

namespace Tests\Tenancy;

use App\Actions\Branding\SaveLink;
use App\Enums\CentralRole;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Models\TenantLink;
use App\Support\Branding\TenantBrandingResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class BrandingPageTest extends TenantTestCase
{
    protected function tearDown(): void
    {
        try {
            if (isset($this->app) && config('filesystems.disks.branding') !== null) {
                foreach ($this->tenantIds as $id) {
                    Storage::disk('branding')->deleteDirectory($id);
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_guests_are_redirected_from_every_branding_route(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        foreach ($this->requests($tenant) as [$method, $uri]) {
            $this->{$method}($uri)->assertRedirect(route('central.login'));
        }
    }

    public function test_support_cannot_open_branding_or_see_the_tab(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $link = app(SaveLink::class)($tenant, [
            'type' => 'sidebar',
            'label' => 'Guide',
            'url' => '/guide',
            'icon' => 'book-open',
        ]);

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $support = $this->admin(CentralRole::Support);

        $this->actingAs($support, 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('abilities.update', false)
                ->where('brandingUrl', null));

        foreach ($this->requests($tenant, $link) as [$method, $uri]) {
            $this->actingAs($support, 'central')
                ->{$method}($uri)
                ->assertForbidden();
        }
    }

    public function test_a_super_admin_opens_branding_from_the_tenant_page(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme']);

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $admin = $this->admin(CentralRole::SuperAdmin);

        $this->actingAs($admin, 'central')
            ->get(route('central.tenants.show', $tenant))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('brandingUrl', route('central.tenants.branding.edit', $tenant)));

        $this->actingAs($admin, 'central')
            ->get(route('central.tenants.branding.edit', $tenant))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Central/Tenants/Branding')
                ->where('branding.app_name', 'Acme')
                ->where('branding.primary_color', '#4F46E5')
                ->where('branding.accent_color', '#F59E0B')
                ->where('branding.has_logo', false)
                ->where('limits.sidebar', 10)
                ->where('limits.footer', 8)
                ->where('assets.logo.max_kilobytes', 2048)
                ->where('assets.favicon.max_kilobytes', 512)
                ->has('icons', 12));
    }

    public function test_a_javascript_link_is_rejected_over_http(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->actingAs($this->admin(CentralRole::SuperAdmin), 'central')
            ->from(route('central.tenants.branding.edit', $tenant))
            ->post(route('central.tenants.branding.links.store', $tenant), [
                'type' => 'sidebar',
                'label' => 'Bad',
                'url' => 'javascript:alert(1)',
                'icon' => 'link',
            ])
            ->assertRedirect(route('central.tenants.branding.edit', $tenant))
            ->assertSessionHasErrors('url');

        $this->assertSame(0, TenantLink::query()->count());
    }

    public function test_each_http_save_clears_the_cached_branding(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $admin = $this->admin(CentralRole::SuperAdmin);
        $this->assertSame('acme', $this->cached($tenant)['app_name']);

        $this->actingAs($admin, 'central')
            ->put(route('central.tenants.branding.update', $tenant), [
                'app_name' => 'Acme Desk',
                'primary_color' => '#112233',
                'accent_color' => '#abcdef',
                'support_email' => 'help@acme.test',
            ])
            ->assertRedirect(route('central.tenants.branding.edit', $tenant))
            ->assertSessionHas('success', 'Branding saved.');

        $saved = $this->cached($tenant);
        $this->assertSame('Acme Desk', $saved['app_name']);
        $this->assertSame('#112233', $saved['primary_color']);
        $this->assertSame('#ABCDEF', $saved['accent_color']);
        $this->assertSame('white', $saved['primary_contrast']);
        $this->assertSame('help@acme.test', $saved['support_email']);

        $this->actingAs($admin, 'central')
            ->post(route('central.tenants.branding.links.store', $tenant), [
                'type' => 'sidebar',
                'label' => 'Alpha',
                'url' => '/alpha',
                'icon' => 'home',
            ])
            ->assertSessionHas('success', 'Link added.');

        $this->actingAs($admin, 'central')
            ->post(route('central.tenants.branding.links.store', $tenant), [
                'type' => 'footer',
                'label' => 'Privacy',
                'url' => 'mailto:help@acme.test',
            ])
            ->assertSessionHas('success', 'Link added.');

        $withLinks = $this->cached($tenant);
        $this->assertSame('Alpha', $withLinks['sidebar_links'][0]['label']);
        $this->assertSame('home', $withLinks['sidebar_links'][0]['icon']);
        $this->assertSame('Privacy', $withLinks['footer_links'][0]['label']);

        $alpha = TenantLink::query()->where('label', 'Alpha')->first();
        $this->actingAs($admin, 'central')
            ->put(route('central.tenants.branding.links.update', [$tenant, $alpha]), [
                'type' => 'sidebar',
                'label' => 'Start',
                'url' => '/start',
                'icon' => 'link',
            ])
            ->assertSessionHas('success', 'Link updated.');

        $this->assertSame('Start', $this->cached($tenant)['sidebar_links'][0]['label']);

        $bravo = app(SaveLink::class)($tenant, [
            'type' => 'sidebar',
            'label' => 'Bravo',
            'url' => '/bravo',
            'icon' => 'mail',
        ]);
        $this->cached($tenant);

        $this->actingAs($admin, 'central')
            ->post(route('central.tenants.branding.links.move', [$tenant, $bravo]), [
                'direction' => 'up',
            ])
            ->assertSessionHas('success', 'Link moved.');

        $this->assertSame(
            ['Bravo', 'Start'],
            array_column($this->cached($tenant)['sidebar_links'], 'label'),
        );

        $this->actingAs($admin, 'central')
            ->delete(route('central.tenants.branding.links.destroy', [$tenant, $bravo]))
            ->assertSessionHas('success', 'Link removed.');

        $this->assertSame(['Start'], array_column($this->cached($tenant)['sidebar_links'], 'label'));

        $this->actingAs($admin, 'central')
            ->post(route('central.tenants.branding.assets.store', [$tenant, 'logo']), [
                'file' => $this->pngUpload('logo.png'),
            ])
            ->assertSessionHas('success', 'Logo updated.');

        $this->assertTrue($this->cached($tenant)['has_logo']);

        $this->actingAs($admin, 'central')
            ->get(route('central.tenants.branding.assets.show', [$tenant, 'logo']))
            ->assertOk();

        $this->actingAs($admin, 'central')
            ->delete(route('central.tenants.branding.assets.destroy', [$tenant, 'logo']))
            ->assertSessionHas('success', 'Logo removed.');

        $this->assertFalse($this->cached($tenant)['has_logo']);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function requests(Tenant $tenant, ?TenantLink $link = null): array
    {
        $linkId = $link->id ?? 1;

        return [
            ['get', route('central.tenants.branding.edit', $tenant)],
            ['put', route('central.tenants.branding.update', $tenant)],
            ['post', route('central.tenants.branding.assets.store', [$tenant, 'logo'])],
            ['delete', route('central.tenants.branding.assets.destroy', [$tenant, 'logo'])],
            ['get', route('central.tenants.branding.assets.show', [$tenant, 'logo'])],
            ['post', route('central.tenants.branding.links.store', $tenant)],
            ['put', route('central.tenants.branding.links.update', [$tenant, $linkId])],
            ['delete', route('central.tenants.branding.links.destroy', [$tenant, $linkId])],
            ['post', route('central.tenants.branding.links.move', [$tenant, $linkId])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cached(Tenant $tenant): array
    {
        tenancy()->initialize($tenant);

        try {
            return app(TenantBrandingResolver::class)->current();
        } finally {
            tenancy()->end();
        }
    }

    private function admin(CentralRole $role): CentralAdmin
    {
        return CentralAdmin::factory()->create([
            'role' => $role,
        ]);
    }

    private function pngUpload(string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'brand');

        if ($path === false) {
            $this->fail('Could not create a temporary upload.');
        }

        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return new UploadedFile($path, $name, 'image/png', null, true);
    }
}
