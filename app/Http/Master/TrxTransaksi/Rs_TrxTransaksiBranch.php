<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_TrxTransaksiBranch extends JsonResource
{
    public function toArray(Request $request): array
    {
        $value = (float) $this->value;

        return [
            'Id'            => $this->id,
            'BranchName'    => $this->branch_name,
            'NoTransaksi'   => $this->no_transaksi,
            'Type'          => $this->type,
            'Value'         => $value,
            'Balance'       => $this->balance ?? 0,
            'CreatedBy'     => strtoupper(
                ($this->user?->fullname ?? $this->created_by)
                    . ' (' . ($this->branch_name ?? '-') . ')'
            ),
            'CreatedAt'     => $this->created_at,
        ];
    }
}
