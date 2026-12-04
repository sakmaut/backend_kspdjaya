<?php

namespace App\Http\Master\MsRateRanges;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
            'Schemes'      => $this->whenLoaded('schemes', fn() => $this->schemes->map(function ($scheme) {
                $fees = $scheme->fees->mapWithKeys(
                    fn($fee) => [$fee->component?->kode => (float) $fee->nominal]
                );

                return [
                    'Id'            => $scheme->id,
                    'Tenor'         => (int) $scheme->tenor,
                    'Bunga'         => $scheme->bunga === null ? null : (float) $scheme->bunga,
                    'PromoFee'      => $fees->get('PROMO_FEE'),
                    'DanaProgram'   => $fees->get('DANA_PROGRAM'),
                    'SupportDivisi' => $fees->get('SUPPORT_DIVISI'),
                    'Ms01'          => $fees->get('MS_01'),
                    'Ms02'          => $fees->get('MS_02'),
                ];
            })->values()),
        ];
    }
}
