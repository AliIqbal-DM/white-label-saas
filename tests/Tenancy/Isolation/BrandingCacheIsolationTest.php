<?php

namespace Tests\Tenancy\Isolation;

use App\Actions\Branding\SaveBranding;
use App\Actions\Branding\UploadBrandAsset;
use App\Enums\CentralRole;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Support\Branding\BrandingCache;
use Illuminate\Cache\ArrayStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BrandingCacheIsolationTest extends IsolationTestCase
{
    protected function tearDown(): void
    {
        if (isset($this->app) && config('filesystems.disks.branding') !== null && isset($this->acme)) {
            foreach ([$this->acme, $this->globex] as $tenant) {
                Storage::disk('branding')->deleteDirectory($tenant->getTenantKey());
            }
        }

        parent::tearDown();
    }

    public function test_each_host_shows_its_own_branding_under_its_own_cache_key(): void
    {
        $this->tenants();

        $this->brand($this->acme, 'Acme Desk', '#112233', '#ABCDEF', 'help@acme.test');
        $this->brand($this->globex, 'Globex Desk', '#F59E0B', '#4F46E5', 'help@globex.test');

        $this->get('http://acme.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.app_name', 'Acme Desk')
                ->where('branding.primary_color', '#112233'));

        $this->get('http://globex.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.app_name', 'Globex Desk')
                ->where('branding.primary_color', '#F59E0B')
                ->where('branding.logo_url', null));

        $keys = array_keys($this->cacheStorage());

        $this->assertTrue($this->containsKey($keys, 'branding:v1:acme'));
        $this->assertTrue($this->containsKey($keys, 'branding:v1:globex'));
        $this->assertSame('Acme Desk', app(BrandingCache::class)->get($this->acme)['app_name']);
        $this->assertSame('Globex Desk', app(BrandingCache::class)->get($this->globex)['app_name']);
    }

    public function test_a_central_save_refreshes_only_that_tenants_cache_entry(): void
    {
        $this->tenants();

        $admin = CentralAdmin::factory()->create([
            'role' => CentralRole::SuperAdmin,
        ]);

        $this->brand($this->acme, 'Acme Desk', '#112233', '#ABCDEF', 'help@acme.test');
        $this->brand($this->globex, 'Globex Desk', '#F59E0B', '#4F46E5', 'help@globex.test');

        $this->get('http://acme.platform.test/login')->assertOk();
        $this->get('http://globex.platform.test/login')->assertOk();

        $globexBefore = app(BrandingCache::class)->get($this->globex);
        $this->assertSame('Globex Desk', $globexBefore['app_name']);

        $this->leaveTenant();

        $this->actingAs($admin, 'central')
            ->put(route('central.tenants.branding.update', $this->acme), [
                'app_name' => 'Acme Renewed',
                'primary_color' => '#123456',
                'accent_color' => '#ABCDEF',
                'support_email' => 'help@acme.test',
            ])
            ->assertRedirect(route('central.tenants.branding.edit', $this->acme));

        $this->leaveTenant();

        $this->assertNull(app(BrandingCache::class)->get($this->acme));
        $this->assertSame($globexBefore, app(BrandingCache::class)->get($this->globex));

        $this->get('http://acme.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.app_name', 'Acme Renewed')
                ->where('branding.primary_color', '#123456'));

        $this->assertSame('Acme Renewed', app(BrandingCache::class)->get($this->acme)['app_name']);
        $this->assertSame($globexBefore, app(BrandingCache::class)->get($this->globex));

        $this->get('http://globex.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.app_name', 'Globex Desk')
                ->where('branding.primary_color', '#F59E0B'));
    }

    public function test_a_logo_is_not_served_on_the_other_tenants_host(): void
    {
        $this->tenants();

        $acmePng = $this->png('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $globexPng = $this->png('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==');
        $this->assertNotSame($acmePng, $globexPng);

        $this->upload($this->acme, $acmePng);
        $this->upload($this->globex, $globexPng);

        $acmeLogo = $this->get('http://acme.platform.test/branding/logo');
        $acmeLogo->assertOk();
        $this->assertSame($acmePng, $this->streamed($acmeLogo));

        $globexLogo = $this->get('http://globex.platform.test/branding/logo');
        $globexLogo->assertOk();
        $this->assertSame($globexPng, $this->streamed($globexLogo));
        $this->assertNotSame($acmePng, $this->streamed($globexLogo));

        foreach ([
            'path=acme/logo.png',
            'path=../acme/logo.png',
            'file=acme/logo.png',
            'tenant=acme',
            'v=acme',
        ] as $query) {
            $crafted = $this->get('http://globex.platform.test/branding/logo?'.$query);
            $crafted->assertOk();
            $this->assertSame($globexPng, $this->streamed($crafted));
        }

        $this->get('http://globex.platform.test/branding/favicon')->assertNotFound();
        $this->get('http://platform.test/branding/logo')->assertNotFound();
    }

    private function brand(Tenant $tenant, string $name, string $primary, string $accent, string $email): void
    {
        $this->leaveTenant();

        app(SaveBranding::class)($tenant, [
            'app_name' => $name,
            'primary_color' => $primary,
            'accent_color' => $accent,
            'support_email' => $email,
        ]);
    }

    private function upload(Tenant $tenant, string $contents): void
    {
        $this->leaveTenant();

        $path = tempnam(sys_get_temp_dir(), 'brand');
        $this->assertNotFalse($path);
        file_put_contents($path, $contents);

        app(UploadBrandAsset::class)(
            $tenant,
            'logo',
            new UploadedFile($path, 'logo.png', 'image/png', null, true),
        );
    }

    private function png(string $base64): string
    {
        $contents = base64_decode($base64, true);
        $this->assertNotFalse($contents);

        return $contents;
    }

    private function streamed(TestResponse $response): string
    {
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);

        return $response->baseResponse->getFile()->getContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function cacheStorage(): array
    {
        $cache = app(BrandingCache::class);
        $storeProperty = new ReflectionProperty($cache, 'store');
        $repository = $storeProperty->getValue($cache);
        $driver = $repository->getStore();
        $this->assertInstanceOf(ArrayStore::class, $driver);

        $storage = new ReflectionProperty($driver, 'storage');

        return $storage->getValue($driver);
    }

    /**
     * @param  list<string>  $keys
     */
    private function containsKey(array $keys, string $fragment): bool
    {
        foreach ($keys as $key) {
            if (str_contains($key, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
