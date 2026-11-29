<?php

namespace Tests\Tenancy;

use App\Actions\Branding\DeleteLink;
use App\Actions\Branding\MoveLink;
use App\Actions\Branding\RemoveBrandAsset;
use App\Actions\Branding\SaveBranding;
use App\Actions\Branding\SaveLink;
use App\Actions\Branding\UploadBrandAsset;
use App\Actions\Tenants\DeleteTenant;
use App\Models\Tenant;
use App\Support\Branding\BrandingCache;
use App\Support\Branding\TenantBrandingResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class BrandingResolverTest extends TenantTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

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

    public function test_defaults_apply_when_the_tenant_has_no_branding_row(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $resolver = app(TenantBrandingResolver::class);

        try {
            $resolver->current();
            $this->fail('current() needs an initialized tenant.');
        } catch (RuntimeException) {
            $this->assertFalse(tenancy()->initialized);
        }

        $this->assertSame([
            'app_name' => 'acme',
            'logo_version' => null,
            'favicon_version' => null,
            'has_logo' => false,
            'has_favicon' => false,
            'primary_color' => '#4F46E5',
            'accent_color' => '#F59E0B',
            'primary_contrast' => 'white',
            'support_email' => null,
            'sidebar_links' => [],
            'footer_links' => [],
        ], $resolver->forTenant($tenant));
    }

    public function test_a_second_resolve_does_not_read_the_branding_tables(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        tenancy()->initialize($tenant);

        $resolver = app(TenantBrandingResolver::class);
        $resolver->current();

        $queries = $this->countBrandingQueries(function () use ($resolver) {
            $resolver->current();
        });

        $this->assertSame(0, $queries);
    }

    public function test_saving_from_the_central_context_clears_the_tenant_cache(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $globex = $this->createTenant('globex', 'globex.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        app(SaveBranding::class)($acme, [
            'app_name' => 'Acme',
            'primary_color' => '#4F46E5',
            'accent_color' => '#F59E0B',
        ]);

        $resolver = app(TenantBrandingResolver::class);

        tenancy()->initialize($acme);
        $this->assertSame('#4F46E5', $resolver->current()['primary_color']);
        $this->assertSame('white', $resolver->current()['primary_contrast']);
        tenancy()->end();

        tenancy()->initialize($globex);
        $this->assertSame('globex', $resolver->current()['app_name']);
        tenancy()->end();

        app(SaveBranding::class)($acme, [
            'app_name' => 'Acme Desk',
            'primary_color' => '#F59E0B',
            'accent_color' => '#4F46E5',
            'support_email' => 'help@acme.test',
        ]);

        tenancy()->initialize($globex);
        $globexQueries = $this->countBrandingQueries(function () use ($resolver) {
            $this->assertSame('globex', $resolver->current()['app_name']);
        });
        $this->assertSame(0, $globexQueries);
        $this->assertSame('Acme Desk', $resolver->forTenant($acme)['app_name']);
        $this->assertSame('black', $resolver->forTenant($acme)['primary_contrast']);
        $this->assertSame('help@acme.test', $resolver->forTenant($acme)['support_email']);
        $this->assertSame('globex', $resolver->current()['app_name']);
        tenancy()->end();
    }

    public function test_link_edits_and_renames_clear_the_cached_name(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $resolver = app(TenantBrandingResolver::class);

        tenancy()->initialize($acme);
        $this->assertSame([], $resolver->current()['sidebar_links']);
        $this->assertSame('acme', $resolver->current()['app_name']);
        tenancy()->end();

        app(SaveLink::class)($acme, [
            'type' => 'sidebar',
            'label' => 'Guide',
            'url' => '/guide',
            'icon' => 'book-open',
        ]);
        app(SaveLink::class)($acme, [
            'type' => 'footer',
            'label' => 'Privacy',
            'url' => 'mailto:help@acme.test',
        ]);

        tenancy()->initialize($acme);
        $links = $resolver->current();
        $this->assertSame([
            'label' => 'Guide',
            'url' => '/guide',
            'icon' => 'book-open',
        ], collect($links['sidebar_links'])->first());
        $this->assertSame([
            'label' => 'Privacy',
            'url' => 'mailto:help@acme.test',
        ], collect($links['footer_links'])->map(fn (array $link) => [
            'label' => $link['label'],
            'url' => $link['url'],
        ])->first());
        tenancy()->end();

        $acme->update(['name' => 'Acme Renamed']);

        tenancy()->initialize($acme->fresh());
        $this->assertSame('Acme Renamed', $resolver->current()['app_name']);
        $this->assertSame('Guide', $resolver->current()['sidebar_links'][0]['label']);
    }

    public function test_reordering_deleting_and_removing_assets_clear_the_cache(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $save = app(SaveLink::class);
        $first = $save($acme, [
            'type' => 'sidebar',
            'label' => 'Alpha',
            'url' => '/alpha',
            'icon' => 'home',
        ]);
        $second = $save($acme, [
            'type' => 'sidebar',
            'label' => 'Bravo',
            'url' => '/bravo',
            'icon' => 'link',
        ]);

        $resolver = app(TenantBrandingResolver::class);
        tenancy()->initialize($acme);
        $this->assertSame(['Alpha', 'Bravo'], array_column($resolver->current()['sidebar_links'], 'label'));
        tenancy()->end();

        app(MoveLink::class)($acme, $second, 'up');

        tenancy()->initialize($acme);
        $this->assertSame(['Bravo', 'Alpha'], array_column($resolver->current()['sidebar_links'], 'label'));
        tenancy()->end();

        app(DeleteLink::class)($acme, $first->fresh());

        tenancy()->initialize($acme);
        $this->assertSame(['Bravo'], array_column($resolver->current()['sidebar_links'], 'label'));
        tenancy()->end();

        app(UploadBrandAsset::class)($acme, 'favicon', $this->upload($this->png(), 'favicon.png'));
        tenancy()->initialize($acme);
        $this->assertTrue($resolver->current()['has_favicon']);
        tenancy()->end();

        app(RemoveBrandAsset::class)($acme, 'favicon');
        tenancy()->initialize($acme);
        $this->assertFalse($resolver->current()['has_favicon']);
    }

    public function test_logo_version_tracks_the_branding_row_and_delete_removes_the_file(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $resolver = app(TenantBrandingResolver::class);
        Carbon::setTestNow('2026-01-01 00:00:00');
        $path = app(UploadBrandAsset::class)($acme, 'logo', $this->upload($this->png()));

        tenancy()->initialize($acme);
        $first = $resolver->current();
        $this->assertTrue($first['has_logo']);
        $this->assertNotNull($first['logo_version']);
        tenancy()->end();

        Carbon::setTestNow('2026-01-01 00:00:02');
        $replacement = app(UploadBrandAsset::class)($acme, 'logo', $this->upload($this->png()));

        tenancy()->initialize($acme);
        $second = $resolver->current();
        $this->assertNotSame($first['logo_version'], $second['logo_version']);
        tenancy()->end();

        app(DeleteTenant::class)($acme, 'acme');

        $this->assertNull(Tenant::query()->find('acme'));
        $this->assertFalse(Storage::disk('branding')->exists($path));
        $this->assertFalse(Storage::disk('branding')->exists($replacement));
        $this->assertSame([], Storage::disk('branding')->allFiles('acme'));
        $this->assertNull(app(BrandingCache::class)->get($acme));
    }

    private function countBrandingQueries(callable $callback): int
    {
        $queries = 0;

        DB::listen(function ($query) use (&$queries) {
            $sql = strtolower($query->sql);

            if (str_contains($sql, 'tenant_brandings') || str_contains($sql, 'tenant_links')) {
                $queries++;
            }
        });

        $callback();

        return $queries;
    }

    private function upload(string $contents, string $name = 'logo.png'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'brand');

        if ($path === false) {
            $this->fail('Could not create a temporary upload.');
        }

        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }
}
