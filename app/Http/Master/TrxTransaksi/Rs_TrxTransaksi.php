<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_TrxTransaksi extends JsonResource
{
    public function toArray(Request $request): array
    {
        $first = $this->resource->first();

        $sum = fn(string $ket) => (float) $this->resource
            ->where('ket_dana', $ket)
            ->sum('value');

        $typeMap = [
            'bunga_menurun' => 'BUNGA MENURUN',
            'bulanan'       => 'BULANAN',
            'musiman'       => 'MUSIMAN',
        ];

        $promoFee      = $sum('PROMO FEE');
        $danaProgram   = $sum('DANA PROGRAM');
        $supportDivisi = $sum('SUPPORT DIVISI');

        $total = $promoFee + $danaProgram + $supportDivisi;

        return [
            'Id'            => $first->id,
            'BranchId'      => $first->branch_id,
            'BranchName'    => $first->branch_name,
            'NoTransaksi'   => $first->no_transaksi,
            'NoKontrak'     => $first->no_kontrak,
            'NamaCustomer'  => $first->nama_customer,
            'TipeAngsuran'  => $typeMap[$first->tipe_angsuran] ?? $first->tipe_angsuran,
            'KetDana'       => $this->resource->pluck('ket_dana')->filter()->unique()->implode(', '),
            'Type'          => $first->type,
            'Value'         => $total,
            'PromoFee'      => $promoFee,
            'DanaProgram'   => $danaProgram,
            'SupportDivisi' => $supportDivisi,
            'Descr'         => $first->no_kontrak
                ? "Pinjaman {$first->no_kontrak} a.n. {$first->nama_customer}"
                : $first->descr,
            'CreatedBy'     => strtoupper(
                ($first->user?->fullname ?? $first->created_by)
                    . ' (' . ($first->branch_name ?? '-') . ')'
            ),
            'CreatedAt'     => $first->created_at,
        ];
    }
}
