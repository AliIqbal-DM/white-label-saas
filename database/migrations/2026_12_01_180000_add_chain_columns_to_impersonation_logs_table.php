<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The real actor is the central admin or tenant admin who started the
     * chain. A second hop points at the first hop and records depth 2.
     * Existing rows are one hop, so they are backfilled from the impersonator.
     */
    public function up(): void
    {
        Schema::table('impersonation_logs', function (Blueprint $table) {
            $table->string('real_actor_type')->nullable();
            $table->unsignedBigInteger('real_actor_id')->nullable();
            $table->string('real_actor_name')->nullable();
            $table->string('real_actor_email')->nullable();
            $table->unsignedTinyInteger('depth')->default(1);
            $table->unsignedBigInteger('parent_log_id')->nullable()->index();
        });

        // SQLite cannot add a foreign key with ALTER TABLE. MySQL can,
        // and that is the database this table lives on.
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('impersonation_logs', function (Blueprint $table) {
                $table->foreign('parent_log_id')->references('id')->on('impersonation_logs');
            });
        }

        DB::table('impersonation_logs')->update([
            'real_actor_type' => DB::raw('impersonator_type'),
            'real_actor_id' => DB::raw('impersonator_id'),
            'real_actor_name' => DB::raw('impersonator_name'),
            'real_actor_email' => DB::raw('impersonator_email'),
        ]);
    }

    public function down(): void
    {
        Schema::table('impersonation_logs', function (Blueprint $table) {
            if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                $table->dropForeign(['parent_log_id']);
            }

            $table->dropColumn([
                'real_actor_type',
                'real_actor_id',
                'real_actor_name',
                'real_actor_email',
                'parent_log_id',
                'depth',
            ]);
        });
    }
};
