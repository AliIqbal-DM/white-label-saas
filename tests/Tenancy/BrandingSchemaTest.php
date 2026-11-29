<?php

namespace Tests\Tenancy;

use App\Enums\LinkType;
use App\Models\TenantBranding;
use App\Models\TenantLink;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BrandingSchemaTest extends TenantTestCase
{
    public function test_branding_and_links_live_on_the_central_database(): void
    {
        $this->assertTrue(Schema::hasColumns('tenant_brandings', [
            'id',
            'tenant_id',
            'app_name',
            'logo_path',
            'favicon_path',
            'primary_color',
            'accent_color',
            'support_email',
            'created_at',
            'updated_at',
        ]));
        $this->assertTrue(Schema::hasColumns('tenant_links', [
            'id',
            'tenant_id',
            'type',
            'label',
            'url',
            'icon',
            'sort_order',
            'created_at',
            'updated_at',
        ]));

        $branding = $this->foreignKey('tenant_brandings');
        $links = $this->foreignKey('tenant_links');

        $this->assertSame('CASCADE', $branding->delete_rule);
        $this->assertSame('CASCADE', $branding->update_rule);
        $this->assertSame('CASCADE', $links->delete_rule);
        $this->assertSame('CASCADE', $links->update_rule);
        $this->assertNotNull($this->uniqueColumn('tenant_brandings', 'tenant_id'));
        $this->assertNotNull($this->indexColumns('tenant_links', ['tenant_id', 'type', 'sort_order']));

        $tenant = $this->createTenant('acme', 'acme.platform.test');
        $tenant->update(['name' => 'Acme']);

        $tenant->branding()->create([
            'app_name' => 'Acme Desk',
            'primary_color' => '#4F46E5',
            'accent_color' => '#F59E0B',
            'support_email' => 'help@acme.test',
        ]);
        $tenant->links()->create([
            'type' => LinkType::Sidebar,
            'label' => 'Guide',
            'url' => 'https://acme.test/guide',
            'icon' => 'book-open',
            'sort_order' => 2,
        ]);
        $tenant->links()->create([
            'type' => LinkType::Footer,
            'label' => 'Privacy',
            'url' => '/privacy',
            'icon' => null,
            'sort_order' => 1,
        ]);
        $tenant->links()->create([
            'type' => LinkType::Sidebar,
            'label' => 'Home',
            'url' => '/',
            'icon' => 'home',
            'sort_order' => 1,
        ]);

        $this->assertSame('Acme Desk', $tenant->branding->app_name);
        $this->assertSame(['Home', 'Guide'], $tenant->sidebarLinks->pluck('label')->all());
        $this->assertSame(['Privacy'], $tenant->footerLinks->pluck('label')->all());

        $second = new TenantBranding([
            'tenant_id' => $tenant->id,
            'app_name' => 'Other',
            'primary_color' => '#000000',
            'accent_color' => '#FFFFFF',
        ]);

        try {
            $second->save();
            $this->fail('A tenant can only have one branding row.');
        } catch (QueryException) {
            $this->assertSame(1, TenantBranding::query()->count());
        }

        $tenant->delete();

        $this->assertSame(0, TenantBranding::query()->count());
        $this->assertSame(0, TenantLink::query()->count());
    }

    private function foreignKey(string $table): object
    {
        $rule = DB::selectOne(
            'select DELETE_RULE as delete_rule, UPDATE_RULE as update_rule
             from information_schema.REFERENTIAL_CONSTRAINTS
             where CONSTRAINT_SCHEMA = database()
               and TABLE_NAME = ?
               and REFERENCED_TABLE_NAME = ?',
            [$table, 'tenants'],
        );

        $this->assertNotNull($rule);

        return $rule;
    }

    private function uniqueColumn(string $table, string $column): ?object
    {
        return collect(DB::select('show index from `'.$table.'`'))->first(function ($row) use ($column) {
            $index = array_change_key_case((array) $row, CASE_LOWER);

            return ($index['column_name'] ?? null) === $column
                && (int) ($index['non_unique'] ?? 1) === 0;
        });
    }

    /**
     * @param  list<string>  $columns
     */
    private function indexColumns(string $table, array $columns): ?object
    {
        $rows = collect(DB::select('show index from `'.$table.'`'))
            ->map(fn ($row) => array_change_key_case((array) $row, CASE_LOWER))
            ->groupBy('key_name');

        return $rows->first(function ($index) use ($columns) {
            return $index->sortBy('seq_in_index')->pluck('column_name')->values()->all() === $columns;
        });
    }
}
