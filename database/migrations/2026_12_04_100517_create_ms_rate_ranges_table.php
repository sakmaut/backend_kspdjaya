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
        Schema::create('ms_rate_ranges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kategori', 50);
            $table->string('label_rentang', 50);
            $table->decimal('min_nominal', 15, 2);
            $table->decimal('max_nominal', 15, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->string('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ms_rate_ranges');
    }
};
