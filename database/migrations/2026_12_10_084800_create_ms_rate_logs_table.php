<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ms_rate_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('table_name', 64)->index();
            $table->string('record_id', 36)->index();
            $table->string('action', 16);
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('changed_by', 64)->nullable();
            $table->timestamp('changed_at')->useCurrent();

            $table->index(['table_name', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ms_rate_logs');
    }
};
