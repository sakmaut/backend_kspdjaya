<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_TrxTransaksi extends JsonResource
{
    // public function toArray(Request $request): array
    // {
    //     return [
    //         'Id'          => $this->id,
    //         'BranchId'    => $this->branch_id,
    //         'BranchName'  => $this->branch_name,
    //         'NoTransaksi' => $this->no_transaksi,
    //         'NoKontrak'    => $this->no_kontrak,
    //         'NamaCustomer' => $this->nama_customer,
    //         'TipeAngsuran' => $this->tipe_angsuran,
    //         'KetDana'      => $this->ket_dana,
    //         'Type'        => $this->type,
    //         'Value'       => (float) $this->value,
    //         'Descr'       => $this->descr,
    //         'CreatedBy'   => strtoupper(
    //             ($this->user?->fullname ?? $this->created_by)
    //             . ' (' . ($this->branch_name ?? '-') . ')'
    //         ),
    //         'CreatedAt'   => $this->created_at,
    //     ];
    // }

    public function toArray(Request $request): array
    {
        $first = $this->resource->first();

        $sum = fn(string $ket) => (float) $this->resource
            ->where('ket_dana', $ket)
            ->sum('value');

        return [
            'Id'            => $first->id,
            'BranchId'      => $first->branch_id,
            'BranchName'    => $first->branch_name,
            'NoKontrak'     => $first->no_kontrak,
            'NamaCustomer'  => $first->nama_customer,
            'TipeAngsuran'  => $first->tipe_angsuran,
            'PromoFee'      => $sum('PROMO FEE'),
            'DanaProgram'   => $sum('DANA PROGRAM'),
            'SupportDivisi' => $sum('SUPPORT DIVISI'),
            'Type'          => $first->type,
            'Value'         => (float) $this->resource->sum('value'),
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
