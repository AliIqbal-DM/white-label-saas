<?php

namespace Tests\Tenancy;

use App\Actions\Contacts\CreateContact;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

class TenantContactDashboardTest extends TenantTestCase
{
    public function test_the_dashboard_counts_only_visible_contacts(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test', [
            'email' => 'ada@acme.test',
        ]);

        $tenant->run(function () {
            $bea = User::factory()->create([
                'email' => 'bea@acme.test',
                'password' => 'password',
            ]);
            $cam = User::factory()->create([
                'email' => 'cam@acme.test',
                'password' => 'password',
            ]);

            app(CreateContact::class)($bea, 'Bea private', null, null, null, false);
            app(CreateContact::class)($bea, 'Bea shared', null, null, null, true);
            app(CreateContact::class)($cam, 'Cam private', null, null, null, false);
        });

        $this->login('acme.platform.test', 'cam@acme.test');

        $this->get('http://acme.platform.test/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Tenant/App/Dashboard')
                ->where('myContactCount', 1)
                ->where('sharedWithMeCount', 1));

        $this->login('acme.platform.test', 'ada@acme.test');

        $this->get('http://acme.platform.test/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('contactCount', 3));
    }

    private function login(string $domain, string $email, string $password = 'password'): void
    {
        // The guard keeps the previous user. A second login would otherwise
        // stay on the first account, and the count would not change.
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post('http://'.$domain.'/login', [
            'email' => $email,
            'password' => $password,
        ])->assertRedirect($this->tenantAreaHome($domain, $email));
    }
}
