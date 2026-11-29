<?php

namespace App\Http\Controllers\Central;

use App\Actions\Tenants\AddDomain;
use App\Actions\Tenants\RemoveDomain;
use App\Actions\Tenants\SetPrimaryDomain;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\StoreDomainRequest;
use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class TenantDomainController extends Controller
{
    public function store(StoreDomainRequest $request, Tenant $tenant, AddDomain $addDomain): RedirectResponse
    {
        $this->authorize('manageDomains', $tenant);

        try {
            $addDomain(
                $tenant,
                $request->validated('domain'),
                $request->boolean('is_primary'),
            );
        } catch (ValidationException $exception) {
            return $this->backWithDomainError($exception);
        }

        return redirect()
            ->route('central.tenants.show', $tenant)
            ->with('success', 'Domain added.');
    }

    public function destroy(Tenant $tenant, Domain $domain, RemoveDomain $removeDomain): RedirectResponse
    {
        $this->authorize('manageDomains', $tenant);

        try {
            $removeDomain($tenant, $domain);
        } catch (ValidationException $exception) {
            return $this->backWithDomainError($exception);
        }

        return redirect()
            ->route('central.tenants.show', $tenant)
            ->with('success', 'Domain removed.');
    }

    public function setPrimary(Tenant $tenant, Domain $domain, SetPrimaryDomain $setPrimaryDomain): RedirectResponse
    {
        $this->authorize('manageDomains', $tenant);

        try {
            $setPrimaryDomain($tenant, $domain);
        } catch (ValidationException $exception) {
            return $this->backWithDomainError($exception);
        }

        return redirect()
            ->route('central.tenants.show', $tenant)
            ->with('success', 'Primary domain updated.');
    }

    private function backWithDomainError(ValidationException $exception): RedirectResponse
    {
        $message = collect($exception->errors())->flatten()->first();

        return back()
            ->withErrors($exception->errors())
            ->with('error', $message);
    }
}
