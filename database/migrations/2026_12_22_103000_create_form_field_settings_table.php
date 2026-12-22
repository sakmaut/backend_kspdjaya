<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('form_field_settings')) {
            Schema::create('form_field_settings', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('category', 32)->index(); // orders | jaminan | penjamin
                $table->string('field_key', 64);
                $table->string('field_label', 120);
                $table->boolean('is_required')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('updated_by', 64)->nullable();
                $table->timestamps();

                $table->unique(['category', 'field_key']);
            });
        }

        $now = Carbon::now('Asia/Jakarta');

        $defaults = [
            // Orders
            ['category' => 'orders', 'field_key' => 'order_number', 'field_label' => 'Nomor Order', 'is_required' => true, 'sort_order' => 1],
            ['category' => 'orders', 'field_key' => 'order_date', 'field_label' => 'Tanggal Order', 'is_required' => true, 'sort_order' => 2],
            ['category' => 'orders', 'field_key' => 'branch_id', 'field_label' => 'Cabang', 'is_required' => true, 'sort_order' => 3],
            ['category' => 'orders', 'field_key' => 'customer_name', 'field_label' => 'Nama Debitur', 'is_required' => true, 'sort_order' => 4],
            ['category' => 'orders', 'field_key' => 'customer_nik', 'field_label' => 'NIK Debitur', 'is_required' => true, 'sort_order' => 5],
            ['category' => 'orders', 'field_key' => 'customer_phone', 'field_label' => 'No. HP Debitur', 'is_required' => false, 'sort_order' => 6],
            ['category' => 'orders', 'field_key' => 'customer_address', 'field_label' => 'Alamat Debitur', 'is_required' => false, 'sort_order' => 7],
            ['category' => 'orders', 'field_key' => 'installment_type', 'field_label' => 'Tipe Angsuran', 'is_required' => true, 'sort_order' => 8],
            ['category' => 'orders', 'field_key' => 'submission_value', 'field_label' => 'Nominal Pengajuan', 'is_required' => true, 'sort_order' => 9],
            ['category' => 'orders', 'field_key' => 'tenor', 'field_label' => 'Tenor (Bulan)', 'is_required' => true, 'sort_order' => 10],
            ['category' => 'orders', 'field_key' => 'installment', 'field_label' => 'Angsuran', 'is_required' => false, 'sort_order' => 11],
            ['category' => 'orders', 'field_key' => 'survey_note', 'field_label' => 'Catatan Order', 'is_required' => false, 'sort_order' => 12],

            // Jaminan
            ['category' => 'jaminan', 'field_key' => 'jenis_jaminan', 'field_label' => 'Jenis Jaminan', 'is_required' => true, 'sort_order' => 1],
            ['category' => 'jaminan', 'field_key' => 'merk', 'field_label' => 'Merk / Status Kepemilikan', 'is_required' => false, 'sort_order' => 2],
            ['category' => 'jaminan', 'field_key' => 'tipe', 'field_label' => 'Tipe / Luas', 'is_required' => false, 'sort_order' => 3],
            ['category' => 'jaminan', 'field_key' => 'tahun', 'field_label' => 'Tahun Pembuatan', 'is_required' => false, 'sort_order' => 4],
            ['category' => 'jaminan', 'field_key' => 'warna', 'field_label' => 'Warna', 'is_required' => false, 'sort_order' => 5],
            ['category' => 'jaminan', 'field_key' => 'atas_nama', 'field_label' => 'Atas Nama', 'is_required' => true, 'sort_order' => 6],
            ['category' => 'jaminan', 'field_key' => 'no_polisi', 'field_label' => 'No. Polisi / Lokasi', 'is_required' => false, 'sort_order' => 7],
            ['category' => 'jaminan', 'field_key' => 'no_rangka', 'field_label' => 'No. Rangka / IMB', 'is_required' => false, 'sort_order' => 8],
            ['category' => 'jaminan', 'field_key' => 'no_mesin', 'field_label' => 'No. Mesin', 'is_required' => false, 'sort_order' => 9],
            ['category' => 'jaminan', 'field_key' => 'no_bpkb', 'field_label' => 'No. BPKB / No. Sertifikat', 'is_required' => true, 'sort_order' => 10],
            ['category' => 'jaminan', 'field_key' => 'nilai', 'field_label' => 'Nilai Jaminan', 'is_required' => false, 'sort_order' => 11],

            // Penjamin
            ['category' => 'penjamin', 'field_key' => 'nama', 'field_label' => 'Nama Penjamin', 'is_required' => true, 'sort_order' => 1],
            ['category' => 'penjamin', 'field_key' => 'jenis_kelamin', 'field_label' => 'Jenis Kelamin', 'is_required' => false, 'sort_order' => 2],
            ['category' => 'penjamin', 'field_key' => 'no_identitas', 'field_label' => 'No. Identitas (KTP)', 'is_required' => true, 'sort_order' => 3],
            ['category' => 'penjamin', 'field_key' => 'no_hp', 'field_label' => 'Nomor HP Penjamin', 'is_required' => false, 'sort_order' => 4],
            ['category' => 'penjamin', 'field_key' => 'alamat', 'field_label' => 'Alamat Penjamin', 'is_required' => false, 'sort_order' => 5],
            ['category' => 'penjamin', 'field_key' => 'pekerjaan', 'field_label' => 'Pekerjaan Penjamin', 'is_required' => false, 'sort_order' => 6],
            ['category' => 'penjamin', 'field_key' => 'hub_cust', 'field_label' => 'Hubungan dengan Debitur', 'is_required' => false, 'sort_order' => 7],
            ['category' => 'penjamin', 'field_key' => 'pendapatan', 'field_label' => 'Pendapatan Penjamin', 'is_required' => false, 'sort_order' => 8],
        ];

        foreach ($defaults as $row) {
            $exists = DB::table('form_field_settings')
                ->where('category', $row['category'])
                ->where('field_key', $row['field_key'])
                ->exists();

            if (!$exists) {
                DB::table('form_field_settings')->insert($row + [
                    'id' => Str::uuid()->toString(),
                    'updated_by' => 'SYSTEM',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Daftarkan menu Form Settings ke master_menu sebagai type = 'web'
        $menuExists = DB::table('master_menu')
            ->where('route', '/web/settings/form-fields')
            ->whereNull('deleted_at')
            ->exists();

        if (!$menuExists) {
            $menuId = Str::uuid()->toString();
            DB::table('master_menu')->insert([
                'id' => $menuId,
                'menu_name' => 'Form Settings',
                'route' => '/web/settings/form-fields',
                'endpoint' => 'web/settings/form-fields',
                'type' => 'web',
                'parent' => null,
                'order' => 6,
                'leading' => 'sliders',
                'action' => null,
                'status' => 'active',
                'ability' => null,
                'created_by' => 'SYSTEM',
                'created_at' => $now,
            ]);

            $superadmin = DB::table('users')->where('username', 'superadmin')->first();
            if ($superadmin) {
                DB::table('master_users_access_menu')->insert([
                    'id' => Str::uuid()->toString(),
                    'master_menu_id' => $menuId,
                    'users_id' => (string) $superadmin->id,
                    'created_by' => 'SYSTEM',
                    'created_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        $menuIds = DB::table('master_menu')
            ->where('route', '/web/settings/form-fields')
            ->pluck('id');

        if ($menuIds->isNotEmpty()) {
            DB::table('master_users_access_menu')->whereIn('master_menu_id', $menuIds)->delete();
            DB::table('master_menu')->whereIn('id', $menuIds)->delete();
        }

        Schema::dropIfExists('form_field_settings');
    }
};
