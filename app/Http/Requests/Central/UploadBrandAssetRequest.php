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
        $kind = (string) $this->input('kind');

        return [
            'kind' => ['required', Rule::in(['logo', 'favicon'])],
            'file' => ['required', 'file', new BrandAssetFile($kind)],
        ];
    }
}
