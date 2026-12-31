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
        Schema::table('kwitansi', function (Blueprint $table) {
            $table->decimal('TAGIH_POKOK', 18, 2)->default(0)->after('DISKON_PINALTY_PELUNASAN');
            $table->decimal('TAGIH_BUNGA', 18, 2)->default(0)->after('TAGIH_POKOK');
            $table->decimal('TAGIH_DENDA', 18, 2)->default(0)->after('TAGIH_BUNGA');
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
