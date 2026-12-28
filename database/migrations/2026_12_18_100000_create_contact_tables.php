<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_pools', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('contact_custom_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_pool_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('label', 100);
            $table->timestamps();
            $table->unique(['contact_pool_id', 'key']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_pool_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->string('phone', 20);
            $table->string('email')->nullable();
            $table->string('city')->nullable();
            $table->string('company')->nullable();
            $table->string('category')->nullable();
            $table->string('reference')->nullable();
            $table->json('custom_fields')->nullable();
            $table->string('consent_status', 20)->default('unknown');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['contact_pool_id', 'phone']);
            $table->index('phone');
            $table->index(['contact_pool_id', 'consent_status']);
        });

        Schema::create('contact_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->string('source')->nullable();
            $table->timestamp('consented_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contact_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();
            $table->string('reason')->nullable();
            $table->string('source', 40)->default('manual');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('contact_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_pool_id')->constrained()->cascadeOnDelete();
            $table->string('original_name');
            $table->string('path');
            $table->string('extension', 10);
            $table->json('headers');
            $table->json('mapping')->nullable();
            $table->json('options')->nullable();
            $table->string('status', 20)->default('uploaded')->index();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->unsignedInteger('consented_rows')->default(0);
            $table->string('error_message', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('contact_import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('type', 30);
            $table->string('message');
            $table->json('row_data');
            $table->timestamp('created_at')->nullable();
            $table->unique(['contact_import_id', 'row_number']);
        });
    }

    public function down(): void
    {
        foreach (['contact_import_errors', 'contact_imports', 'contact_suppressions', 'contact_consents', 'contacts', 'contact_custom_fields', 'contact_pools'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
