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
        Schema::create('ms_rate_scheme_fees', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('ms_rate_scheme_id')
                ->constrained('ms_rate_schemes')
                ->cascadeOnDelete();

            $table->foreignUuid('fee_component_id')
                ->constrained('ms_fee_components')
                ->cascadeOnDelete();

            $table->decimal('nominal', 15, 2)->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ms_rate_scheme_fees');
    }
};
