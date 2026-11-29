<?php

namespace App\Actions\Branding;

use App\Http\Requests\Central\UploadBrandAssetRequest;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Support\Branding\BrandFiles;
use App\Support\Branding\BrandingCache;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

class UploadBrandAsset
{
    public function __construct(private BrandFiles $files, private BrandingCache $cache) {}

    public function __invoke(Tenant $tenant, string $kind, UploadedFile $file): string
    {
        Validator::make(
            ['kind' => $kind, 'file' => $file],
            UploadBrandAssetRequest::rulesFor($kind),
        )->validate();

        $column = $kind === 'logo' ? 'logo_path' : 'favicon_path';
        $branding = $this->branding($tenant);
        $previous = $branding->{$column};
        $path = $this->files->store($tenant, $file);

        $branding->update([$column => $path]);
        $this->files->delete($tenant, $previous);
        $this->cache->forget($tenant);

        return $path;
    }

    private function branding(Tenant $tenant): TenantBranding
    {
        // first() instead of the relation property: a missing row is cached
        // as null, and the next upload would insert a second row.
        $existing = $tenant->branding()->first();

        if ($existing !== null) {
            $tenant->setRelation('branding', $existing);

            return $existing;
        }

        $created = $tenant->branding()->create([
            'app_name' => mb_substr($tenant->name, 0, 60),
            'primary_color' => config('branding.defaults.primary_color'),
            'accent_color' => config('branding.defaults.accent_color'),
        ]);
        $tenant->setRelation('branding', $created);

        return $created;
    }
}
