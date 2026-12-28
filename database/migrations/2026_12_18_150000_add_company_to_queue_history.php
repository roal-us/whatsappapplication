<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('queue_job_histories', function (Blueprint $table): void {
            $table->foreignId('company_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->index(['company_id', 'status', 'finished_at']);
        });
    }

    public function down(): void
    {
        Schema::table('queue_job_histories', fn (Blueprint $table) => $table->dropConstrainedForeignId('company_id'));
    }
};
