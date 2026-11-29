<?php

namespace App\Http\Requests\Central;

use App\Models\Tenant;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ValidateTenantStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('central')?->can('create', Tenant::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'step' => ['required', Rule::in(TenantWizardRules::validatable())],
            ...TenantWizardRules::rulesFor((string) $this->input('step')),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return TenantWizardRules::attributes();
    }

    protected function prepareForValidation(): void
    {
        $this->replace(TenantWizardRules::prepare($this->all()));
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('step') === 'domains') {
                TenantWizardRules::after($validator);
            }
        });
    }
}
