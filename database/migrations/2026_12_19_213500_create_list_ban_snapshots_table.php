<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('list_ban_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('periode', 6)->index();
            $table->string('branch_id', 64)->index();
            $table->string('no_kontrak', 64)->index();
            $table->integer('arr_count')->default(0)->index();
            $table->string('cycle_awal', 16)->default('')->index();
            $table->string('branch_name', 120)->default('');
            $table->timestamp('credit_created_at')->nullable();
            $table->longText('payload');
            $table->timestamps();

            $table->unique(['periode', 'no_kontrak'], 'uniq_listban_periode_kontrak');
            $table->index(['periode', 'branch_id', 'arr_count'], 'idx_listban_filter');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('list_ban_snapshots');
    }
};
