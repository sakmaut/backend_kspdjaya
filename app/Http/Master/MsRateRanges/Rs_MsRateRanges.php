<?php

namespace App\Http\Master\MsRateRanges;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class Rs_MsRateRanges extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'Id'           => $this->id,
            'Kategori'     => $this->kategori,
            'LabelRentang' => $this->label_rentang,
            'MinNominal'   => (float) $this->min_nominal,
            'MaxNominal'   => $this->max_nominal === null ? null : (float) $this->max_nominal,
            'IsActive'     => (bool) $this->is_active,
            'CreatedBy'    => $this->created_by,
            'CreatedTime'  => $this->created_at,
            'Schemes'      => $this->whenLoaded('schemes', fn() => $this->schemes
                ->map(fn($scheme) => [
                    'Id'       => $scheme->id,
                    'Tenor'    => (int) $scheme->tenor,
                    'Bunga'    => $scheme->bunga === null ? null : (float) $scheme->bunga,
                    'IsActive' => (bool) $scheme->is_active,
                    ...$this->mapFees($scheme),
                ])
                ->values()),
        ];
    }

    protected function mapFees($scheme): array
    {
        return $scheme->fees
            ->filter(fn($fee) => $fee->component !== null)
            ->sortBy(fn($fee) => $fee->component->kode)
            ->mapWithKeys(fn($fee) => [
                Str::studly(strtolower($fee->component->kode)) => (float) $fee->nominal,
            ])
            ->all();
    }
}
