<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One readable copy of the first admin password, on the central database.
     * Deleting the tenant removes the copy. The password column holds
     * ciphertext, not the plain password.
     */
    public function up(): void
    {
        Schema::create('tenant_admin_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->unique();
            $table->string('user_id')->nullable();
            $table->string('email');
            $table->text('password');
            $table->timestamps();

            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_admin_credentials');
    }
};
