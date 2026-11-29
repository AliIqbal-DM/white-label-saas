<?php

namespace App\Support\Branding;

use App\Models\Tenant;
use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Brand files live on the central `branding` disk as {tenant_id}/{random}.{ext}.
 * A path is only deleted when it belongs to that tenant, so one tenant cannot
 * remove another's logo by storing a foreign path.
 */
class BrandFiles
{
    public function disk(): Filesystem
    {
        return Storage::disk('branding');
    }

    public function store(Tenant $tenant, UploadedFile $file): string
    {
        $path = $tenant->getTenantKey().'/'.Str::lower(Str::random(40)).'.'.$this->extension($file);

        $this->disk()->put($path, (string) file_get_contents($file->getPathname()));

        return $path;
    }

    public function delete(Tenant $tenant, ?string $path): void
    {
        if (! $this->owns($tenant, $path)) {
            return;
        }

        $this->disk()->delete($path);
    }

    public function owns(Tenant $tenant, ?string $path): bool
    {
        if (! is_string($path) || $path === '') {
            return false;
        }

        $prefix = $tenant->getTenantKey().'/';
        $name = substr($path, strlen($prefix));

        return str_starts_with($path, $prefix)
            && $name !== ''
            && ! str_contains($name, '/')
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\');
    }

    private function extension(UploadedFile $file): string
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file->getPathname()) ?: '';

        $extension = match ($mime) {
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/x-icon', 'image/vnd.microsoft.icon' => 'ico',
            default => null,
        };

        if ($extension === null) {
            throw ValidationException::withMessages([
                'file' => 'The file contents are not an allowed image.',
            ]);
        }

        return $extension;
    }
}
