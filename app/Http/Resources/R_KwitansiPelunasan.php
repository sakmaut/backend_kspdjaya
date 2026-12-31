<?php

namespace App\Http\Resources;

use App\Models\M_Branch;
use App\Models\M_KwitansiDetailPelunasan;
use App\Models\M_KwitansiStructurDetail;
use App\Models\M_LogPrint;
use App\Models\M_Payment;
use App\Models\M_PaymentAttachment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

class R_KwitansiPelunasan extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $details = $this->kwitansi_pelunasan_detail
            ->sortBy(fn($row) => (int) $row->angsuran_ke)
            ->values()
            ->map(fn($row) => [
                'no_invoice' => $row->no_invoice,
                'loan_number' => $row->loan_number,
                'angsuran_ke' => $row->angsuran_ke,
                'tgl_angsuran' => $row->tgl_angsuran,
                'bayar_pokok' => $row->bayar_pokok,
                'bayar_bunga' => $row->bayar_bunga,
                'bayar_denda' => $row->bayar_denda,
                'diskon_pokok' => $row->diskon_pokok,
                'diskon_bunga' => $row->diskon_bunga,
                'diskon_denda' => $row->diskon_denda,
            ]);

        return [
            "id" => $this->ID,
            "payment_id" => $this->PAYMENT_ID,
            "no_transaksi" => $this->NO_TRANSAKSI,
            "no_fasilitas" => $this->LOAN_NUMBER,
            "cabang" => $this->branch->NAME ?? null,
            "cust_code" => $this->CUST_CODE,
            "nama" => $this->NAMA,
            "alamat" => $this->ALAMAT,
            "rt" => $this->RT,
            "rw" => $this->RW,
            "provinsi" => $this->PROVINSI,
            "kota" => $this->KOTA,
            "kelurahan" => $this->KELURAHAN,
            "kecamatan" => $this->KECAMATAN,
            "tgl_transaksi" => Carbon::parse($this->CREATED_AT)->format('d-m-Y H:i:s'),
            "payment_method" => strtoupper((string) $this->METODE_PEMBAYARAN) . ' - ' . strtoupper((string) $this->PAYMENT_TYPE),
            "nama_bank" => $this->NAMA_BANK,
            "no_rekening" => $this->NO_REKENING,
            "bukti_transfer" => $this->BUKTI_TRANSFER,
            'bayar_angsuran' => 'PELUNASAN',
            "pembulatan" => floatval($this->PEMBULATAN ?? 0),
            "kembalian" => floatval($this->KEMBALIAN ?? 0),
            "total_bayar" => floatval($this->TOTAL_BAYAR ?? 0),
            "jumlah_uang" => floatval($this->JUMLAH_UANG ?? 0),
            "terbilang" => bilangan($this->TOTAL_BAYAR) ?? null,
            'attachment' => $this->attachment->file_attach ?? null,
            'struktur' => $details,
            "STATUS" => $this->STTS_PAYMENT ?? null,
            "created_by" => $this->CREATED_BY,
            "print_ke" => intval($this->print_log->COUNT ?? 0),
        ];
    }

}
