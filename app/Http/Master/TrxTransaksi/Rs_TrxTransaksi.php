<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_TrxTransaksi extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'Id'          => $this->id,
            'BranchId'    => $this->branch_id,
            'BranchName'  => $this->branch_name,
            'NoTransaksi' => $this->no_transaksi,
            'NoKontrak'    => $this->no_kontrak,
            'NamaCustomer' => $this->nama_customer,
            'TipeAngsuran' => $this->tipe_angsuran,
            'KetDana'      => $this->ket_dana,
            'Type'        => $this->type,
            'Value'       => (float) $this->value,
            'Descr'       => $this->descr,
            'CreatedBy'   => strtoupper(
                ($this->user?->fullname ?? $this->created_by)
                . ' (' . ($this->branch_name ?? '-') . ')'
            ),
            'CreatedAt'   => $this->created_at,
        ];
    }
}
