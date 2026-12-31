<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_state_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('no_invoice', 64)->index();
            $table->string('loan_number', 64)->index();
            $table->string('payment_type', 32);
            $table->longText('before_state');
            $table->string('status', 20)->default('APPLIED')->index();
            $table->string('created_by', 64)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('reverted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_state_logs');
    }
};
