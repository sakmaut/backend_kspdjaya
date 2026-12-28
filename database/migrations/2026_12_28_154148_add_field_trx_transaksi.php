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
        Schema::table('trx_transaksi', function (Blueprint $table) {
            $table->string('no_kontrak', 50)->nullable()->after('no_transaksi')->index();
            $table->string('nama_customer', 150)->nullable()->after('no_kontrak');
            $table->string('tipe_angsuran', 50)->nullable()->after('nama_customer');
            $table->string('ket_dana', 100)->nullable()->after('tipe_angsuran');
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
