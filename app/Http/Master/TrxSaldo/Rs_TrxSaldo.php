<?php

namespace App\Http\Master\TrxSaldo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_TrxSaldo extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'Id'         => $this->id,
            'BranchId'   => $this->branch_id,
            'BranchName' => $this->branch_name,
            'Balance'    => (float) $this->balance,
            'UpdatedBy'  => $this->updated_by,
            'UpdatedAt'  => $this->updated_at,
        ];
    }
}
