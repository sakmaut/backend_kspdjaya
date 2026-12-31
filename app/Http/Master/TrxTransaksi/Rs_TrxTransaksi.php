<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_TrxTransaksi extends JsonResource
{
    public function toArray(Request $request): array
    {
        $value = (float) $this->value;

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
            'Type'          => $this->type,
            'Value'         => $value,
            'Balance'       => $this->balance ?? 0,
            'Descr'         => $descr,
            'CreatedBy'     => strtoupper(
                ($this->user?->fullname ?? $this->created_by)
                    . ' (' . ($this->branch_name ?? '-') . ')'
            ),
            'CreatedAt'     => $this->created_at,
        ];
    }
}
