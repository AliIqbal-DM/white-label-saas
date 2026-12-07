<?php

namespace App\Providers;

use App\Enums\CentralRole;
use App\Models\CentralAdmin;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * The parent also lets everyone in when APP_ENV is local. Only the gate
     * decides here, so a guest or a support admin is refused locally too.
     */
    protected function authorization(): void
    {
        $this->gate();

        Horizon::auth(function ($request) {
            return Gate::check('viewHorizon', [$request->user()]);
        });
    }

    /**
     * Same rule as AuditEventPolicy and ImpersonationLogPolicy. The
     * CentralAdmin check keeps out a tenant User, whose role is a different
     * enum from another guard.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', function ($user = null) {
            return $user instanceof CentralAdmin
                && $user->role === CentralRole::SuperAdmin;
        });
    }
}
