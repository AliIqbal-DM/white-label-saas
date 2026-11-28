<?php

namespace App\Http\Requests\Central;

use App\Rules\UniqueDomain;
use App\Rules\ValidTenantDomain;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreDomainRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('central')?->can('manageDomains', $this->route('tenant')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'domain' => ['required', 'string', 'max:253', new ValidTenantDomain, new UniqueDomain],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('domain')) {
            $this->merge([
                'domain' => ValidTenantDomain::normalize((string) $this->input('domain')),
            ]);
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        // The show page banner reads this flash. The field error is the same text.
        $this->session()->flash('error', $validator->errors()->first());

        parent::failedValidation($validator);
    }
}
