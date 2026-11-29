<?php

namespace App\Http\Requests\Central;

use App\Models\Tenant;
use App\Rules\HexColor;
use Illuminate\Foundation\Http\FormRequest;

class SaveBrandingRequest extends FormRequest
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
        return [
            'app_name' => ['required', 'string', 'max:60'],
            'primary_color' => ['required', 'string', new HexColor],
            'accent_color' => ['required', 'string', new HexColor],
            'support_email' => ['nullable', 'string', 'max:255', 'email'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['app_name', 'primary_color', 'accent_color', 'support_email'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $merge[$field] = trim($this->input($field));
            }
        }

        foreach (['primary_color', 'accent_color'] as $field) {
            if (isset($merge[$field])) {
                $merge[$field] = HexColor::normalize($merge[$field]);
            }
        }

        if (array_key_exists('support_email', $merge) && $merge['support_email'] === '') {
            $merge['support_email'] = null;
        }

        $this->merge($merge);
    }
}
