<?php

namespace App\Http\Requests\Central;

use Illuminate\Foundation\Http\FormRequest;

class DeleteTenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('central')?->can('delete', $this->route('tenant')) ?? false;
    }

    /**
     * The typed name is checked again by DeleteTenant. This only requires
     * that the field was sent.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
        ];
    }
}
