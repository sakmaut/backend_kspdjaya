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
        Schema::create('ms_rate_schemes', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('ms_rate_range_id')
                ->constrained('ms_rate_ranges')
                ->cascadeOnDelete();

            $table->integer('tenor');
            $table->decimal('bunga', 6, 2)->nullable();

            $table->boolean('is_active')->default(true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ms_rate_schemes');
    }
};
