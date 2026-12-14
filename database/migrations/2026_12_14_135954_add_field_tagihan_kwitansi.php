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
        Schema::create('kwitansi', function (Blueprint $table) {
            $table->decimal('TAGIH_POKOK', 6, 6)->default(0)->after('DISKON_PENALTY_PELUNASAN');
            $table->decimal('TAGIH_BUNGA', 6, 6)->nullable(0)->after('TAGIH_POKOK');
            $table->decimal('TAGIH_DENDA', 6, 6)->nullable(0)->after('TAGIH_BUNGA');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
