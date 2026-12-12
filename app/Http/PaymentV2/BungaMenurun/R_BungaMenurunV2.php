<?php

namespace App\Http\PaymentV2\BungaMenurun;

use App\Http\Master\MsRateRanges\R_MsRateRanges;
use App\Models\M_Credit;

class R_BungaMenurunV2
{
    public function __construct(
        protected R_MsRateRanges $rateRanges
    ) {}

    public function resolveRate(M_Credit $credit): float
    {
        $creditInterestRate = (float) ($credit->INTEREST_RATE ?? 0);
        if ($creditInterestRate > 0) {
            return $creditInterestRate > 1 ? $creditInterestRate / 100 : $creditInterestRate;
        }

        $plafond = (float) ($credit->PCPL_ORI ?? 0);
        $tenor = (int) ($credit->PERIOD ?? $credit->INSTALLMENT_COUNT ?? 0);

        if ($plafond > 0 && $tenor > 0) {
            $range = $this->rateRanges->findTotalAdmin('bunga_menurun', $plafond, $tenor)->first();
            $scheme = $range?->schemes->first();

            if ($scheme && isset($scheme->bunga)) {
                $rate = (float) $scheme->bunga;
                return $rate > 1 ? $rate / 100 : $rate;
            }
        }

        $fallback = (float) ($credit->EFF_RATE ?? $credit->FLAT_RATE ?? 3);
        return $fallback > 1 ? $fallback / 100 : $fallback;
    }
}
