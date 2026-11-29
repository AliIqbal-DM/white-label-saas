<?php

namespace Tests\Tenancy;

use App\Actions\Branding\RemoveBrandAsset;
use App\Actions\Branding\UploadBrandAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BrandingAssetTest extends TenantTestCase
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

    public function test_a_central_upload_stays_on_the_central_disk_inside_a_tenant(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');
        $globex = $this->createTenant('globex', 'globex.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $path = app(UploadBrandAsset::class)($acme, 'logo', $this->upload('logo.png', $this->png()));

        $this->assertMatchesRegularExpression('#^acme/[a-z0-9]{40}\.png$#', $path);
        $contents = Storage::disk('branding')->get($path);
        $this->assertNotSame('', $contents);

        tenancy()->initialize($globex);

        $this->assertSame($contents, Storage::disk('branding')->get($path));
        $this->assertStringEndsWith('/app/branding', config('filesystems.disks.branding.root'));
        $this->assertStringNotContainsString('tenantglobex', (string) config('filesystems.disks.branding.root'));
        $this->assertStringContainsString('tenantglobex', (string) config('filesystems.disks.local.root'));

        $globex->branding()->create([
            'app_name' => 'Globex',
            'primary_color' => '#4F46E5',
            'accent_color' => '#F59E0B',
            'logo_path' => $path,
        ]);

        app(RemoveBrandAsset::class)($globex, 'logo');

        $this->assertSame($contents, Storage::disk('branding')->get($path));
        $this->assertNull($globex->branding->fresh()->logo_path);

        tenancy()->end();

        $this->assertSame($path, $acme->branding->fresh()->logo_path);
    }

    public function test_replacing_or_removing_an_asset_deletes_the_old_file(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $first = app(UploadBrandAsset::class)($acme, 'logo', $this->upload('logo.png', $this->png()));
        $second = app(UploadBrandAsset::class)($acme, 'logo', $this->upload('logo.png', $this->png()));

        $this->assertNotSame($first, $second);
        $this->assertFalse(Storage::disk('branding')->exists($first));
        $this->assertTrue(Storage::disk('branding')->exists($second));
        $this->assertSame($second, $acme->branding->fresh()->logo_path);

        app(RemoveBrandAsset::class)($acme, 'logo');

        $this->assertFalse(Storage::disk('branding')->exists($second));
        $this->assertNull($acme->branding->fresh()->logo_path);
    }

    public function test_upload_rejects_an_svg_even_with_a_png_name(): void
    {
        $acme = $this->createTenant('acme', 'acme.platform.test');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        try {
            app(UploadBrandAsset::class)($acme, 'logo', $this->upload('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'));
            $this->fail('An SVG must not be stored as a logo.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('file', $exception->errors());
        }

        $this->assertNull($acme->branding);
        $this->assertSame([], Storage::disk('branding')->allFiles('acme'));
    }

    private function upload(string $name, string $contents): UploadedFile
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
