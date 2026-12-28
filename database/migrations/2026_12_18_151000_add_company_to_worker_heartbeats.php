<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worker_heartbeats', fn (Blueprint $table) => $table->foreignId('company_id')->nullable()->after('worker')->constrained()->nullOnDelete()->index());
    }

    public function down(): void
    {
        Schema::table('worker_heartbeats', fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
    }
};
