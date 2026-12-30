<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_TrxTransaksiBranch extends JsonResource
{
    public function toArray(Request $request): array
    {
        $first = $this->resource->first();

        $sum = fn(string $ket) => (float) $this->resource->where('ket_dana', $ket)->sum('value');

        $saldo = $first->type === 'IN'
            ? $this->resource->min('balance')
            : $this->resource->max('balance');

        return [
            'Id'            => $first->id,
            'Waktu'         => $first->created_at,
            'Pos'           => $first->branch_name,
            'NoKontrak'     => $first->no_kontrak,
            'NamaCustomer'  => $first->nama_customer,
            'Deskripsi'     => $first->no_kontrak
                ? "Pinjaman {$first->no_kontrak} a.n. {$first->nama_customer}"
                : $first->descr,
            'PromoFee'      => $sum('PROMO FEE'),
            'DanaProgram'   => $sum('DANA PROGRAM'),
            'SupportDivisi' => $sum('SUPPORT DIVISI'),
            'Jenis'         => $first->type,
            'Nominal'       => (float) $this->resource->sum('value'),
            'Saldo'         => (float) $saldo,
        ];
    }
}
