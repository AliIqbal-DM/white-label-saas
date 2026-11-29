<?php

namespace Tests\Tenancy;

use App\Enums\CentralRole;
use App\Enums\LinkType;
use App\Enums\TenantRole;
use App\Models\CentralAdmin;
use App\Models\Contact;
use App\Models\Domain;
use App\Models\Note;
use App\Models\Tag;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Models\TenantLink;
use App\Models\User;
use Database\Seeders\DemoTenantsSeeder;
use finfo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DemoSeederTest extends TenantTestCase
{
    protected function tearDown(): void
    {
        if (isset($this->app)) {
            if (tenancy()->initialized) {
                tenancy()->end();
            }

            foreach (['acme', 'globex'] as $id) {
                if (! in_array($id, $this->tenantIds, true)) {
                    $this->tenantIds[] = $id;
                }

                // A failed seed can leave the database without the tenant row.
                if (Tenant::query()->find($id) === null) {
                    $database = (string) config('tenancy.database.prefix').$id.(string) config('tenancy.database.suffix');

                    if (! str_starts_with($database, 'wl_test_')) {
                        throw new RuntimeException("Refusing to drop [{$database}].");
                    }

                    DB::statement("DROP DATABASE IF EXISTS `{$database}`");
                }

                Storage::disk('branding')->deleteDirectory($id);
            }

            // The decoy starts with platform_, so this cleanup is allowed to drop it.
            DB::statement('DROP DATABASE IF EXISTS `platform_seed_decoy`');
        }

        parent::tearDown();
    }

    public function test_the_seeder_creates_the_demo(): void
    {
        $this->seedDemo();

        $this->assertSame(2, CentralAdmin::query()->count());
        $this->assertCentralAdmin('admin@platform.test', 'Platform Admin', CentralRole::SuperAdmin);
        $this->assertCentralAdmin('support@platform.test', 'Platform Support', CentralRole::Support);

        $this->assertSame(['acme', 'globex'], Tenant::query()->orderBy('id')->pluck('id')->all());
        $this->assertSame('Acme', Tenant::query()->find('acme')->name);
        $this->assertSame('Globex', Tenant::query()->find('globex')->name);
        $this->assertSame(
            config('tenancy.database.prefix').'acme',
            Tenant::query()->find('acme')->database()->getName(),
        );
        $this->assertSame(
            config('tenancy.database.prefix').'globex',
            Tenant::query()->find('globex')->database()->getName(),
        );

        $this->assertSame(4, Domain::query()->count());
        $this->assertDomains('acme', 'acme.platform.test', 'app.acme.test');
        $this->assertDomains('globex', 'globex.platform.test', 'crm.globex.test');

        $this->assertSame(2, TenantBranding::query()->count());
        $this->assertBranding('acme', 'AcmeCRM', '#0D9488', '#D97706', 'support@acme.test', 'acme-logo.png', 'acme-favicon.png');
        $this->assertBranding('globex', 'GlobexHub', '#EA580C', '#1E3A5F', 'support@globex.test', 'globex-logo.png', 'globex-favicon.png');

        $this->assertSame(12, TenantLink::query()->count());
        $this->assertLinks('acme', [
            ['sidebar', 'Contacts', '/contacts', 'users'],
            ['sidebar', 'Pipeline', '/pipeline', 'bar-chart'],
            ['sidebar', 'Help', 'https://help.acme.test', 'life-buoy'],
            ['footer', 'Privacy', 'https://acme.test/privacy', null],
            ['footer', 'Terms', 'https://acme.test/terms', null],
            ['footer', 'Support', 'mailto:support@acme.test', null],
        ]);
        $this->assertLinks('globex', [
            ['sidebar', 'Directory', '/directory', 'users'],
            ['sidebar', 'Deals', '/deals', 'credit-card'],
            ['sidebar', 'Docs', 'https://docs.globex.test', 'book-open'],
            ['footer', 'Privacy', 'https://globex.test/privacy', null],
            ['footer', 'Terms', 'https://globex.test/terms', null],
            ['footer', 'Support', 'mailto:support@globex.test', null],
        ]);

        $this->assertTenantPeople('acme', 'Ada Okonkwo', 'admin@acme.test', [
            'ben@acme.test' => 'Ben Alvarez',
            'chloe@acme.test' => 'Chloe Berg',
            'diego@acme.test' => 'Diego Chen',
            'elena@acme.test' => 'Elena Duarte',
            'sam@shared.test' => 'Sam Rivera',
        ], $this->acmeContacts());

        $this->assertTenantPeople('globex', 'Omar Haddad', 'admin@globex.test', [
            'priya@globex.test' => 'Priya Shah',
            'quinn@globex.test' => 'Quinn Adler',
            'rosa@globex.test' => 'Rosa Kim',
            'theo@globex.test' => 'Theo Berg',
            'sam@shared.test' => 'Sam Okonkwo',
        ], $this->globexContacts());
    }

    public function test_logos_are_served_on_each_tenant_host(): void
    {
        $this->seedDemo();

        foreach ([
            'acme-logo.png' => ['http://acme.platform.test/branding/logo', 'http://app.acme.test/branding/logo'],
            'acme-favicon.png' => ['http://acme.platform.test/branding/favicon', 'http://app.acme.test/branding/favicon'],
            'globex-logo.png' => ['http://globex.platform.test/branding/logo', 'http://crm.globex.test/branding/logo'],
            'globex-favicon.png' => ['http://globex.platform.test/branding/favicon', 'http://crm.globex.test/branding/favicon'],
        ] as $file => $urls) {
            $path = database_path('seeders/assets/'.$file);
            $this->assertLessThan(20 * 1024, filesize($path));
            $this->assertSame('image/png', (new finfo(FILEINFO_MIME_TYPE))->file($path));
            $bytes = file_get_contents($path);

            foreach ($urls as $url) {
                $response = $this->get($url);
                $response->assertOk();
                $this->assertSame('image/png', $response->headers->get('Content-Type'));
                $this->assertSame($bytes, $this->streamed($response));
            }
        }
    }

    public function test_running_the_seeder_twice_gives_the_same_counts(): void
    {
        $this->seedDemo();
        $first = $this->counts();

        $this->assertSame([
            'admins' => 2,
            'tenants' => 2,
            'domains' => 4,
            'branding' => 2,
            'links' => 12,
            'acme' => ['users' => 6, 'contacts' => 20, 'tags' => 4, 'notes' => 3],
            'globex' => ['users' => 6, 'contacts' => 20, 'tags' => 4, 'notes' => 3],
        ], $first);

        $this->seedDemo();

        $this->assertSame($first, $this->counts());
    }

    public function test_the_seeder_replaces_leftover_demo_databases(): void
    {
        $this->tenantIds = ['acme', 'globex'];

        foreach (['acme', 'globex'] as $id) {
            $database = (string) config('tenancy.database.prefix').$id;
            $this->assertSame('wl_test_', config('tenancy.database.prefix'));
            $this->assertTrue(str_starts_with($database, 'wl_test_'));
            DB::statement("DROP DATABASE IF EXISTS `{$database}`");
            DB::statement("CREATE DATABASE `{$database}`");
            DB::statement("CREATE TABLE `{$database}`.seed_marker (id INT)");
        }

        $this->assertSame(0, Tenant::query()->count());

        $this->seed();

        foreach (['acme', 'globex'] as $id) {
            $database = (string) config('tenancy.database.prefix').$id;
            $this->assertNull($this->table($database, 'seed_marker'));
            $this->assertNotNull($this->table($database, 'users'));
            $this->assertNotNull(Tenant::query()->find($id));
        }
    }

    public function test_the_seeder_does_not_drop_a_database_outside_the_prefix(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `platform_seed_decoy`');
        DB::statement('CREATE DATABASE `platform_seed_decoy`');
        DB::statement('CREATE TABLE `platform_seed_decoy`.kept (id INT)');

        $this->seedDemo();

        $this->assertNotNull($this->table('platform_seed_decoy', 'kept'));
        $this->assertNotNull(Tenant::query()->find('acme'));
        $this->assertNotNull($this->table(
            (string) config('tenancy.database.prefix').'acme',
            'users',
        ));
    }

    public function test_the_shared_email_logs_in_separately_on_each_tenant(): void
    {
        $this->seedDemo();

        Tenant::query()->find('acme')->run(function () {
            $sam = User::query()->where('email', 'sam@shared.test')->firstOrFail();
            $this->assertSame('Sam Rivera', $sam->name);
            $this->assertTrue($sam->isUser());
            $this->assertTrue(Hash::check('password', $sam->password));
        });

        Tenant::query()->find('globex')->run(function () {
            $sam = User::query()->where('email', 'sam@shared.test')->firstOrFail();
            $this->assertSame('Sam Okonkwo', $sam->name);
            $this->assertTrue($sam->isUser());
        });

        $this->dropSessionStore();

        $acme = $this->post('http://acme.platform.test/login', [
            'email' => 'sam@shared.test',
            'password' => 'password',
        ]);
        $acme->assertRedirect(route('tenant.dashboard'));

        $this->onHost($acme)
            ->get('http://acme.platform.test/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'sam@shared.test')
                ->where('auth.user.name', 'Sam Rivera'));

        // The acme session cookie is a guest on globex. The accounts are unrelated.
        $this->onHost($acme)
            ->get('http://globex.platform.test/dashboard')
            ->assertRedirect(route('tenant.login'));

        $this->assertGuest('tenant');

        $this->forgetCookies();

        $globex = $this->post('http://globex.platform.test/login', [
            'email' => 'sam@shared.test',
            'password' => 'password',
        ]);
        $globex->assertRedirect(route('tenant.dashboard'));

        $this->onHost($globex)
            ->get('http://globex.platform.test/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', 'sam@shared.test')
                ->where('auth.user.name', 'Sam Okonkwo'));

        $this->onHost($globex)
            ->get('http://acme.platform.test/dashboard')
            ->assertRedirect(route('tenant.login'));
    }

    /**
     * The test client keeps the session store from the previous host.
     * Copy the cookie and drop that store without deleting the session row,
     * so the next request opens the store after tenancy is initialized.
     */
    private function onHost(TestResponse $response): static
    {
        $cookie = $response->getCookie(config('session.cookie'), false);

        if ($cookie === null) {
            throw new RuntimeException('The response did not set a session cookie.');
        }

        $this->dropSessionStore();

        return $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue());
    }

    private function forgetCookies(): void
    {
        $this->dropSessionStore();
        $this->unencryptedCookies = [];
        $this->defaultCookies = [];
    }

    private function dropSessionStore(): void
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
    }

    public function test_the_demo_seeder_does_not_run_inside_a_tenant(): void
    {
        $this->seedDemo();
        $database = (string) config('tenancy.database.prefix').'acme';
        DB::statement("CREATE TABLE `{$database}`.seed_marker (id INT)");

        tenancy()->initialize(Tenant::query()->find('acme'));
        $this->seed(DemoTenantsSeeder::class);
        tenancy()->end();

        $this->assertNotNull($this->table($database, 'seed_marker'));
        $this->assertSame(2, Tenant::query()->count());
    }

    private function seedDemo(): void
    {
        $this->tenantIds = ['acme', 'globex'];
        $this->seed();
    }

    private function assertCentralAdmin(string $email, string $name, CentralRole $role): void
    {
        $admin = CentralAdmin::query()->where('email', $email)->firstOrFail();

        $this->assertSame($name, $admin->name);
        $this->assertSame($role, $admin->role);
        $this->assertTrue(Hash::check('password', $admin->password));
    }

    private function assertDomains(string $id, string $primary, string $custom): void
    {
        $tenant = Tenant::query()->findOrFail($id);

        $this->assertSame($primary, $tenant->primaryDomain->domain);
        $this->assertTrue($tenant->primaryDomain->is_primary);
        $this->assertTrue($tenant->primaryDomain->isSubdomain());

        $secondary = $tenant->domains->firstWhere('domain', $custom);
        $this->assertNotNull($secondary);
        $this->assertFalse($secondary->is_primary);
        $this->assertFalse($secondary->isSubdomain());
    }

    private function assertBranding(
        string $id,
        string $appName,
        string $primary,
        string $accent,
        string $support,
        string $logo,
        string $favicon,
    ): void {
        $branding = TenantBranding::query()->where('tenant_id', $id)->firstOrFail();

        $this->assertSame($appName, $branding->app_name);
        $this->assertSame($primary, $branding->primary_color);
        $this->assertSame($accent, $branding->accent_color);
        $this->assertSame($support, $branding->support_email);
        $this->assertTrue(Storage::disk('branding')->exists($branding->logo_path));
        $this->assertTrue(Storage::disk('branding')->exists($branding->favicon_path));
        $this->assertSame(
            file_get_contents(database_path('seeders/assets/'.$logo)),
            Storage::disk('branding')->get($branding->logo_path),
        );
        $this->assertSame(
            file_get_contents(database_path('seeders/assets/'.$favicon)),
            Storage::disk('branding')->get($branding->favicon_path),
        );
        $this->assertStringStartsWith($id.'/', $branding->logo_path);
        $this->assertStringStartsWith($id.'/', $branding->favicon_path);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: ?string}>  $expected
     */
    private function assertLinks(string $id, array $expected): void
    {
        $stored = [
            'sidebar' => TenantLink::query()->where('tenant_id', $id)->where('type', LinkType::Sidebar)->orderBy('sort_order')->get()->values(),
            'footer' => TenantLink::query()->where('tenant_id', $id)->where('type', LinkType::Footer)->orderBy('sort_order')->get()->values(),
        ];
        $cursor = ['sidebar' => 0, 'footer' => 0];

        foreach ($expected as [$type, $label, $url, $icon]) {
            $link = $stored[$type][$cursor[$type]];
            $cursor[$type]++;

            $this->assertSame($label, $link->label);
            $this->assertSame($url, $link->url);
            $this->assertSame($icon, $link->icon);
            $this->assertSame($cursor[$type], $link->sort_order);
        }

        $this->assertSame(3, $cursor['sidebar']);
        $this->assertSame(3, $cursor['footer']);
    }

    /**
     * @param  array<string, string>  $users
     * @param  list<array{name: string, email: string, phone: string, company: string, shared: bool, tags: list<string>, owner: string, note?: string}>  $contacts
     */
    private function assertTenantPeople(string $id, string $adminName, string $adminEmail, array $users, array $contacts): void
    {
        Tenant::query()->findOrFail($id)->run(function () use ($adminName, $adminEmail, $users, $contacts) {
            $this->assertSame(6, User::query()->count());

            $admin = User::query()->where('email', $adminEmail)->firstOrFail();
            $this->assertSame($adminName, $admin->name);
            $this->assertSame(TenantRole::Admin, $admin->role);
            $this->assertTrue(Hash::check('password', $admin->password));

            foreach ($users as $email => $name) {
                $user = User::query()->where('email', $email)->firstOrFail();
                $this->assertSame($name, $user->name);
                $this->assertSame(TenantRole::User, $user->role);
                $this->assertTrue(Hash::check('password', $user->password));
            }

            $this->assertSame(20, Contact::query()->count());
            $this->assertSame(10, Contact::query()->where('is_shared', true)->count());
            $this->assertSame(10, Contact::query()->where('is_shared', false)->count());
            $this->assertSame(
                ['client', 'lead', 'partner', 'vip'],
                Tag::query()->orderBy('name')->pluck('name')->all(),
            );
            $this->assertSame(5, Contact::query()->distinct()->count('owner_id'));
            $this->assertSame(3, Note::query()->count());

            foreach ($contacts as $expected) {
                $contact = Contact::query()->where('email', $expected['email'])->firstOrFail();
                $this->assertSame($expected['name'], $contact->name);
                $this->assertSame($expected['phone'], $contact->phone);
                $this->assertSame($expected['company'], $contact->company);
                $this->assertSame($expected['shared'], $contact->is_shared);
                $this->assertSame($expected['owner'], $contact->owner->email);
                $expectedTags = $expected['tags'];
                sort($expectedTags);
                $this->assertSame($expectedTags, $contact->tags->pluck('name')->all());

                if (isset($expected['note'])) {
                    $this->assertSame($expected['note'], $contact->notes->sole()->body);
                    $this->assertSame($expected['owner'], $contact->notes->sole()->author->email);
                } else {
                    $this->assertSame(0, $contact->notes()->count());
                }
            }
        });
    }

    /**
     * @return array<string, int|array<string, int>>
     */
    private function counts(): array
    {
        $counts = [
            'admins' => CentralAdmin::query()->count(),
            'tenants' => Tenant::query()->count(),
            'domains' => Domain::query()->count(),
            'branding' => TenantBranding::query()->count(),
            'links' => TenantLink::query()->count(),
        ];

        foreach (['acme', 'globex'] as $id) {
            Tenant::query()->findOrFail($id)->run(function () use (&$counts, $id) {
                $counts[$id] = [
                    'users' => User::query()->count(),
                    'contacts' => Contact::query()->count(),
                    'tags' => Tag::query()->count(),
                    'notes' => Note::query()->count(),
                ];
            });
        }

        return $counts;
    }

    private function table(string $database, string $table): ?object
    {
        if (! str_starts_with($database, 'wl_test_') && $database !== 'platform_seed_decoy') {
            throw new RuntimeException("Refusing to inspect database [{$database}].");
        }

        return DB::selectOne(
            'select TABLE_NAME from information_schema.TABLES where TABLE_SCHEMA = ? and TABLE_NAME = ?',
            [$database, $table],
        );
    }

    private function streamed(TestResponse $response): string
    {
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);

        return $response->baseResponse->getFile()->getContent();
    }

    /**
     * @return list<array{name: string, email: string, phone: string, company: string, shared: bool, tags: list<string>, owner: string, note?: string}>
     */
    private function acmeContacts(): array
    {
        return [
            $this->contact('Maya Chen', 'maya.chen@northwind.test', '+1 415 555 0101', 'Northwind Traders', true, ['client'], 'ben@acme.test', 'Asked for a demo of the pipeline next Tuesday.'),
            $this->contact('Luis Ortega', 'luis.ortega@contoso.test', '+1 212 555 0144', 'Contoso Ltd', false, ['lead'], 'chloe@acme.test'),
            $this->contact('Amina Diallo', 'amina.diallo@fabrikam.test', '+44 20 7946 0991', 'Fabrikam', true, ['vip'], 'diego@acme.test', 'VIP. Send the renewal terms before Friday.'),
            $this->contact('Jonah Blake', 'jonah.blake@adventure.test', '+1 303 555 0177', 'Adventure Works', false, ['partner'], 'elena@acme.test'),
            $this->contact('Hana Sato', 'hana.sato@wideworld.test', '+81 3 5550 2210', 'Wide World Importers', true, ['client'], 'sam@shared.test'),
            $this->contact('Omar Farouk', 'omar.farouk@litware.test', '+971 4 555 0188', 'Litware Inc', false, ['lead'], 'ben@acme.test'),
            $this->contact('Freya Nielsen', 'freya.nielsen@tailspin.test', '+45 32 55 01 19', 'Tailspin Toys', true, ['vip', 'client'], 'chloe@acme.test', 'Prefers a morning call. Do not email the proposal.'),
            $this->contact('Carlos Mendes', 'carlos.mendes@proseware.test', '+55 11 5555 0162', 'Proseware', false, ['partner'], 'diego@acme.test'),
            $this->contact('Priya Nair', 'priya.nair@cohowinery.test', '+91 22 5555 0148', 'Coho Winery', true, ['lead'], 'elena@acme.test'),
            $this->contact('Erik Lind', 'erik.lind@alpine.test', '+46 8 555 0133', 'Alpine Ski House', false, ['client'], 'sam@shared.test'),
            $this->contact('Sofia Rossi', 'sofia.rossi@lucerne.test', '+39 06 5555 0127', 'Lucerne Publishing', true, ['partner'], 'ben@acme.test'),
            $this->contact('Noah Williams', 'noah.williams@fourthcoffee.test', '+1 617 555 0190', 'Fourth Coffee', false, ['vip'], 'chloe@acme.test'),
            $this->contact('Leila Haddad', 'leila.haddad@vanarsdel.test', '+961 1 555 014', 'VanArsdel Ltd', true, ['client', 'lead'], 'diego@acme.test'),
            $this->contact('Tomoko Abe', 'tomoko.abe@adatum.test', '+81 6 5550 2275', 'A. Datum Corporation', false, ['partner'], 'elena@acme.test'),
            $this->contact('Isaac Cohen', 'isaac.cohen@graphic.test', '+1 718 555 0112', 'Graphic Design Institute', true, ['lead'], 'sam@shared.test'),
            $this->contact('Amara Okonkwo', 'amara.okonkwo@southridge.test', '+234 1 555 0166', 'Southridge Video', false, ['vip'], 'ben@acme.test'),
            $this->contact('Hugo Berger', 'hugo.berger@reeves.test', '+33 1 55 55 01 80', 'Reeves & Partners', true, ['client'], 'chloe@acme.test'),
            $this->contact('Nina Kovacs', 'nina.kovacs@woodgrove.test', '+36 1 555 0194', 'Woodgrove Bank', false, ['partner', 'vip'], 'diego@acme.test'),
            $this->contact('Mateo Silva', 'mateo.silva@margies.test', '+54 11 5555 0139', "Margie's Travel", true, ['lead'], 'elena@acme.test'),
            $this->contact('Elena Popova', 'elena.popova@blueyonder.test', '+7 495 555 0155', 'Blue Yonder Airlines', false, ['client'], 'sam@shared.test'),
        ];
    }

    /**
     * @return list<array{name: string, email: string, phone: string, company: string, shared: bool, tags: list<string>, owner: string, note?: string}>
     */
    private function globexContacts(): array
    {
        return [
            $this->contact('Grace Porter', 'grace.porter@humongous.test', '+1 206 555 0108', 'Humongous Insurance', true, ['client'], 'priya@globex.test', 'Wants the directory export before the board meeting.'),
            $this->contact('Kenji Watanabe', 'kenji.watanabe@nod.test', '+81 3 5550 2244', 'Nod Publishers', false, ['lead'], 'quinn@globex.test'),
            $this->contact('Fatima El-Sayed', 'fatima.elsayed@parnell.test', '+20 2 555 0173', 'Parnell Aerospace', true, ['vip'], 'rosa@globex.test'),
            $this->contact('Lars Holm', 'lars.holm@consolidated.test', '+46 31 555 012', 'Consolidated Messenger', false, ['partner'], 'theo@globex.test'),
            $this->contact('Ingrid Solberg', 'ingrid.solberg@firstup.test', '+47 21 55 01 64', 'First Up Consultants', true, ['client'], 'sam@shared.test'),
            $this->contact('Andre Costa', 'andre.costa@fabrikam-br.test', '+55 21 5555 0181', 'Fabrikam Brazil', false, ['lead'], 'priya@globex.test'),
            $this->contact('Yara Mansour', 'yara.mansour@adatum-me.test', '+971 4 555 0129', 'A. Datum Middle East', true, ['partner', 'client'], 'quinn@globex.test', 'Partner introduction. Loop in legal on the contract.'),
            $this->contact('Felix Braun', 'felix.braun@wingtip.test', '+49 30 555 0167', 'Wingtip Toys', false, ['vip'], 'rosa@globex.test'),
            $this->contact('Chloe Martin', 'chloe.martin@school.test', '+33 4 55 55 01 21', 'School of Fine Art', true, ['lead'], 'theo@globex.test'),
            $this->contact('Samuel Boateng', 'samuel.boateng@citypower.test', '+233 30 555 0145', 'City Power & Light', false, ['client'], 'sam@shared.test'),
            $this->contact('Aiko Fujita', 'aiko.fujita@trey.test', '+81 6 5550 2290', 'Trey Research', true, ['vip'], 'priya@globex.test'),
            $this->contact('Pavel Novak', 'pavel.novak@litware-eu.test', '+420 2 5550 118', 'Litware Europe', false, ['partner'], 'quinn@globex.test'),
            $this->contact('Rosa Alvarez', 'rosa.alvarez@contoso-mx.test', '+52 55 5555 0174', 'Contoso Mexico', true, ['lead', 'vip'], 'rosa@globex.test'),
            $this->contact('Henrik Dahl', 'henrik.dahl@adventure-dk.test', '+45 70 55 01 36', 'Adventure Works Denmark', false, ['client'], 'theo@globex.test'),
            $this->contact('Nadia Rahman', 'nadia.rahman@wideworld-uk.test', '+44 161 496 0123', 'Wide World UK', true, ['partner'], 'sam@shared.test', 'Asked support to confirm the billing contact.'),
            $this->contact('Luca Bianchi', 'luca.bianchi@northwind-it.test', '+39 02 5555 0196', 'Northwind Italy', false, ['lead'], 'priya@globex.test'),
            $this->contact('Esther Kwame', 'esther.kwame@fourth-gh.test', '+233 30 555 0188', 'Fourth Coffee Ghana', true, ['client'], 'quinn@globex.test'),
            $this->contact('Owen Murphy', 'owen.murphy@graphic-ie.test', '+353 1 555 0142', 'Graphic Design Ireland', false, ['vip'], 'rosa@globex.test'),
            $this->contact('Mina Park', 'mina.park@southridge-kr.test', '+82 2 555 0133', 'Southridge Korea', true, ['partner', 'lead'], 'theo@globex.test'),
            $this->contact('Victor Lang', 'victor.lang@coho.test', '+1 503 555 0179', 'Coho Vineyard', false, ['client'], 'sam@shared.test'),
        ];
    }

    /**
     * @param  list<string>  $tags
     * @return array{name: string, email: string, phone: string, company: string, shared: bool, tags: list<string>, owner: string, note?: string}
     */
    private function contact(
        string $name,
        string $email,
        string $phone,
        string $company,
        bool $shared,
        array $tags,
        string $owner,
        ?string $note = null,
    ): array {
        $row = [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'company' => $company,
            'shared' => $shared,
            'tags' => $tags,
            'owner' => $owner,
        ];

        if ($note !== null) {
            $row['note'] = $note;
        }

        return $row;
    }
}
