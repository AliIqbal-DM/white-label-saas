<?php

namespace App\Providers;

use App\Support\Branding\BrandingCache;
use Illuminate\Foundation\Vite;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Features\UserImpersonation;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Resolved once. See BrandingCache: the repository must not follow
        // the tagged cache manager that tenancy swaps in and out.
        $this->app->singleton(BrandingCache::class, function ($app) {
            return new BrandingCache($app->make('cache')->store());
        });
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

        // The package default is already 60. Set it here so a later release
        // cannot lengthen the window without this line changing.
        UserImpersonation::$ttl = 60;
    }
}
