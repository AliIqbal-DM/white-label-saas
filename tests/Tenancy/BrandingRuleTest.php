<?php

namespace Tests\Tenancy;

use App\Http\Requests\Central\SaveBrandingRequest;
use App\Http\Requests\Central\SaveLinkRequest;
use App\Http\Requests\Central\UploadBrandAssetRequest;
use App\Rules\HexColor;
use App\Rules\SafeLinkUrl;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;

class BrandingRuleTest extends TenantTestCase
{
    public function test_colours_must_be_rrggbb_and_are_normalised(): void
    {
        $this->assertSame('#4F46E5', HexColor::normalize('  #4f46e5 '));

        $this->assertTrue($this->colors([
            'app_name' => 'Acme Desk',
            'primary_color' => '#4f46e5',
            'accent_color' => '#F59E0B',
            'support_email' => 'help@acme.test',
        ])->passes());

        foreach (['#fff', '#GGGGGG', '4F46E5', '#4F46E5FF', 'red', '#4F46E', 'rgb(0,0,0)'] as $color) {
            $this->assertTrue(
                $this->colors([
                    'app_name' => 'Acme Desk',
                    'primary_color' => $color,
                    'accent_color' => '#000000',
                ])->fails(),
                "Expected [{$color}] to be rejected.",
            );
        }
    }

    public function test_link_urls_allow_web_mail_and_a_site_path(): void
    {
        foreach ([
            'https://acme.test/help',
            'http://acme.test',
            'mailto:help@acme.test',
            'MAILTO:help@acme.test',
            '/help',
            '/',
            '  https://acme.test/help  ',
        ] as $url) {
            $this->assertTrue($this->url($url)->passes(), "Expected [{$url}] to be accepted.");
        }

        foreach ([
            'javascript:alert(1)',
            'JaVaScRiPt:alert(1)',
            'data:text/html,hi',
            'vbscript:msgbox(1)',
            '//evil.com',
            "java\tscript:alert(1)",
            'ftp://acme.test',
            'http:/evil.com',
            'java script:alert(1)',
            '',
        ] as $url) {
            $this->assertTrue($this->url($url)->fails(), "Expected [{$url}] to be rejected.");
        }
    }

    public function test_sidebar_icons_come_from_the_allowed_list(): void
    {
        $this->assertTrue($this->link([
            'type' => 'sidebar',
            'label' => 'Guide',
            'url' => '/guide',
            'icon' => 'book-open',
        ])->passes());

        $this->assertTrue($this->link([
            'type' => 'sidebar',
            'label' => 'Guide',
            'url' => '/guide',
            'icon' => 'not-real',
        ])->fails());

        $this->assertTrue($this->link([
            'type' => 'footer',
            'label' => 'Privacy',
            'url' => 'https://acme.test/privacy',
            'icon' => 'link',
        ])->fails());

        $this->assertTrue($this->link([
            'type' => 'footer',
            'label' => 'Privacy',
            'url' => 'mailto:help@acme.test',
        ])->passes());

        $this->assertTrue($this->link([
            'type' => 'sidebar',
            'label' => '',
            'url' => '',
        ])->fails());
    }

    public function test_logos_and_favicons_use_the_real_mime_type(): void
    {
        $this->assertTrue($this->asset('logo', $this->file('logo.png', $this->png(), 'image/png'))->passes());
        $this->assertTrue($this->asset('logo', $this->file('logo.jpg', $this->jpeg(), 'image/jpeg'))->passes());
        $this->assertTrue($this->asset('logo', $this->file('logo.webp', $this->webp(), 'image/webp'))->passes());
        $this->assertTrue($this->asset('favicon', $this->file('favicon.png', $this->png(), 'image/png'))->passes());
        $this->assertTrue($this->asset('favicon', $this->file('favicon.ico', $this->ico(), 'image/x-icon'))->passes());

        $this->assertTrue($this->asset('logo', $this->file('logo.gif', $this->gif(), 'image/gif'))->fails());
        $this->assertTrue($this->asset('logo', $this->file('logo.png', $this->gif(), 'image/png'))->fails());
        $this->assertTrue($this->asset('logo', $this->file('logo.svg', $this->svg(), 'image/svg+xml'))->fails());
        $this->assertTrue($this->asset('logo', $this->file('logo.png', $this->svg(), 'image/png'))->fails());
        $this->assertTrue($this->asset('favicon', $this->file('favicon.svg', $this->svg(), 'image/svg+xml'))->fails());
        $this->assertTrue($this->asset('logo', $this->file('logo.png', $this->png().str_repeat('a', (2 * 1024 * 1024)), 'image/png'))->fails());
        $this->assertTrue($this->asset('favicon', $this->file('favicon.png', $this->png().str_repeat('a', (512 * 1024)), 'image/png'))->fails());
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function colors(array $input): ValidatorInstance
    {
        $request = SaveBrandingRequest::create('/central/tenants/acme/branding', 'PUT', $input);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));

        return Validator::make($input, $request->rules());
    }

    private function url(string $url): ValidatorInstance
    {
        return Validator::make(
            ['url' => $url],
            ['url' => ['required', 'string', new SafeLinkUrl]],
        );
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function link(array $input): ValidatorInstance
    {
        $request = SaveLinkRequest::create('/central/tenants/acme/links', 'POST', $input);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));

        $validator = Validator::make($input, $request->rules());
        $request->withValidator($validator);

        return $validator;
    }

    private function asset(string $kind, UploadedFile $file): ValidatorInstance
    {
        $request = UploadBrandAssetRequest::create(
            '/central/tenants/acme/branding/'.$kind,
            'POST',
            ['kind' => $kind],
            [],
            ['file' => $file],
        );
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));

        return Validator::make(
            ['kind' => $kind, 'file' => $file],
            $request->rules(),
        );
    }

    private function file(string $name, string $contents, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'brand');

        if ($path === false) {
            $this->fail('Could not create a temporary upload.');
        }

        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    private function gif(): string
    {
        return base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(1, 1);
        ob_start();
        imagejpeg($image);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    private function svg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
    }

    private function webp(): string
    {
        $image = imagecreatetruecolor(1, 1);
        ob_start();
        imagewebp($image);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    private function ico(): string
    {
        // finfo on macOS reports this header as image/vnd.microsoft.icon.
        return base64_decode('AAABAAEAEBAAAAEAIABoBAAAFgAAACgAAAAQAAAAIAAAAAEAIAAAAAAAAAQAAAAAAAAAAAAAAAAAAAAAAAD///8A////AP///wD///8A////AP///wD///8A////AP///wD///8A////AP///wD///8A////AP///wD///8A////AP///wD///8A////AP///wD///8A');
    }
}
