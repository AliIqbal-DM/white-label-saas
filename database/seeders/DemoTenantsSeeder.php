<?php

namespace Database\Seeders;

use App\Actions\Branding\SaveLink;
use App\Actions\Branding\UploadBrandAsset;
use App\Actions\Contacts\AddNote;
use App\Actions\Contacts\CreateContact;
use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\DeleteTenant;
use App\Actions\Users\CreateUser;
use App\Enums\TenantRole;
use App\Jobs\ProvisionTenantJob;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Two branded demo tenants, built through the same actions as the wizard.
 * Running it again deletes only acme and globex, then creates them again.
 * The password on every account is "password", and it is for a demo only.
 */
class DemoTenantsSeeder extends Seeder
{
    /** @var list<string> */
    private const IDS = ['acme', 'globex'];

    public function run(): void
    {
        // tenants:seed runs the root seeder inside a tenant. This seeder
        // creates central rows and tenant databases, so it only runs from
        // db:seed, where tenancy has not been initialized.
        if (tenancy()->initialized) {
            return;
        }

        foreach (self::IDS as $id) {
            $this->remove($id);
        }

        $this->create($this->acme());
        $this->create($this->globex());
    }

    /**
     * @param  array{
     *     id: string,
     *     name: string,
     *     domains: list<array{domain: string, is_primary: bool}>,
     *     admin: array{name: string, email: string, password: string},
     *     branding: array{app_name: string, primary_color: string, accent_color: string, support_email: string},
     *     logo: string,
     *     favicon: string,
     *     links: list<array{type: string, label: string, url: string, icon?: string}>,
     *     users: list<array{name: string, email: string}>,
     *     contacts: list<array{name: string, email: string, phone: string, company: string, shared: bool, tags: list<string>, owner: string, note?: string}>
     * }  $definition
     */
    private function create(array $definition): void
    {
        // queue: false so this does not also push a redis job. The demo
        // has to be ready before the users and contacts below are inserted,
        // and db:seed does not wait for a worker.
        // The wizard never passes a password. Demo tenants do, so the
        // README logins keep working. The credentials card shows that
        // same password, which is fine for demo data.
        $tenant = app(CreateTenant::class)(
            $definition['id'],
            $definition['name'],
            $definition['domains'],
            [
                'name' => $definition['admin']['name'],
                'email' => $definition['admin']['email'],
            ],
            $definition['branding'],
            false,
            $definition['admin']['password'],
        );

        ProvisionTenantJob::dispatchSync($tenant->getTenantKey());

        // dispatchSync updates the stored row. This instance still has
        // status provisioning and the password hash, and a later save
        // would write them back.
        $tenant->refresh();

        app(UploadBrandAsset::class)($tenant, 'logo', $this->asset($definition['logo']));
        app(UploadBrandAsset::class)($tenant, 'favicon', $this->asset($definition['favicon']));

        foreach ($definition['links'] as $link) {
            app(SaveLink::class)($tenant, $link);
        }

        $tenant->run(function () use ($definition) {
            foreach ($definition['users'] as $user) {
                app(CreateUser::class)(
                    $user['name'],
                    $user['email'],
                    TenantRole::User,
                    'password',
                );
            }

            $owners = User::query()->get()->keyBy(fn (User $user) => $user->email);

            foreach ($definition['contacts'] as $contact) {
                $owner = $owners->get($contact['owner']);

                if (! $owner instanceof User) {
                    throw new RuntimeException("Demo contact [{$contact['email']}] has no owner [{$contact['owner']}].");
                }

                $created = app(CreateContact::class)(
                    $owner,
                    $contact['name'],
                    $contact['email'],
                    $contact['phone'],
                    $contact['company'],
                    $contact['shared'],
                    $contact['tags'],
                );

                if (isset($contact['note'])) {
                    app(AddNote::class)($owner, $created, $contact['note']);
                }
            }
        });
    }

    private function remove(string $id): void
    {
        $tenant = Tenant::query()->find($id);

        if ($tenant !== null) {
            app(DeleteTenant::class)($tenant, $tenant->name);
        }

        // migrate:fresh drops the central row and leaves the database behind.
        $this->dropLeftoverDatabase($id);
        $this->forgetBrandFiles($id);
    }

    /**
     * Only the two demo ids, and only a name that starts with the configured prefix.
     */
    private function dropLeftoverDatabase(string $id): void
    {
        $database = $this->demoDatabaseName($id);

        DB::statement("DROP DATABASE IF EXISTS `{$database}`");
    }

