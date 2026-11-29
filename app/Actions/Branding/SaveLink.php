<?php

namespace App\Actions\Branding;

use App\Enums\LinkType;
use App\Http\Requests\Central\SaveLinkRequest;
use App\Models\Tenant;
use App\Models\TenantLink;
use App\Support\Branding\BrandingCache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveLink
{
    public function __construct(private BrandingCache $cache) {}

    public function __invoke(Tenant $tenant, array $input, ?TenantLink $link = null): TenantLink
    {
        if ($link !== null && $link->tenant_id !== $tenant->getTenantKey()) {
            throw ValidationException::withMessages([
                'label' => 'This link belongs to another tenant.',
            ]);
        }

        $validated = $this->validate($input);

        if ($link !== null && $validated['type'] !== $link->type) {
            throw ValidationException::withMessages([
                'type' => 'A link type cannot be changed.',
            ]);
        }

        if ($link === null) {
            SaveLinkRequest::assertWithinLimit($tenant, $validated['type'], null);
        }

        $attributes = [
            'label' => $validated['label'],
            'url' => $validated['url'],
            'icon' => $validated['type'] === LinkType::Sidebar ? $validated['icon'] : null,
        ];

        if ($link !== null) {
            $link->update($attributes);
            $this->cache->forget($tenant);

            return $link;
        }

        $next = (int) $tenant->links()->where('type', $validated['type']->value)->max('sort_order') + 1;

        $created = $tenant->links()->create([
            ...$attributes,
            'type' => $validated['type'],
            'sort_order' => $next,
        ]);
        $this->cache->forget($tenant);

        return $created;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{type: LinkType, label: string, url: string, icon: ?string}
     */
    private function validate(array $input): array
    {
        foreach (['label', 'url', 'icon'] as $field) {
            if (array_key_exists($field, $input) && is_string($input[$field])) {
                $input[$field] = trim($input[$field]);
            }
        }

        if (array_key_exists('icon', $input) && $input['icon'] === '') {
            $input['icon'] = null;
        }

        $request = SaveLinkRequest::create('/', 'POST', $input);
        $request->setContainer(app());
        $request->setRedirector(app('redirect'));

        Validator::make($input, $request->rules())->validate();

        return [
            'type' => LinkType::from($input['type']),
            'label' => $input['label'],
            'url' => $input['url'],
            'icon' => $input['icon'] ?? null,
        ];
    }
}
