<?php

namespace App\Http\Controllers\Central;

use App\Actions\Tenants\CreateTenant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\StoreTenantRequest;
use App\Http\Requests\Central\TenantWizardRules;
use App\Http\Requests\Central\ValidateTenantStepRequest;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class TenantCreateController extends Controller
{
    public function create(Request $request): InertiaResponse
    {
        $this->authorize('create', Tenant::class);

        return Inertia::render('Central/Tenants/Create', [
            'steps' => TenantWizardRules::steps(),
            'centralDomain' => TenantWizardRules::centralDomain(),
            'dnsTarget' => (string) config('tenancy.dns_target'),
            'defaults' => [
                'primary_color' => config('branding.defaults.primary_color'),
                'accent_color' => config('branding.defaults.accent_color'),
            ],
            // A failed final submit can hand the draft back, without the password.
            'draft' => $request->session()->get('draft'),
            'resumeStep' => $request->session()->get('wizard_step'),
        ]);
    }

    /**
     * Check one step. A password in the body is not a field of this step,
     * so it is ignored and not written to the session, a redirect, or the log.
     */
    public function validateStep(ValidateTenantStepRequest $request): Response
    {
        $this->authorize('create', Tenant::class);

        return response()->noContent();
    }

    public function store(StoreTenantRequest $request, CreateTenant $createTenant): RedirectResponse
    {
        $this->authorize('create', Tenant::class);

        try {
            $tenant = $createTenant(
                $request->validated('id'),
                $request->validated('name'),
                collect($request->validated('domains'))->map(fn (array $domain) => [
                    'domain' => $domain['domain'],
                    'is_primary' => $domain['is_primary'],
                ])->all(),
                $request->provisioningAdmin(),
                $request->validated('branding'),
            );
        } catch (ValidationException $exception) {
            return $this->backToWizard(
                $request,
                TenantWizardRules::firstInvalidStep(array_keys($exception->errors())),
                $exception->errors(),
            );
        }

        return redirect()
            ->route('central.tenants.show', $tenant)
            ->with('success', 'Tenant created. Setting it up in the background.');
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    private function backToWizard(StoreTenantRequest $request, string $step, array $errors = []): RedirectResponse
    {
        $admin = $request->validated('admin');
        unset($admin['password'], $admin['password_confirmation']);

        $redirect = redirect()
            ->route('central.tenants.create')
            ->with('wizard_step', $step)
            ->with('draft', [
                'id' => $request->validated('id'),
                'name' => $request->validated('name'),
                'domains' => $request->validated('domains'),
                'branding' => $request->validated('branding'),
                'admin' => $admin,
            ]);

        if ($errors !== []) {
            $redirect->withErrors($errors);
        }

        return $redirect;
    }
}
