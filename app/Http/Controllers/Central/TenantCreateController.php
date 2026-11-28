<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\TenantWizardRules;
use App\Http\Requests\Central\ValidateTenantStepRequest;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
            // A failed final submit can hand the draft back, without the password.
            'draft' => $request->session()->get('draft'),
            'resumeStep' => $request->session()->get('wizard_step'),
        ]);
    }

    /**
     * Check one step. The password is validated and then discarded: it is
     * not written to the session, a redirect, or the log.
     */
    public function validateStep(ValidateTenantStepRequest $request): Response
    {
        $this->authorize('create', Tenant::class);

        return response()->noContent();
    }
}
