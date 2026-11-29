<?php

namespace App\Actions\Branding;

use App\Http\Requests\Central\SaveBrandingRequest;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Rules\HexColor;
use App\Support\Branding\BrandingCache;
use Illuminate\Support\Facades\Validator;

class SaveBranding
{
    public function __construct(private BrandingCache $cache) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function __invoke(Tenant $tenant, array $input): TenantBranding
    {
        $validated = $this->validate($input);

        $branding = TenantBranding::query()->updateOrCreate(
            ['tenant_id' => $tenant->getTenantKey()],
            [
                'app_name' => $validated['app_name'],
                'primary_color' => $validated['primary_color'],
                'accent_color' => $validated['accent_color'],
                'support_email' => $validated['support_email'],
            ],
        );

        $tenant->setRelation('branding', $branding);
        $this->cache->forget($tenant);

        return $branding;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{app_name: string, primary_color: string, accent_color: string, support_email: ?string}
     */
    private function validate(array $input): array
    {
        foreach (['app_name', 'primary_color', 'accent_color', 'support_email'] as $field) {
            if (array_key_exists($field, $input) && is_string($input[$field])) {
                $input[$field] = trim($input[$field]);
            }
        }

        foreach (['primary_color', 'accent_color'] as $field) {
            if (isset($input[$field]) && is_string($input[$field])) {
                $input[$field] = HexColor::normalize($input[$field]);
            }
        }

        if (array_key_exists('support_email', $input) && $input['support_email'] === '') {
            $input['support_email'] = null;
        }

        $request = SaveBrandingRequest::create('/', 'PUT', $input);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));

        Validator::make($input, $request->rules())->validate();

        return [
            'app_name' => $input['app_name'],
            'primary_color' => $input['primary_color'],
            'accent_color' => $input['accent_color'],
            'support_email' => $input['support_email'] ?? null,
        ];
    }
}
