<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('trx_transaksi', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('branch_id')->nullable(false);
            $table->string('no_transaksi')->unique();
            $table->string('type',25)->nullable();
            $table->decimal('value', 15, 2)->default(0);
            $table->string('descr')->nullable();
            $table->string('created_by')->nullable(false);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_transaksi');
    }
};
