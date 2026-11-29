<?php

namespace App\Http\Requests\Central;

use App\Models\Tenant;
use App\Rules\BrandAssetFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadBrandAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tenant = $this->route('tenant');

        return $tenant instanceof Tenant
            && ($this->user('central')?->can('update', $tenant) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::rulesFor((string) $this->input('kind'));
    }

    protected function prepareForValidation(): void
    {
        $kind = $this->route('kind');

        if (is_string($kind) && $kind !== '') {
            $this->merge(['kind' => $kind]);
        }
    }

    /**
     * Shared with the upload action, so a controller and a direct call
     * reject the same file.
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(string $kind): array
    {
        return [
            'kind' => ['required', Rule::in(['logo', 'favicon'])],
            'file' => ['required', 'file', new BrandAssetFile($kind)],
        ];
    }
}
