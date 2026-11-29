<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * These tables live in the tenant database. `php artisan tenants:migrate`
     * applies this file to tenants that already exist.
     */
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            // RESTRICT: DeleteUser moves the rows to the acting admin first.
            // A user row cannot disappear while it still owns contacts.
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('email', 255)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('company', 120)->nullable();
            $table->boolean('is_shared')->default(false);
            $table->timestamps();

            $table->index('owner_id');
            $table->index('name');
            $table->index('email');
            // Null emails are distinct in this unique index, so they may repeat.
            $table->unique(['owner_id', 'email']);
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            // unicode_ci makes the unique index ignore case.
            $table->string('name', 30)->collation('utf8mb4_unicode_ci')->unique();
        });

        Schema::create('contact_tag', function (Blueprint $table) {
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->unique(['contact_id', 'tag_id']);
        });

        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            // The text stays. The author becomes null when that user is deleted.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('contact_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('original_filename');
            $table->string('stored_path')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('contact_import_skips', function (Blueprint $table) {
            $table->id();
            // The foreign key index covers contact_import_id.
            $table->foreignId('contact_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->text('reason');
            $table->json('values');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contact_import_skips');
        Schema::dropIfExists('contact_imports');
        Schema::dropIfExists('notes');
        Schema::dropIfExists('contact_tag');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('contacts');
    }
};
