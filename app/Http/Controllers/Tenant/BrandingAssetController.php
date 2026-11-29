<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Branding\BrandFiles;
use finfo;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BrandingAssetController extends Controller
{
    /**
     * A year. The page links add ?v= so a new upload is not stuck behind this.
     */
    public const MAX_AGE = 31536000;

    public function logo(BrandFiles $files): BinaryFileResponse
    {
        return $this->stream($files, 'logo');
    }

    public function favicon(BrandFiles $files): BinaryFileResponse
    {
        return $this->stream($files, 'favicon');
    }

    /**
     * The storage path is the current tenant's own column. The URL has no
     * path segment, so one tenant cannot request another's file.
     */
    private function stream(BrandFiles $files, string $kind): BinaryFileResponse
    {
        $tenant = tenant();
        abort_unless($tenant instanceof Tenant, 404);

        $branding = $tenant->branding()->first();
        $path = $kind === 'logo' ? $branding?->logo_path : $branding?->favicon_path;

        abort_unless(is_string($path) && $files->owns($tenant, $path), 404);
        abort_unless($files->disk()->exists($path), 404);

        $absolute = $files->disk()->path($path);
        $mime = $this->mime($absolute);
        abort_unless($mime !== null, 404);

        $response = new BinaryFileResponse($absolute, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ], true, null, true, true);
        $response->setMaxAge(self::MAX_AGE);

        return $response;
    }

    private function mime(string $absolute): ?string
    {
        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($absolute) ?: '';

        return match ($detected) {
            'image/png', 'image/jpeg', 'image/webp' => $detected,
            'image/x-icon', 'image/vnd.microsoft.icon' => 'image/x-icon',
            default => str_ends_with(strtolower($absolute), '.ico') ? 'image/x-icon' : null,
        };
    }
}
