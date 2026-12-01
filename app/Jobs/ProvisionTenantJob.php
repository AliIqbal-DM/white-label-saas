<?php

namespace App\Jobs;

use App\Actions\Branding\SaveBranding;
use App\Enums\TenantRole;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Stancl\Tenancy\Jobs\MigrateDatabase;
use Throwable;

/**
 * Creates the tenant database, migrates it, inserts the first admin, and
 * applies branding. The constructor takes the tenant id only, so the queue
 * payload never contains the password or its hash.
 */
class ProvisionTenantJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public int $timeout = 120;

    /**
     * Web requests for a provisioning tenant must not open its database.
     * This job sets the flag so its own steps still can. See
     * App\Tenancy\DatabaseTenancyBootstrapper.
     */
    public static bool $connecting = false;

    public function __construct(public string $tenantId)
    {
        // The default connection. Only the queue name is different, so a
        // worker can listen for provisioning ahead of other jobs.
        $this->onQueue('provisioning');
    }

    public function handle(): void
    {
        self::$connecting = true;

        try {
            $tenant = Tenant::query()->find($this->tenantId);

            if (! $tenant instanceof Tenant || $tenant->isActive()) {
                return;
            }

            $this->createDatabase($tenant);
            $this->migrate($tenant);
            $this->createAdmin($tenant);
            $this->applyBranding($tenant);
            $this->finish($tenant);
        } finally {
            self::$connecting = false;

            // Tenant::run() does not end tenancy when the callback throws.
            if (tenancy()->initialized) {
                tenancy()->end();
            }
        }
    }

    /**
     * Runs after the last try. The step name was saved before that step started.
     */
    public function failed(Throwable $exception): void
    {
        report($exception);

        try {
            $tenant = Tenant::query()->find($this->tenantId);

            if (! $tenant instanceof Tenant) {
                return;
            }

            $step = is_string($tenant->provisioning_step) && $tenant->provisioning_step !== ''
                ? $tenant->provisioning_step
                : 'provisioning';

            $tenant->forceFill([
                'status' => TenantStatus::Failed,
                'provisioning_error' => mb_substr($step.': '.$exception->getMessage(), 0, 500),
            ])->save();
        } finally {
            if (tenancy()->initialized) {
                tenancy()->end();
            }
        }
    }

    /**
     * Safe to run twice: the database is created only when it is missing.
     * CreateDatabase is not used here, because ensureTenantCanBeCreated
     * throws when the database already exists.
     */
    private function createDatabase(Tenant $tenant): void
    {
        $this->mark($tenant, 'database');

        $manager = $tenant->database()->manager();
        $name = $tenant->database()->getName();

        if ($manager->databaseExists($name)) {
            return;
        }

        $manager->createDatabase($tenant);
    }

    /**
     * Safe to run twice: tenants:migrate skips migrations that already ran.
     * MigrateDatabase does not pass --force. The command copies
     * tenancy.migration_parameters, which already sets --force.
     */
    private function migrate(Tenant $tenant): void
    {
        $this->mark($tenant, 'migrations');

        (new MigrateDatabase($tenant))->handle();
    }

    /**
     * Safe to run twice: an admin with this email is left as they are.
     */
    private function createAdmin(Tenant $tenant): void
    {
        $this->mark($tenant, 'admin');

        $provisioning = $tenant->provisioning;

        if (! is_array($provisioning)) {
            throw new RuntimeException('Provisioning data is missing.');
        }

        $name = (string) ($provisioning['admin_name'] ?? '');
        $email = (string) ($provisioning['admin_email'] ?? '');
        $password = (string) ($provisioning['admin_password'] ?? '');

        $tenant->run(function () use ($name, $email, $password) {
            if (User::query()->where('email', $email)->exists()) {
                return;
            }

            $user = new User;
            $user->name = $name;
            $user->email = $email;
            // Laravel 11's hashed cast calls Hash::isHashed(). A bcrypt
            // hash whose rounds match the app is stored unchanged, so this
            // assignment does not hash the stored hash again.
            $user->password = $password;
            $user->role = TenantRole::Admin;
            $user->save();
        });
    }

    /**
     * Safe to run twice: SaveBranding uses updateOrCreate on the tenant id.
     */
    private function applyBranding(Tenant $tenant): void
    {
        $this->mark($tenant, 'branding');

        $tenant->refresh();
        $branding = $tenant->provisioning['branding'] ?? null;

        if (! is_array($branding)) {
            return;
        }

        app(SaveBranding::class)($tenant, $branding);
    }

    private function finish(Tenant $tenant): void
    {
        $tenant->refresh();
        $tenant->status = TenantStatus::Active;
        $tenant->provisioned_at = now();
        $tenant->provisioning_step = null;
        $tenant->provisioning_error = null;
        unset($tenant->provisioning);
        $tenant->save();
    }

    private function mark(Tenant $tenant, string $step): void
    {
        $tenant->forceFill([
            'provisioning_step' => $step,
        ])->save();
    }
}
