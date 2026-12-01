<?php

namespace Tests\Tenancy;

use App\Rules\ValidTenantId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;
use RuntimeException;

class ValidTenantIdTest extends TenantTestCase
{
    protected function tearDown(): void
    {
        if (isset($this->app)) {
            $this->dropTestDatabase('wl_test_leftover');
        }

        parent::tearDown();
    }

    public function test_it_accepts_lowercase_letters_numbers_and_single_dashes(): void
    {
        foreach (['acme', 'acme-corp-2', str_repeat('a', 50)] as $id) {
            $validator = $this->validator($id);

            $this->assertFalse(
                $validator->fails(),
                "Expected [{$id}] to be accepted: ".$validator->errors()->first('id'),
            );
        }
    }

    public function test_it_rejects_uppercase_underscores_and_broken_dashes(): void
    {
        foreach (['Acme', 'acme_corp', '-acme', 'acme-', 'acme--corp'] as $id) {
            $validator = $this->validator($id);

            $this->assertTrue($validator->fails(), "Expected [{$id}] to be rejected.");
            $this->assertSame(
                'The tenant ID may only contain lowercase letters, numbers, and single dashes.',
                $validator->errors()->first('id'),
            );
        }
    }

    public function test_it_rejects_a_reserved_name(): void
    {
        $validator = $this->validator('admin');

        $this->assertTrue($validator->fails());
        $this->assertSame('The tenant ID is reserved.', $validator->errors()->first('id'));
    }

    public function test_it_rejects_an_id_longer_than_50_characters(): void
    {
        $validator = $this->validator(str_repeat('a', 51));

        $this->assertTrue($validator->fails());
        $this->assertSame(
            'The tenant ID must be 50 characters or fewer.',
            $validator->errors()->first('id'),
        );
    }

    public function test_it_rejects_an_id_that_already_exists(): void
    {
        $this->createTenant('acme', 'acme.platform.test');

        $validator = $this->validator('acme');

        $this->assertTrue($validator->fails());
        $this->assertSame('A tenant with this ID already exists.', $validator->errors()->first('id'));
    }

    public function test_it_rejects_an_id_whose_database_already_exists(): void
    {
        $this->dropTestDatabase('wl_test_leftover');
        DB::statement('CREATE DATABASE `wl_test_leftover`');

        $validator = $this->validator('leftover');

        $this->assertTrue($validator->fails());
        $this->assertSame('A database for this ID already exists.', $validator->errors()->first('id'));
    }

    private function dropTestDatabase(string $database): void
    {
        if (! str_starts_with($database, 'wl_test_')) {
            throw new RuntimeException("Refusing to drop [{$database}].");
        }

        DB::statement("DROP DATABASE IF EXISTS `{$database}`");
    }

    private function validator(mixed $id): ValidatorInstance
    {
        return Validator::make(
            ['id' => $id],
            ['id' => [new ValidTenantId]],
            [],
            ['id' => 'tenant ID'],
        );
    }
}
