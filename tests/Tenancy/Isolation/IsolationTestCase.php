<?php

namespace Tests\Tenancy\Isolation;

use App\Enums\TenantRole;
use App\Models\CentralAdmin;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Tenancy\TenantTestCase;

/**
 * Two tenants in one test. Acme and Globex each have an admin and a user.
 * A request for one host is followed by a request for the other, so a leak
 * in either direction fails.
 */
abstract class IsolationTestCase extends TenantTestCase
{
    protected Tenant $acme;

    protected Tenant $globex;

    protected function tenants(): void
    {
        if (isset($this->acme)) {
            return;
        }

        $this->acme = $this->createTenant('acme', 'acme.platform.test', [
            'name' => 'Ada Admin',
            'email' => 'ada@acme.test',
            'password' => 'password',
            'role' => TenantRole::Admin,
        ]);
        $this->acme->run(function () {
            User::factory()->user()->create([
                'name' => 'Bea',
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
        });

        $this->globex = $this->createTenant('globex', 'globex.platform.test', [
            'name' => 'Gus Admin',
            'email' => 'gus@globex.test',
            'password' => 'password',
            'role' => TenantRole::Admin,
        ]);
        $this->globex->run(function () {
            User::factory()->user()->create([
                'name' => 'Gina',
                'email' => 'gina@globex.test',
                'password' => 'password',
            ]);
        });
    }

    protected function userId(Tenant $tenant, string $email): int
    {
        return (int) $tenant->run(fn () => User::query()->where('email', $email)->value('id'));
    }

    /**
     * The test client keeps the session store from the previous host.
     * Drop it before replaying a cookie, which is what a new request does.
     */
    protected function replaySession(TestResponse $response): static
    {
        $cookie = $response->getCookie(config('session.cookie'), false);

        if ($cookie === null) {
            throw new RuntimeException('The response did not set a session cookie.');
        }

        $this->leaveTenant();

        return $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    }

    protected function login(string $domain, string $email, string $password = 'password'): TestResponse
    {
        $this->leaveTenant();

        return $this->post('http://'.$domain.'/login', [
            'email' => $email,
            'password' => $password,
        ]);
    }

    /**
     * A tenant request leaves the session store on the tenant connection.
     * The next central request needs a new store, which is what a browser does.
     */
    protected function leaveTenant(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $this->app['auth']->forgetGuards();

        if ($this->app->resolved('session')) {
            $this->app->make('session')->forgetDrivers();
        }

        $this->app->forgetInstance('session.store');
        $this->app->forgetInstance('redirect');

        $this->unencryptedCookies = [];
        $this->defaultCookies = [];
    }

    protected function centralConnection(): string
    {
        return (string) config('tenancy.database.central_connection');
    }

    /**
     * Jobs are rows in the central database. The connection name is fixed
     * while tenancy is off, so a later tenant request still writes here.
     */
    protected function useCentralQueue(): void
    {
        $this->leaveTenant();

        $connection = (string) config('database.default');

        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => $connection,
        ]);

        DB::connection($connection)->table('jobs')->delete();
    }

    protected function workQueue(): void
    {
        $this->leaveTenant();

        $this->assertFalse(tenancy()->initialized);

        $this->artisan('queue:work', [
            'connection' => 'database',
            '--stop-when-empty' => true,
            '--tries' => 1,
        ])->assertExitCode(0);
    }

    protected function impersonationUrl(CentralAdmin $admin, Tenant $tenant, int $userId): string
    {
        $this->leaveTenant();

        $this->markOwner($tenant);
        $this->leaveTenant();

        $response = $this->actingAs($admin, 'central')->post(
            route('central.tenants.impersonate-owner', $tenant),
            [],
            ['X-Inertia' => 'true'],
        );

        $response->assertStatus(409);

        $url = (string) $response->headers->get('X-Inertia-Location');
        $this->assertNotSame('', $url);

        $this->leaveTenant();

        return $url;
    }
}
