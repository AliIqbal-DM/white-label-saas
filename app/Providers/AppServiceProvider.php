<?php

namespace App\Providers;

use Illuminate\Foundation\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Herd serves public/build on every *.platform.test host. Root-relative
        // URLs keep <script type="module"> on the current host.
        $this->app->afterResolving(Vite::class, function (Vite $vite) {
            $vite->createAssetPathsUsing(fn (string $path) => '/'.ltrim($path, '/'));
            $vite->prefetch(concurrency: 3);
        });

        // The Sanctum package config still names the removed web guard.
        config()->set('sanctum.guard', []);
    }
}
