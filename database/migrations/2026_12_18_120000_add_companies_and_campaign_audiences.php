<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('company_user', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_default')->default(false);
            $table->primary(['company_id', 'user_id']);
        });

        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Default Company', 'slug' => 'default-company', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users')->orderBy('id')->each(fn ($user) => DB::table('company_user')->insert([
            'company_id' => $companyId, 'user_id' => $user->id, 'is_default' => true,
        ]));

        foreach (['connectors', 'contact_pools', 'message_templates', 'campaigns'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->foreignId('company_id')->nullable()->after('id')->constrained()->restrictOnDelete();
                $table->index(['company_id', $name === 'campaigns' ? 'status' : 'created_at']);
            });
            DB::table($name)->update(['company_id' => $companyId]);
        }

        Schema::table('campaigns', function (Blueprint $table) {
            $table->string('audience_mode', 20)->default('pool')->after('contact_pool_id');
        });
        Schema::create('campaign_selected_contacts', function (Blueprint $table) {
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->primary(['campaign_id', 'contact_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_selected_contacts');
        Schema::table('campaigns', fn (Blueprint $table) => $table->dropColumn('audience_mode'));
        foreach (['campaigns', 'message_templates', 'contact_pools', 'connectors'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
        }
        Schema::dropIfExists('company_user');
        Schema::dropIfExists('companies');
    }
};
