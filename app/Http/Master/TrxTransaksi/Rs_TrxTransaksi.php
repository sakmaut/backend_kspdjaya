<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_TrxTransaksi extends JsonResource
{
    public function toArray(Request $request): array
    {
        $typeMap = [
            'bunga_menurun' => 'BUNGA MENURUN',
            'bulanan'       => 'BULANAN',
            'musiman'       => 'MUSIMAN',
        ];

        $value = (float) $this->value;
        $valueOf = fn(string $ket) => $this->ket_dana === $ket ? $value : 0;

        $descr = $this->descr;

        if ($this->no_kontrak) {
            $label = $this->ket_dana ? ucwords(strtolower($this->ket_dana)) . ' - ' : '';
            $descr = "{$label}Pinjaman {$this->no_kontrak} a.n. {$this->nama_customer}";
        }

        return [
            'Id'            => $this->id,
            'BranchId'      => $this->branch_id,
            'BranchName'    => $this->branch_name,
            'NoTransaksi'   => $this->no_transaksi,
            'NoKontrak'     => $this->no_kontrak,
            'NamaCustomer'  => $this->nama_customer,
            'TipeAngsuran'  => $typeMap[$this->tipe_angsuran] ?? $this->tipe_angsuran,
            'KetDana'       => $this->ket_dana,
            'Type'          => $this->type,
            'Value'         => $value,
            'PromoFee'      => $valueOf('PROMO FEE'),
            'DanaProgram'   => $valueOf('DANA PROGRAM'),
            'SupportDivisi' => $valueOf('SUPPORT DIVISI'),
            'Descr'         => $descr,
            'CreatedBy'     => strtoupper(
                ($this->user?->fullname ?? $this->created_by)
                    . ' (' . ($this->branch_name ?? '-') . ')'
            ),
            'CreatedAt'     => $this->created_at,
        ];
    }
}
