<?php

namespace App\Http\Requests\Central;

use App\Models\Tenant;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class StoreTenantRequest extends FormRequest
{
    protected $redirectRoute = 'central.tenants.create';

    public function authorize(): bool
    {
        return $this->user('central')?->can('create', Tenant::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return TenantWizardRules::rules();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return TenantWizardRules::attributes();
    }

    /**
     * The plain password is hashed here so the action stores a hash and
     * the queued job never receives the password.
     *
     * @return array{name: string, email: string, password: string}
     */
    public function provisioningAdmin(): array
    {
        $admin = $this->validated('admin');

        return [
            'name' => $admin['name'],
            'email' => $admin['email'],
            'password' => Hash::make($admin['password']),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->replace(TenantWizardRules::prepare($this->all()));
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            TenantWizardRules::after($validator);
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        // The exception handler flashes the original request, and dontFlash
        // only drops a top-level password. This request is built here so the
        // nested password is never written to the session.
        $admin = $this->input('admin');

        if (is_array($admin)) {
            unset($admin['password'], $admin['password_confirmation']);
        }

        $input = $this->except(['_token', '_method']);

        if (is_array($admin)) {
            $input['admin'] = $admin;
        }

        $this->session()->flash(
            'wizard_step',
            TenantWizardRules::firstInvalidStep(array_keys($validator->errors()->messages())),
        );
        $this->session()->flash('draft', [
            'id' => $input['id'] ?? null,
            'name' => $input['name'] ?? null,
            'domains' => $input['domains'] ?? null,
            'branding' => $input['branding'] ?? null,
            'admin' => is_array($admin) ? $admin : [],
        ]);

        $response = redirect()->to($this->getRedirectUrl())
            ->withInput($input)
            ->withErrors($validator->errors(), $this->errorBag);

        throw new ValidationException($validator, $response);
    }
}
