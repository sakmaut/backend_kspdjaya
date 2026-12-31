<?php

namespace App\Http\Master\MsRateRanges;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class Rs_MsRateRanges extends JsonResource
{
    public function toArray(Request $request): array
    {
        $range = $this->range;

        return [
            'Id'         => $range->id,
            'SchemeId'   => $this->id,
            'Kategori'   => strtoupper($range->kategori),
            'MinNominal' => (float) $range->min_nominal,
            'MaxNominal' => $range->max_nominal === null ? null : (float) $range->max_nominal,
            'Tenor'      => (int) $this->tenor,
            'FlatRate'      => (float) $this->bunga,
            'Periode'     => $this->period,
            'Parameter'  => $this->fees
                ->filter(fn($fee) => $fee->component !== null)
                ->map(fn($fee) => [
                    'key'   => $fee->component->kode,
                    'value' => (float) $fee->nominal,
                ])
                ->values()
                ->pipe(fn($params) => $params->push([
                    'key'   => 'TOTAL_ADMIN',
                    'value' => (float) $params->sum('value'),
                ])),
        ];
    }
}
