<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only history on the central database. tenant_id is indexed and
     * has no foreign key, so deleting a tenant does not delete the history.
     */
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->string('action');
            $table->string('actor_type');
            $table->string('actor_id');
            $table->string('actor_name');
            $table->string('actor_email');
            $table->string('tenant_id')->index();
            $table->string('tenant_name');
            $table->string('subject')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
