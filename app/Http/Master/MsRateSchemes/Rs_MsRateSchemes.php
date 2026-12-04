<?php

namespace App\Http\Master\MsRateSchemes;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_MsRateSchemes extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'Key'            => $this->id,
            'MsRateRangeId'  => $this->ms_rate_range_id,
            'Tenor'          => $this->tenor,
            'Bunga'          => $this->bunga,
            'IsActive'       => (bool) $this->is_active,
            'RateRange'      => new \App\Http\Master\MsRateRanges\Rs_MsRateRanges($this->whenLoaded('rateRange')),
            'SchemeFees'     => \App\Http\Master\MsRateSchemeFees\Rs_MsRateSchemeFees::collection($this->whenLoaded('schemeFees')),
        ];
    }
}
