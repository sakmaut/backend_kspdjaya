<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_TrxTransaksiBranch extends JsonResource
{
    public function toArray(Request $request): array
    {
        $first = $this->resource->first();
        $isOut = $first->type === 'OUT';

        // OUT jadi minus, nilai 0 tetap 0 (bukan -0)
        $signed = fn($value) => $isOut && (float) $value != 0
            ? -abs((float) $value)
            : (float) $value;

        $sum = fn(string $ket) => $signed($this->resource->where('ket_dana', $ket)->sum('value'));

        $saldo = $isOut
            ? $this->resource->max('balance')
            : $this->resource->min('balance');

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
            'Nominal'       => $signed($this->resource->sum('value')),
            'Saldo'         => (float) $saldo,
        ];
    }
}
