<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['whatsapp_instances', 'contacts', 'contact_imports', 'contact_suppressions'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('company_id')->nullable()->after('id')->constrained()->restrictOnDelete());
        }

        DB::table('whatsapp_instances')->update(['company_id' => DB::raw('(SELECT company_id FROM connectors WHERE connectors.id = whatsapp_instances.connector_id)')]);
        DB::table('contacts')->update(['company_id' => DB::raw('(SELECT company_id FROM contact_pools WHERE contact_pools.id = contacts.contact_pool_id)')]);
        DB::table('contact_imports')->update(['company_id' => DB::raw('(SELECT company_id FROM contact_pools WHERE contact_pools.id = contact_imports.contact_pool_id)')]);
        DB::table('contact_suppressions')->update(['company_id' => DB::raw('(SELECT company_id FROM company_user WHERE company_user.user_id = contact_suppressions.created_by ORDER BY is_default DESC LIMIT 1)')]);
        DB::table('contact_suppressions')->whereNull('company_id')->update(['company_id' => DB::raw('(SELECT MIN(id) FROM companies)')]);

        Schema::table('contact_suppressions', function (Blueprint $table): void {
            $table->dropUnique(['phone']);
            $table->unique(['company_id', 'phone']);
            $table->index(['company_id', 'created_at']);
        });
        Schema::table('contact_pools', fn (Blueprint $table) => $table->unique(['company_id', 'name']));
        Schema::table('connectors', function (Blueprint $table): void {
            $table->unique(['company_id', 'name']);
            $table->index(['company_id', 'is_active']);
        });
        Schema::table('whatsapp_instances', function (Blueprint $table): void {
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'next_send_at']);
        });
        Schema::table('contacts', function (Blueprint $table): void {
            $table->index(['company_id', 'phone']);
            $table->index(['company_id', 'contact_pool_id', 'created_at']);
        });
        Schema::table('contact_imports', fn (Blueprint $table) => $table->index(['company_id', 'status', 'created_at']));
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->index(['company_id', 'status', 'scheduled_at']);
            $table->index(['company_id', 'created_by', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropIndex(['company_id', 'status', 'scheduled_at']);
            $table->dropIndex(['company_id', 'created_by', 'created_at']);
        });
        Schema::table('contact_imports', fn (Blueprint $table) => $table->dropIndex(['company_id', 'status', 'created_at']));
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropIndex(['company_id', 'phone']);
            $table->dropIndex(['company_id', 'contact_pool_id', 'created_at']);
        });
        Schema::table('whatsapp_instances', function (Blueprint $table): void {
            $table->dropIndex(['company_id', 'status']);
            $table->dropIndex(['company_id', 'next_send_at']);
        });
        Schema::table('connectors', function (Blueprint $table): void {
            $table->dropUnique(['company_id', 'name']);
            $table->dropIndex(['company_id', 'is_active']);
        });
        Schema::table('contact_pools', fn (Blueprint $table) => $table->dropUnique(['company_id', 'name']));
        Schema::table('contact_suppressions', function (Blueprint $table): void {
            $table->dropUnique(['company_id', 'phone']);
            $table->dropIndex(['company_id', 'created_at']);
            $table->unique('phone');
        });
        foreach (['contact_suppressions', 'contact_imports', 'contacts', 'whatsapp_instances'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
        }
    }
};
