<?php

namespace App\Http\Master\MsRateSchemeFees;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_MsRateSchemeFees extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'Key'            => $this->id,
            'MsRateSchemeId' => $this->ms_rate_scheme_id,
            'FeeComponentId' => $this->fee_component_id,
            'Nominal'        => $this->nominal,
            'FeeComponent'   => new \App\Http\Master\MsFeeComponents\Rs_MsFeeComponents($this->whenLoaded('feeComponent')),
        ];
    }
}
