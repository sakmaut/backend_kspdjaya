<?php

namespace App\Http\PaymentV2\Kwitansi;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_KwitansiV2 extends JsonResource
{
    public function toArray(Request $request): array
    {
        $details = collect();

        if ($this->PAYMENT_TYPE === 'pelunasan') {
            $details = $this->kwitansi_pelunasan_detail
                ->map(fn($item) => [
                    'no_invoice' => $item->no_invoice,
                    'loan_number' => $item->loan_number,
                    'angsuran_ke' => $item->angsuran_ke,
                    'tgl_angsuran' => $item->tgl_angsuran,
                    'bayar_pokok' => (float) $item->bayar_pokok,
                    'bayar_bunga' => (float) $item->bayar_bunga,
                    'bayar_denda' => (float) $item->bayar_denda,
                    'diskon_pokok' => (float) $item->diskon_pokok,
                    'diskon_bunga' => (float) $item->diskon_bunga,
                    'diskon_denda' => (float) $item->diskon_denda,
                ])
                ->sortBy(fn($item) => (int) $item['angsuran_ke'])
                ->values();
        } elseif ($this->PAYMENT_TYPE === 'pokok_sebagian') {
            $details = $this->kwitansi_pelunasan_detail
                ->filter(fn($item) => $item->bayar_pokok != 0 || $item->bayar_bunga != 0 || $item->bayar_denda != 0)
                ->map(fn($item) => [
                    'no_invoice' => $item->no_invoice,
                    'loan_number' => $item->loan_number,
                    'angsuran_ke' => $item->angsuran_ke,
                    'tgl_angsuran' => $item->tgl_angsuran,
                    'bayar_pokok' => (float) $item->bayar_pokok,
                    'bayar_bunga' => (float) $item->bayar_bunga,
                    'bayar_denda' => (float) $item->bayar_denda,
                    'diskon_pokok' => (float) $item->diskon_pokok,
                    'diskon_bunga' => (float) $item->diskon_bunga,
                    'diskon_denda' => (float) $item->diskon_denda,
                ])
                ->sortBy(fn($item) => (int) $item['angsuran_ke'])
                ->values();
        } else {
            $details = $this->kwitansi_structur_detail;

            if ($this->DISKON_FLAG !== 'ya') {
                $details = $details->filter(fn($item) => $item->installment != 0 || $item->bayar_denda != 0 || $item->diskon_denda == 1);
            }

            $details = $details
                ->map(fn($item) => [
                    'id' => $item->id,
                    'no_invoice' => $item->no_invoice,
                    'key' => $item->key,
                    'angsuran_ke' => $item->angsuran_ke,
                    'loan_number' => $item->loan_number,
                    'tgl_angsuran' => $item->tgl_angsuran,
                    'principal' => (float) $item->principal,
                    'interest' => (float) $item->interest,
                    'installment' => (float) $item->installment,
                    'principal_remains' => (float) $item->principal_remains,
                    'payment' => (float) $item->payment,
                    'bayar_angsuran' => (float) $item->bayar_angsuran,
                    'bayar_denda' => (float) ($item->bayar_denda ?? 0),
                    'total_bayar' => (float) $item->total_bayar,
                    'flag' => $item->flag,
                    'denda' => (float) $item->denda,
                    'diskon_denda' => (float) $item->diskon_denda,
                ])
                ->sortBy(fn($item) => (int) $item['angsuran_ke'])
                ->values();
        }

        $bayarAngsuran = $details->sum(fn($item) => isset($item['bayar_angsuran'])
            ? (float) $item['bayar_angsuran']
            : (float) ($item['bayar_pokok'] ?? 0) + (float) ($item['bayar_bunga'] ?? 0));

        $bayarDenda = $details->sum(fn($item) => (float) ($item['bayar_denda'] ?? 0));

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
            'tgl_transaksi' => Carbon::parse($this->CREATED_AT)
                ->timezone('Asia/Jakarta')
                ->format('d-m-Y H:i:s'),
            'payment_method' => strtoupper((string) $this->METODE_PEMBAYARAN) . ' - ' . strtoupper((string) $this->PAYMENT_TYPE),
            'nama_bank' => $this->NAMA_BANK,
            'no_rekening' => $this->NO_REKENING,
            'bukti_transfer' => $this->BUKTI_TRANSFER,
            'installment' => collect($details)->pluck('angsuran_ke')->implode(','),
            'bayar_angsuran' => $bayarAngsuran,
            'bayar_denda' => $bayarDenda,
            'pembulatan' => (float) ($this->PEMBULATAN ?? 0),
            'pinalti' => (float) ($this->PINALTY_PELUNASAN ?? 0),
            'kembalian' => (float) ($this->KEMBALIAN ?? 0),
            'total_bayar' => in_array($this->PAYMENT_TYPE, ['pokok_sebagian', 'pelunasan'], true)
                ? (float) ($this->JUMLAH_UANG ?? 0)
                : (float) ($this->TOTAL_BAYAR ?? 0),
            'jumlah_uang' => (float) ($this->JUMLAH_UANG ?? 0),
            'terbilang' => bilangan($this->TOTAL_BAYAR) ?? null,
            'attachment' => $this->attachment->file_attach ?? null,
            'struktur' => $details,
            'STATUS' => $this->STTS_PAYMENT,
            'created_by' => $this->users->fullname ?? null,
            'position' => $this->users->position ?? null,
            'print_ke' => (int) ($this->print_log->COUNT ?? 0),
        ];
    }
}
