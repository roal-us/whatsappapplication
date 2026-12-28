<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->string('action', 60)->index();
            $table->string('module', 40)->index();
            $table->string('subject_id', 40)->nullable();
            $table->string('description');
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_instance_id')->constrained()->cascadeOnDelete();
            $table->string('event', 60)->index();
            $table->char('dedupe_key', 64)->unique();
            $table->json('payload');
            $table->string('status', 20)->default('pending')->index();
            $table->string('result')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('api_request_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connector_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_instance_id')->nullable();
            $table->foreignId('campaign_message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 10);
            $table->string('endpoint');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('outcome', 40);
            $table->string('message', 500)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('provider_status_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_instance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campaign_message_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('result', 60);
            $table->string('detail', 500)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('alert_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint')->unique();
            $table->string('type', 40);
            $table->boolean('is_open')->default(true);
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('last_notified_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('worker_heartbeats', function (Blueprint $table) {
            $table->string('worker')->primary();
            $table->string('current_job')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
        });

        Schema::create('queue_job_histories', function (Blueprint $table) {
            $table->id();
            $table->string('job');
            $table->string('queue', 60);
            $table->string('status', 20);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('worker')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('finished_at')->nullable()->index();
            $table->index(['status', 'finished_at']);
        });
    }

    public function down(): void
    {
        foreach (['queue_job_histories', 'worker_heartbeats', 'alert_incidents', 'notifications', 'provider_status_checks', 'api_request_logs', 'webhook_events', 'activity_logs', 'system_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
