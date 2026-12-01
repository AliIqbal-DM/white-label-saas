<?php

namespace Tests\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TenantSchemaTest extends TenantTestCase
{
    public function test_lifecycle_columns_keep_the_domain_constraints(): void
    {
        $this->assertTrue(Schema::hasColumns('tenants', [
            'name',
            'status',
            'suspended_at',
            'provisioning_step',
            'provisioning_error',
            'provisioned_at',
        ]));
        $this->assertTrue(Schema::hasColumn('domains', 'is_primary'));

        $index = collect(DB::select('show index from domains'))->first(function ($row) {
            $index = array_change_key_case((array) $row, CASE_LOWER);

            return ($index['column_name'] ?? null) === 'domain'
                && (int) ($index['non_unique'] ?? 1) === 0;
        });

        $this->assertNotNull($index);

        $rule = DB::selectOne(
            'select DELETE_RULE as delete_rule
             from information_schema.REFERENTIAL_CONSTRAINTS
             where CONSTRAINT_SCHEMA = database()
               and TABLE_NAME = ?
               and REFERENCED_TABLE_NAME = ?',
            ['domains', 'tenants'],
        );

        $this->assertNotNull($rule);
        $this->assertSame('CASCADE', $rule->delete_rule);
    }
}
