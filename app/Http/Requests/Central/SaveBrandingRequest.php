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
        return self::fieldRules();
    }

    /**
     * Shared with the creation wizard and CreateTenant.
     *
     * @return array<string, mixed>
     */
    public static function fieldRules(): array
    {
        return [
            'app_name' => ['required', 'string', 'max:60'],
            'primary_color' => ['required', 'string', new HexColor],
            'accent_color' => ['required', 'string', new HexColor],
            'support_email' => ['nullable', 'string', 'max:255', 'email'],
        ];
    }

    /**
     * The same fields under a prefix, so the wizard can nest them.
     *
     * @return array<string, mixed>
     */
    public static function prefixedRules(string $prefix): array
    {
        $rules = [];

        foreach (self::fieldRules() as $field => $rule) {
            $rules[$prefix.'.'.$field] = $rule;
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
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

        return $input;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(self::normalize($this->all()));
    }
}
