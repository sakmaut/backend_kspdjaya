<?php

namespace App\Http\Master\MsRateRanges;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_MsRateRanges extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'Id'          => $this->id,
            'Kategori'     => $this->kategori,
            'LabelRentang' => $this->label_rentang,
            'MinNominal'   => (float) $this->min_nominal,
            'MaxNominal'   => (float) $this->max_nominal,
            'IsActive'     => (bool) $this->is_active,
            'CreatedBy'    => $this->created_by,
            'CreatedTime'  => $this->created_at
        ];
    }
}
