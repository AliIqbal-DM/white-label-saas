<?php

namespace Tests\Tenancy;

use App\Models\Contact;
use App\Models\User;

class ContactScopeTest extends TenantTestCase
{
    public function test_a_user_sees_their_own_contacts_and_shared_ones(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        $tenant->run(function () {
            $admin = User::query()->firstOrFail();
            $owner = User::factory()->create();
            $colleague = User::factory()->create();

            $private = Contact::factory()->create([
                'owner_id' => $owner->id,
                'name' => 'Private',
                'is_shared' => false,
            ]);
            $shared = Contact::factory()->shared()->create([
                'owner_id' => $owner->id,
                'name' => 'Shared',
            ]);
            $colleaguePrivate = Contact::factory()->create([
                'owner_id' => $colleague->id,
                'name' => 'Colleague private',
                'is_shared' => false,
            ]);

            $adminIds = Contact::query()->visibleTo($admin)->pluck('id')->all();
            $ownerIds = Contact::query()->visibleTo($owner)->pluck('id')->all();
            $colleagueIds = Contact::query()->visibleTo($colleague)->pluck('id')->all();

            $this->assertEqualsCanonicalizing(
                [$private->id, $shared->id, $colleaguePrivate->id],
                $adminIds,
            );
            $this->assertEqualsCanonicalizing([$private->id, $shared->id], $ownerIds);
            $this->assertEqualsCanonicalizing([$shared->id, $colleaguePrivate->id], $colleagueIds);

            $this->assertNull(Contact::query()->visibleTo($colleague)->find($private->id));
            $this->assertNotNull(Contact::query()->visibleTo($colleague)->find($shared->id));
            $this->assertNotNull(Contact::query()->visibleTo($admin)->find($private->id));
            $this->assertNotNull(Contact::query()->visibleTo($owner)->find($private->id));
        });
    }
}
