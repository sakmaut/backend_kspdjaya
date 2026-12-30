<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_TrxTransaksiBranch extends JsonResource
{
    public function toArray(Request $request): array
    {
        $value = (float) $this->value;
        $valueOf = fn(string $ket) => $this->ket_dana === $ket ? $value : 0;

        $descr = $this->descr;

        if ($this->no_kontrak) {
            $label = $this->ket_dana ? ucwords(strtolower($this->ket_dana)) . ' - ' : '';
            $descr = "{$label}Pinjaman {$this->no_kontrak} a.n. {$this->nama_customer}";
        }

        return [
            'Id'            => $this->id,
            'Waktu'         => $this->created_at,
            'Pos'           => $this->branch_name,
            'NoKontrak'     => $this->no_kontrak,
            'NamaCustomer'  => $this->nama_customer,
            'Deskripsi'     => $descr,
            'PromoFee'      => $valueOf('PROMO FEE'),
            'DanaProgram'   => $valueOf('DANA PROGRAM'),
            'SupportDivisi' => $valueOf('SUPPORT DIVISI'),
            'Jenis'         => $this->type,
            'Nominal'       => $value,
            'Saldo'         => (float) ($this->balance ?? 0),
        ];
    }
}