    private function demoDatabaseName(string $id): string
    {
        if (! in_array($id, self::IDS, true)) {
            throw new RuntimeException("Refusing to drop a database for [{$id}].");
        }

        $prefix = (string) config('tenancy.database.prefix');
        $suffix = (string) config('tenancy.database.suffix');
        $database = $prefix.$id.$suffix;

        // Same refusal as DeleteTenant. An empty prefix would match every name.
        if (! str_starts_with($prefix, 'wl_') || ! str_starts_with($database, $prefix)) {
            throw new RuntimeException("Refusing to drop database [{$database}].");
        }

        if (preg_match('/\Awl_[A-Za-z0-9_]+\z/', $database) !== 1) {
            throw new RuntimeException("Refusing to drop database [{$database}].");
        }

        return $database;
    }

    private function forgetBrandFiles(string $id): void
    {
        if (! in_array($id, self::IDS, true) || str_contains($id, '/') || str_contains($id, '\\') || str_contains($id, '..')) {
            return;
        }

        Storage::disk('branding')->deleteDirectory($id);
    }

    private function asset(string $name): UploadedFile
    {
        $path = database_path('seeders/assets/'.$name);

        if (! is_file($path)) {
            throw new RuntimeException("Missing demo asset [{$name}].");
        }

        return new UploadedFile($path, $name, 'image/png', UPLOAD_ERR_OK, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function acme(): array
    {
        return [
            'id' => 'acme',
            'name' => 'Acme',
            'domains' => [
                ['domain' => 'acme.platform.test', 'is_primary' => true],
                ['domain' => 'app.acme.test', 'is_primary' => false],
            ],
            'admin' => [
                'name' => 'Ada Okonkwo',
                'email' => 'admin@acme.test',
                'password' => 'password',
            ],
            'branding' => [
                'app_name' => 'AcmeCRM',
                'primary_color' => '#0D9488',
                'accent_color' => '#D97706',
                'support_email' => 'support@acme.test',
            ],
            'logo' => 'acme-logo.png',
            'favicon' => 'acme-favicon.png',
            'links' => [
                ['type' => 'sidebar', 'label' => 'Contacts', 'url' => '/contacts', 'icon' => 'users'],
                ['type' => 'sidebar', 'label' => 'Pipeline', 'url' => '/pipeline', 'icon' => 'bar-chart'],
                ['type' => 'sidebar', 'label' => 'Help', 'url' => 'https://help.acme.test', 'icon' => 'life-buoy'],
                ['type' => 'footer', 'label' => 'Privacy', 'url' => 'https://acme.test/privacy'],
                ['type' => 'footer', 'label' => 'Terms', 'url' => 'https://acme.test/terms'],
                ['type' => 'footer', 'label' => 'Support', 'url' => 'mailto:support@acme.test'],
            ],
            'users' => [
                ['name' => 'Ben Alvarez', 'email' => 'ben@acme.test'],
                ['name' => 'Chloe Berg', 'email' => 'chloe@acme.test'],
                ['name' => 'Diego Chen', 'email' => 'diego@acme.test'],
                ['name' => 'Elena Duarte', 'email' => 'elena@acme.test'],
                ['name' => 'Sam Rivera', 'email' => 'sam@shared.test'],
            ],
            'contacts' => [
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
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function globex(): array
    {
        return [
            'id' => 'globex',
            'name' => 'Globex',
            'domains' => [
                ['domain' => 'globex.platform.test', 'is_primary' => true],
                ['domain' => 'crm.globex.test', 'is_primary' => false],
            ],
            'admin' => [
                'name' => 'Omar Haddad',
                'email' => 'admin@globex.test',
                'password' => 'password',
            ],
            'branding' => [
                'app_name' => 'GlobexHub',
                'primary_color' => '#EA580C',
                'accent_color' => '#1E3A5F',
                'support_email' => 'support@globex.test',
            ],
            'logo' => 'globex-logo.png',
            'favicon' => 'globex-favicon.png',
            'links' => [
                ['type' => 'sidebar', 'label' => 'Directory', 'url' => '/directory', 'icon' => 'users'],
                ['type' => 'sidebar', 'label' => 'Deals', 'url' => '/deals', 'icon' => 'credit-card'],
                ['type' => 'sidebar', 'label' => 'Docs', 'url' => 'https://docs.globex.test', 'icon' => 'book-open'],
                ['type' => 'footer', 'label' => 'Privacy', 'url' => 'https://globex.test/privacy'],
                ['type' => 'footer', 'label' => 'Terms', 'url' => 'https://globex.test/terms'],
                ['type' => 'footer', 'label' => 'Support', 'url' => 'mailto:support@globex.test'],
            ],
            'users' => [
                ['name' => 'Priya Shah', 'email' => 'priya@globex.test'],
                ['name' => 'Quinn Adler', 'email' => 'quinn@globex.test'],
                ['name' => 'Rosa Kim', 'email' => 'rosa@globex.test'],
                ['name' => 'Theo Berg', 'email' => 'theo@globex.test'],
                ['name' => 'Sam Okonkwo', 'email' => 'sam@shared.test'],
            ],
            'contacts' => [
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
            ],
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
