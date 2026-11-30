<?php

namespace Tests\Tenancy;

use App\Actions\Tenants\AddDomain;
use App\Actions\Tenants\RemoveDomain;
use App\Actions\Tenants\SetPrimaryDomain;
use App\Models\Domain;
use App\Rules\UniqueDomain;
use App\Rules\ValidTenantDomain;
use App\Support\ReservedNames;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;

class DomainRuleTest extends TenantTestCase
{
    public function test_domains_must_be_hostnames_with_a_free_platform_label(): void
    {
        $invalid = [
            'https://acme.com',
            'http://acme.platform.test',
            'acme.com/login',
            'acme.com:443',
            'acme .com',
            str_repeat('a', 64).'.com',
            str_repeat('a', 63).'.'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 63),
            '-acme.platform.test',
            'acme-.platform.test',
            'www.platform.test',
            'admin.platform.test',
            'api.platform.test',
            'app.platform.test',
            'mail.platform.test',
            'platform.platform.test',
            'WWW.Platform.Test',
            'platform.test',
        ];

        foreach ($invalid as $domain) {
            $this->assertTrue(
                $this->domainValidator($domain)->fails(),
                "Expected [{$domain}] to be rejected.",
            );
        }

        $valid = [
            'acme.platform.test',
            ' Acme.Example.COM ',
            'acme-corp.platform.test',
            'a.b.platform.test',
            'www.acme.example.com',
            'myplatform.test',
            'foo.platform.test.evil.com',
        ];

        foreach ($valid as $domain) {
            $validator = $this->domainValidator($domain);

            $this->assertFalse(
                $validator->fails(),
                "Expected [{$domain}] to be accepted: ".$validator->errors()->first('domain'),
            );
        }
    }

    public function test_platform_subdomains_use_the_shared_reserved_names(): void
    {
        $this->assertSame(ReservedNames::LIST, ValidTenantDomain::RESERVED_LABELS);

        foreach (ReservedNames::LIST as $label) {
            $this->assertTrue(
                $this->domainValidator($label.'.platform.test')->fails(),
                "Expected [{$label}.platform.test] to be reserved.",
            );
        }
    }

    public function test_a_domain_is_unique_across_tenants(): void
    {
        $this->createTenant('acme', 'acme.platform.test');
        $globex = $this->createTenant('globex', 'globex.platform.test');

        $validator = Validator::make(
            ['domain' => 'ACME.platform.test'],
            ['domain' => [new UniqueDomain]],
        );

        $this->assertTrue($validator->fails());

        try {
            app(AddDomain::class)($globex, 'acme.platform.test', false);
            $this->fail('A domain owned by another tenant should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame('The domain has already been taken.', $exception->errors()['domain'][0]);
        }
    }

    public function test_a_unique_constraint_race_is_a_validation_error(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');

        Domain::creating(function (Domain $domain) use ($tenant) {
            if (DB::table('domains')->where('domain', $domain->domain)->exists()) {
                return;
            }

            DB::table('domains')->insert([
                'domain' => $domain->domain,
                'tenant_id' => $tenant->getKey(),
                'is_primary' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        try {
            app(AddDomain::class)($tenant, 'extra.example.com', false);
            $this->fail('A duplicate insert should be a validation error.');
        } catch (ValidationException $exception) {
            $this->assertSame('The domain has already been taken.', $exception->errors()['domain'][0]);
        }
    }

    public function test_a_tenant_keeps_exactly_one_primary_domain(): void
    {
        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $second = app(AddDomain::class)($tenant, 'acme.example.com', false);
        $third = app(AddDomain::class)($tenant, 'www.acme.example.com', true);

        $this->assertTrue($third->is_primary);
        $this->assertSame(1, $tenant->domains()->where('is_primary', true)->count());
        $this->assertSame('www.acme.example.com', $tenant->fresh()->primaryDomain->domain);

        app(SetPrimaryDomain::class)($tenant, $second->fresh());

        $primaries = $tenant->domains()->where('is_primary', true)->get();

        $this->assertCount(1, $primaries);
        $this->assertTrue($primaries->first()->is($second));

        app(RemoveDomain::class)($tenant, $third->fresh());

        $this->assertNull(Domain::query()->find($third->getKey()));

        try {
            app(RemoveDomain::class)($tenant, $second->fresh());
            $this->fail('The primary domain should stay until another one is chosen.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Make another domain primary before removing this one.',
                $exception->errors()['domain'][0],
            );
        }

        $this->assertNotNull(Domain::query()->find($second->getKey()));

        app(SetPrimaryDomain::class)($tenant, $tenant->domains()->where('domain', 'acme.platform.test')->first());
        app(RemoveDomain::class)($tenant, $second->fresh());

        try {
            app(RemoveDomain::class)(
                $tenant,
                $tenant->domains()->where('domain', 'acme.platform.test')->first(),
            );
            $this->fail('The last domain should not be removable.');
        } catch (ValidationException $exception) {
            $this->assertSame('The last domain cannot be removed.', $exception->errors()['domain'][0]);
        }

        $this->assertSame(1, $tenant->domains()->count());
        $this->assertSame(1, $tenant->domains()->where('is_primary', true)->count());
    }

    private function domainValidator(string $domain): ValidatorInstance
    {
        return Validator::make(
            ['domain' => $domain],
            ['domain' => [new ValidTenantDomain]],
        );
    }
}
