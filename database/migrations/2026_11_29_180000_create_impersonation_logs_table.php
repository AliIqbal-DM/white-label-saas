<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Audit rows live in the central database. tenant_id is indexed and has
     * no foreign key, so deleting a tenant does not delete the history.
     */
    public function up(): void
    {
        Schema::create('impersonation_logs', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->index();
            $table->string('tenant_name');
            $table->string('context');
            $table->string('impersonator_type');
            $table->unsignedBigInteger('impersonator_id');
            $table->string('impersonator_name');
            $table->string('impersonator_email');
            $table->string('target_user_id');
            $table->string('target_name');
            $table->string('target_email');
            $table->string('target_role');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('ended_reason')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->index(['tenant_id', 'started_at']);
            $table->index(['impersonator_type', 'impersonator_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('impersonation_logs');
    }
};
