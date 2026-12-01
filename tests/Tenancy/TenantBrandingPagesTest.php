<?php

namespace Tests\Tenancy;

use App\Actions\Branding\MoveLink;
use App\Actions\Branding\SaveBranding;
use App\Actions\Branding\SaveLink;
use App\Actions\Branding\UploadBrandAsset;
use App\Actions\Tenants\SuspendTenant;
use App\Enums\CentralRole;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TenantBrandingPagesTest extends TenantTestCase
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

    public function test_each_tenants_login_page_shows_its_own_branding(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $globex = $this->createTenant('globex', 'globex.platform.test');

        $this->brand($acme, 'Acme Desk', '#112233', '#ABCDEF', 'help@acme.test');
        $this->brand($globex, 'Globex Desk', '#F59E0B', '#4F46E5', 'help@globex.test');
        $this->footer($acme, 'Privacy', 'https://acme.test/privacy');
        $this->footer($globex, 'Terms', '/terms');
        $this->upload($acme, 'logo');
        $this->upload($acme, 'favicon');

        $acmePage = $this->get('http://acme.platform.test/login');

        $acmePage->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Login')
                ->where('branding.app_name', 'Acme Desk')
                ->where('branding.primary_color', '#112233')
                ->where('branding.accent_color', '#ABCDEF')
                ->where('branding.primary_contrast', 'white')
                ->where('branding.support_email', 'help@acme.test')
                ->where('branding.logo_url', fn ($url) => is_string($url) && preg_match('#^/branding/logo\?v=[a-f0-9]{40}$#', $url) === 1)
                ->where('branding.favicon_url', fn ($url) => is_string($url) && preg_match('#^/branding/favicon\?v=[a-f0-9]{40}$#', $url) === 1)
                ->where('branding.footer_links.0.label', 'Privacy')
                ->where('branding.footer_links.0.url', 'https://acme.test/privacy'));

        $acmeHtml = $acmePage->getContent();
        $this->assertMatchesRegularExpression('/<title[^>]*>Acme Desk<\/title>/', $acmeHtml);
        $this->assertStringContainsString('--brand: #112233', $acmeHtml);
        $this->assertStringContainsString('--accent: #ABCDEF', $acmeHtml);
        $this->assertStringContainsString('--brand-contrast: white', $acmeHtml);
        $this->assertStringContainsString('logo?v=', $acmeHtml);
        $this->assertStringContainsString('/branding/favicon?v=', $acmeHtml);
        $this->assertStringContainsString('Privacy', $acmeHtml);
        $this->assertStringNotContainsString('Globex Desk', $acmeHtml);

        $globexPage = $this->get('http://globex.platform.test/login');

        $globexPage->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Login')
                ->where('branding.app_name', 'Globex Desk')
                ->where('branding.primary_color', '#F59E0B')
                ->where('branding.accent_color', '#4F46E5')
                ->where('branding.primary_contrast', 'black')
                ->where('branding.support_email', 'help@globex.test')
                ->where('branding.logo_url', null)
                ->where('branding.favicon_url', null)
                ->where('branding.footer_links.0.label', 'Terms')
                ->where('branding.footer_links.0.url', '/terms'));

        $globexHtml = $globexPage->getContent();
        $this->assertMatchesRegularExpression('/<title[^>]*>Globex Desk<\/title>/', $globexHtml);
        $this->assertStringContainsString('--brand: #F59E0B', $globexHtml);
        $this->assertStringContainsString('--accent: #4F46E5', $globexHtml);
        $this->assertStringContainsString('--brand-contrast: black', $globexHtml);
        $this->assertStringNotContainsString('Acme Desk', $globexHtml);
        $this->assertStringNotContainsString('logo?v=', $globexHtml);
    }

    public function test_the_suspended_page_is_branded(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');

        $this->brand($acme, 'Acme Desk', '#112233', '#ABCDEF', 'help@acme.test');
        $this->footer($acme, 'Status', 'https://acme.test/status');
        $this->upload($acme, 'logo');
        app(SuspendTenant::class)($acme);

        $page = $this->get('http://acme.platform.test/login');

        $page->assertForbidden()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('Tenant/Suspended')
                ->where('branding.app_name', 'Acme Desk')
                ->where('branding.primary_color', '#112233')
                ->where('branding.accent_color', '#ABCDEF')
                ->where('branding.logo_url', fn ($url) => is_string($url) && str_starts_with($url, '/branding/logo?v='))
                ->where('branding.footer_links.0.label', 'Status')
                ->where('branding.footer_links.0.url', 'https://acme.test/status')
                ->where('branding.support_email', 'help@acme.test'));

        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/<title[^>]*>Acme Desk<\/title>/', $html);
        $this->assertStringContainsString('--brand: #112233', $html);
        $this->assertStringContainsString('--brand-contrast: white', $html);
    }

    public function test_a_signed_in_page_shows_sidebar_links_in_the_saved_order(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada',
            'email' => 'ada@acme.test',
        ]);

        $this->brand($acme, 'Acme Desk', '#112233', '#ABCDEF', 'help@acme.test');
        $save = app(SaveLink::class);
        $save($acme, [
            'type' => 'sidebar',
            'label' => 'Alpha',
            'url' => '/alpha',
            'icon' => 'home',
        ]);
        $bravo = $save($acme, [
            'type' => 'sidebar',
            'label' => 'Bravo',
            'url' => '/bravo',
            'icon' => 'book-open',
        ]);
        $save($acme, [
            'type' => 'footer',
            'label' => 'Privacy',
            'url' => 'mailto:help@acme.test',
        ]);

        app(MoveLink::class)($acme, $bravo, 'up');

        $this->post('http://acme.platform.test/login', [
            'email' => 'ada@acme.test',
            'password' => 'password',
        ])->assertRedirect(route('tenant.admin.dashboard'));

        $this->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/Admin/Dashboard')
                ->where('auth.user.name', 'Ada')
                ->where('branding.app_name', 'Acme Desk')
                ->where('branding.sidebar_links.0.label', 'Bravo')
                ->where('branding.sidebar_links.0.url', '/bravo')
                ->where('branding.sidebar_links.0.icon', 'book-open')
                ->where('branding.sidebar_links.1.label', 'Alpha')
                ->where('branding.sidebar_links.1.url', '/alpha')
                ->where('branding.sidebar_links.1.icon', 'home')
                ->where('branding.footer_links.0.label', 'Privacy')
                ->where('branding.support_email', 'help@acme.test'));
    }

    public function test_central_pages_show_no_tenant_branding(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $this->brand($acme, 'Acme Desk', '#112233', '#ABCDEF', 'help@acme.test');

        $login = $this->get('http://platform.test/login');

        $login->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Login')
                ->where('context', 'central')
                ->where('branding', null));

        $loginHtml = $login->getContent();
        $this->assertStringNotContainsString('--brand:', $loginHtml);
        $this->assertStringNotContainsString('Acme Desk', $loginHtml);
        $this->assertStringNotContainsString('/branding/logo', $loginHtml);

        $admin = CentralAdmin::factory()->create([
            'role' => CentralRole::SuperAdmin,
        ]);

        $dashboard = $this->actingAs($admin, 'central')->get('http://platform.test/dashboard');

        $dashboard->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Central/Dashboard')
                ->where('context', 'central')
                ->where('branding', null));

        $this->assertStringNotContainsString('--brand:', $dashboard->getContent());
        $this->assertStringNotContainsString('Acme Desk', $dashboard->getContent());
    }

    public function test_branding_assets_stream_only_the_current_tenants_file(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $this->createTenant('globex', 'globex.platform.test');
        $png = $this->png();

        $this->upload($acme, 'logo', $png);
        $this->upload($acme, 'favicon', $png);

        $logo = $this->get('http://acme.platform.test/branding/logo?path=globex/secret.png');

        $logo->assertOk();
        $this->assertSame($png, $this->streamed($logo));
        $this->assertSame('image/png', $logo->headers->get('Content-Type'));
        $this->assertSame('nosniff', $logo->headers->get('X-Content-Type-Options'));
        $this->assertNotSame('', (string) $logo->headers->get('ETag'));

        $cache = (string) $logo->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $cache);
        $this->assertMatchesRegularExpression('/max-age=(\d+)/', $cache);
        preg_match('/max-age=(\d+)/', $cache, $matches);
        $this->assertGreaterThanOrEqual(31536000, (int) $matches[1]);

        $favicon = $this->get('http://acme.platform.test/branding/favicon');
        $favicon->assertOk();
        $this->assertSame($png, $this->streamed($favicon));
        $this->assertSame('image/png', $favicon->headers->get('Content-Type'));
        $this->assertSame('nosniff', $favicon->headers->get('X-Content-Type-Options'));

        $this->get('http://globex.platform.test/branding/logo')->assertNotFound();
        $this->get('http://globex.platform.test/branding/favicon')->assertNotFound();
        $this->get('http://platform.test/branding/logo')->assertNotFound();
    }

    public function test_branding_assets_work_for_a_suspended_tenant(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $png = $this->png();
        $this->upload($acme, 'logo', $png);
        app(SuspendTenant::class)($acme);

        $logo = $this->get('http://acme.platform.test/branding/logo');

        $logo->assertOk();
        $this->assertSame($png, $this->streamed($logo));

        $this->get('http://acme.platform.test/login')->assertForbidden();
    }

    public function test_uploading_a_logo_changes_the_version_query(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $admin = CentralAdmin::factory()->create([
            'role' => CentralRole::SuperAdmin,
        ]);

        Carbon::setTestNow('2026-06-01 00:00:00');
        $this->upload($acme, 'logo');

        $first = $this->get('http://acme.platform.test/login')->inertiaProps('branding.logo_url');
        $this->assertIsString($first);

        Carbon::setTestNow('2026-06-01 00:00:05');

        $this->leaveTenant();

        $this->actingAs($admin, 'central')
            ->post(route('central.tenants.branding.assets.store', [$acme, 'logo']), [
                'file' => $this->pngUpload('logo.png'),
            ])
            ->assertRedirect();

        $this->app['auth']->forgetGuards();

        $second = $this->get('http://acme.platform.test/login')->inertiaProps('branding.logo_url');

        $this->assertIsString($second);
        $this->assertNotSame($first, $second);
        $this->assertStringStartsWith('/branding/logo?v=', $second);
    }

    public function test_a_central_save_updates_a_warmed_login_page_for_that_tenant_only(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $globex = $this->createTenant('globex', 'globex.platform.test');
        $admin = CentralAdmin::factory()->create([
            'role' => CentralRole::SuperAdmin,
        ]);

        $this->brand($acme, 'Acme Desk', '#112233', '#ABCDEF', 'help@acme.test');
        $this->brand($globex, 'Globex Desk', '#F59E0B', '#4F46E5', 'help@globex.test');

        $this->get('http://acme.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.app_name', 'Acme Desk')
                ->where('branding.primary_color', '#112233'));

        $this->get('http://globex.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.app_name', 'Globex Desk')
                ->where('branding.primary_color', '#F59E0B'));

        $this->leaveTenant();

        $this->actingAs($admin, 'central')
            ->put(route('central.tenants.branding.update', $acme), [
                'app_name' => 'Acme Renewed',
                'primary_color' => '#123456',
                'accent_color' => '#ABCDEF',
                'support_email' => 'help@acme.test',
            ])
            ->assertRedirect(route('central.tenants.branding.edit', $acme));

        $this->app['auth']->forgetGuards();

        $this->get('http://acme.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.app_name', 'Acme Renewed')
                ->where('branding.primary_color', '#123456')
                ->where('branding.accent_color', '#ABCDEF'));

        $html = $this->get('http://acme.platform.test/login')->getContent();
        $this->assertMatchesRegularExpression('/<title[^>]*>Acme Renewed<\/title>/', $html);
        $this->assertStringContainsString('--brand: #123456', $html);

        $this->get('http://globex.platform.test/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('branding.app_name', 'Globex Desk')
                ->where('branding.primary_color', '#F59E0B')
                ->where('branding.accent_color', '#4F46E5'));
    }

    /**
     * A tenant request leaves the session store pointed at the tenant
     * connection. The next central request needs a new store.
     */
    private function leaveTenant(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->app['session']->forgetDrivers();
        $this->app['auth']->forgetGuards();
    }

    private function brand(Tenant $tenant, string $name, string $primary, string $accent, string $email): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        app(SaveBranding::class)($tenant, [
            'app_name' => $name,
            'primary_color' => $primary,
            'accent_color' => $accent,
            'support_email' => $email,
        ]);
    }

    private function footer(Tenant $tenant, string $label, string $url): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        app(SaveLink::class)($tenant, [
            'type' => 'footer',
            'label' => $label,
            'url' => $url,
        ]);
    }

    private function upload(Tenant $tenant, string $kind, ?string $contents = null): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        app(UploadBrandAsset::class)(
            $tenant,
            $kind,
            $this->pngUpload($kind.'.png', $contents),
        );
    }

    private function pngUpload(string $name, ?string $contents = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'brand');

        if ($path === false) {
            $this->fail('Could not create a temporary upload.');
        }

        file_put_contents($path, $contents ?? $this->png());

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function streamed(TestResponse $response): string
    {
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);

        return $response->baseResponse->getFile()->getContent();
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }
}
