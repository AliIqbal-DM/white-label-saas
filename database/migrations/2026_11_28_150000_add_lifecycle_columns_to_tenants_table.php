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
        Schema::table('tenants', function (Blueprint $table) {
            // Default lets MySQL and SQLite add the column onto existing rows.
            // MySQL drops that default below, after the backfill.
            $table->string('name')->default('');
            $table->string('status')->default('active');
            $table->timestamp('suspended_at')->nullable();
        });

        // Rows created before this column existed have no display name.
        DB::table('tenants')->where('name', '')->update([
            'name' => DB::raw('id'),
        ]);

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `tenants` ALTER `name` DROP DEFAULT');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['name', 'status', 'suspended_at']);
        });
    }
};
