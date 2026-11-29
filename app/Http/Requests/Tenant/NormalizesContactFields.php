<?php

namespace App\Http\Requests\Tenant;

trait NormalizesContactFields
{
    protected function prepareForValidation(): void
    {
        $this->merge(ContactRules::normalize($this->all()));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ContactRules::messages();
    }
}
