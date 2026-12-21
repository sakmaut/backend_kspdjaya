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
        Schema::create('trx_saldo', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('branch_id')->nullable(false);
            $table->string('branch_name')->nullable(false);
            $table->decimal('balance', 15, 2)->default(0);
            $table->string('updated_by')->nullable();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trx_saldo');
    }
};
