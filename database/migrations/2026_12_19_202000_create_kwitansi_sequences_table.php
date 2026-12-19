<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kwitansi_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('table_name', 64);
            $table->string('branch_code_number', 32);
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->timestamp('updated_at')->nullable();

            $table->unique(['table_name', 'branch_code_number'], 'uniq_kwitansi_seq_table_branch');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kwitansi_sequences');
    }
};
