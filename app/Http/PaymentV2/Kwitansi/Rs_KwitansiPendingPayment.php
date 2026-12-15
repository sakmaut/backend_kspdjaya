<?php

namespace App\Http\PaymentV2\Kwitansi;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_KwitansiPendingPayment extends JsonResource
{
    public function toArray(Request $request): array
    {
        $details = collect();

        return [
            'id' => $this->ID,
            'payment_id' => $this->PAYMENT_ID,
            'payment_type' => $this->PAYMENT_TYPE ?? '',
            'no_transaksi' => $this->NO_TRANSAKSI,
            'no_fasilitas' => $this->LOAN_NUMBER,
            'cabang' => $this->branch->NAME ?? null,
            'cust_code' => $this->CUST_CODE,
            'nama' => $this->NAMA,
            'alamat' => $this->ALAMAT,
            'rt' => $this->RT,
            'rw' => $this->RW,
            'provinsi' => $this->PROVINSI,
            'kota' => $this->KOTA,
            'kelurahan' => $this->KELURAHAN,
            'kecamatan' => $this->KECAMATAN,
            'tgl_transaksi' => Carbon::parse($this->CREATED_AT)->timezone('Asia/Jakarta')->format('d-m-Y H:i:s'),
            'payment_method' => strtoupper((string) $this->METODE_PEMBAYARAN)
                . ' - '
                . str_replace('_', ' ', strtoupper((string) $this->PAYMENT_TYPE)),
            'method' => $this->METODE_PEMBAYARAN,
            'nama_bank' => $this->NAMA_BANK,
            'no_rekening' => $this->NO_REKENING,
            'bukti_transfer' => $this->BUKTI_TRANSFER,
            'installment' => collect($details)->pluck('angsuran_ke')->implode(','),
            'pembulatan' => (float) ($this->PEMBULATAN ?? 0),
            'tagihan' => [
                'pinalti' => (float) ($this->PINALTY_PELUNASAN ?? 0) + (float) ($this->DISKON_PINALTY ?? 0),
                'pokok' => (float) ($this->TAGIH_POKOK ?? 0),
                'bunga' => (float) ($this->TAGIH_BUNGA ?? 0),
                'denda' => (float) ($this->TAGIH_DENDA ?? 0),
                'jumlah' => (float) ($this->TAGIH_POKOK ?? 0) + (float) ($this->TAGIH_BUNGA ?? 0) + (float) ($this->TAGIH_DENDA ?? 0)+ (float) ($this->PINALTY_PELUNASAN ?? 0) + (float) ($this->DISKON_PINALTY ?? 0),
            ],
            'bayar' =>[
                'pinalti' => (float) ($this->PINALTY_PELUNASAN ?? 0),
                'pokok' => (float) ($this->BAYAR_POKOK ?? 0),
                'bunga' => (float) ($this->BAYAR_BUNGA ?? 0),
                'denda' => (float) ($this->BAYAR_DENDA ?? 0),
                'jumlah' => (float) ($this->BAYAR_POKOK ?? 0) + (float) ($this->BAYAR_BUNGA ?? 0) + (float) ($this->BAYAR_DENDA ?? 0),
            ],
            'diskon_flag' => (string) ($this->DISKON_FLAG ?? ''),
            'diskon' => [
                'pinalti' => (float) ($this->DISKON_PINALTY ?? 0),
                'pokok' => (float) ($this->DISKON_POKOK ?? 0),
                'bunga' => (float) ($this->DISKON_BUNGA ?? 0),
                'denda' => (float) ($this->DISKON_DENDA ?? 0),
                'jumlah' => (float) ($this->DISKON_POKOK ?? 0) + (float) ($this->DISKON_BUNGA ?? 0) + (float) ($this->DISKON_DENDA ?? 0),
            ],
            'kembalian' => (float) ($this->KEMBALIAN ?? 0),
            'total_bayar' => (float) ($this->TOTAL_BAYAR ?? 0),
            'jumlah_uang' => (float) ($this->JUMLAH_UANG ?? 0),
            'terbilang' => bilangan($this->TOTAL_BAYAR) ?? null,
            'attachment' => $this->attachment->file_attach ?? null,
            'status' => $this->STTS_PAYMENT,
            'created_by' => $this->users->fullname ?? null,
            'position' => $this->users->position ?? null,
        ];
    }
}
