<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->boolean('is_primary')->default(false);
        });

        // The unique index on domains.domain already exists and stays in place.
        // The first domain created for a tenant becomes its primary domain.
        $tenantIds = DB::table('domains')->distinct()->pluck('tenant_id');

        foreach ($tenantIds as $tenantId) {
            $domainId = DB::table('domains')
                ->where('tenant_id', $tenantId)
                ->orderBy('id')
                ->value('id');

            if ($domainId === null) {
                continue;
            }

            DB::table('domains')->where('id', $domainId)->update([
                'is_primary' => true,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropColumn('is_primary');
        });
    }
};
