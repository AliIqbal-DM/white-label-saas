<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sidebar and footer links live in the central database, beside branding.
     */
    public function up(): void
    {
        Schema::create('tenant_links', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('type');
            $table->string('label', 40);
            $table->string('url', 2048);
            $table->string('icon', 40)->nullable();
            $table->unsignedInteger('sort_order');
            $table->timestamps();

            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
            $table->index(['tenant_id', 'type', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_links');
    }
};
