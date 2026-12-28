<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_instances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connector_id')->constrained()->restrictOnDelete();
            $table->string('provider_instance_id');
            $table->string('name');
            $table->string('status')->default('unknown')->index();
            $table->string('phone_number')->nullable();
            $table->string('display_name')->nullable();
            $table->timestamp('last_status_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamp('webhook_registered_at')->nullable();
            $table->timestamp('next_send_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('throttled_until')->nullable();
            $table->timestamp('last_throttled_at')->nullable();
            $table->json('provider_metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['connector_id', 'provider_instance_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_instances');
    }
};
