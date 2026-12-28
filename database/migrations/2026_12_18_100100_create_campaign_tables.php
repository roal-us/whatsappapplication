<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('category', 60)->nullable();
            $table->text('body');
            $table->string('media_url', 2048)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('type', 20)->default('marketing');
            $table->string('status', 20)->default('draft');
            $table->foreignId('connector_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('whatsapp_instance_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('contact_pool_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('message_template_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('body_snapshot')->nullable();
            $table->string('media_url_snapshot', 2048)->nullable();
            $table->json('variables')->nullable();
            $table->json('sending_options')->nullable();
            $table->boolean('exclude_missing')->default(false);
            $table->string('status_reason', 500)->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('prepared_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('campaign_user', function (Blueprint $table) {
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['campaign_id', 'user_id']);
        });

        Schema::create('campaign_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 20);
            $table->string('name')->nullable();
            $table->boolean('is_eligible');
            $table->string('exclusion_reason', 40)->nullable();
            $table->string('exclusion_detail')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['campaign_id', 'phone']);
            $table->index(['campaign_id', 'is_eligible', 'exclusion_reason']);
        });

        Schema::create('campaign_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->foreignId('campaign_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('connector_id')->constrained()->restrictOnDelete();
            $table->foreignId('whatsapp_instance_id')->constrained()->restrictOnDelete();
            $table->string('recipient_number', 20);
            $table->string('recipient_name')->nullable();
            $table->text('rendered_message');
            $table->string('media_url', 2048)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('provider_message_id')->nullable();
            $table->string('provider_message_key', 120)->nullable()->index();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('provider_status', 40)->nullable();
            $table->string('error_code', 40)->nullable();
            $table->string('error_message', 1000)->nullable();
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->unsignedSmallInteger('check_count')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'recipient_number']);
            $table->index(['campaign_id', 'status', 'next_attempt_at']);
            $table->index(['status', 'updated_at']);
            $table->index('accepted_at');
        });

        Schema::create('campaign_statistics', function (Blueprint $table) {
            $table->foreignId('campaign_id')->primary()->constrained()->cascadeOnDelete();
            foreach (['total', 'eligible', 'excluded', 'pending', 'queued', 'processing', 'accepted', 'sent', 'delivered', 'read', 'failed', 'rejected', 'cancelled', 'uncertain'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['campaign_statistics', 'campaign_messages', 'campaign_contacts', 'campaign_user', 'campaigns', 'message_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
