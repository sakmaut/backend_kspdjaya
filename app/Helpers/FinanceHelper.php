<?php

namespace App\Helpers;

class FinanceHelper
{
    public static function rate(
        int $nper,
        float $pmt,
        float $pv,
        float $fv = 0.0,
        int $type = 0,
        float $guess = 0.1
    ): float {
        if ($nper <= 0 || $pv == 0.0) {
            return 0.0;
        }

        if ($nper === 1 && $fv == 0.0 && $type === 0) {
            return round((-$pmt / $pv) - 1, 10);
        }

        $tolerance = 1.0e-15;
        $maxIterations = 500;
        $rate = $guess;

        for ($i = 0; $i < $maxIterations; $i++) {
            if (abs($rate) < 1.0e-15) {
                $f = $pv + $pmt * $nper + $fv;
                $df = $pv * $nper + $pmt * $nper * $type;
            } else {
                $pow = pow(1 + $rate, $nper);
                $pow1 = pow(1 + $rate, $nper - 1);
                $f = $pv * $pow + $pmt * (1 + $rate * $type) * (($pow - 1) / $rate) + $fv;
                $df = $pv * $nper * $pow1
                    + $pmt * $type * $nper * (1 + $rate)
                    + $pmt * ($nper * $pow1 - (($pow - 1) / ($rate * $rate)));
            }

            if (abs($df) < $tolerance) {
                return 0.0;
            }

            $newRate = $rate - $f / $df;

            if (abs($newRate - $rate) < $tolerance) {
                return round($newRate, 10);
            }

            $rate = $newRate;
        }

        return 0.0;
    }
}
