<?php

namespace App\Http\Credit\Credit;

use DateTime;
use Exception;

class S_Amortization
{
    // private const LEGACY_MUSIMAN_PERIOD_MAP = [
    //     3 => 1,
    //     6 => 1,
    //     12 => 2,
    //     18 => 3,
    // ];

    public function generate(string $installmentType, string $startDate, object $data): array
    {
        return match (strtolower($installmentType)) {
            'bulanan' => $this->generateBulanan($startDate, $data),
            'musiman' => $this->generateMusiman($startDate, $data),
            'bunga_menurun' => $this->generateBungaMenurun($startDate, $data),
            default => [],
        };
    }

    private function generateBulanan(string $setDate, object $data): array
    {
        $this->ensureRequiredFields($data);

        $schedule = [];
        $remainingBalance = $data->POKOK_PEMBAYARAN;
        $term = (int) ceil($data->TENOR);
        $angsuran = $data->INSTALLMENT;
        $monthlyRate = $data->FLAT_RATE / 100;
        $totalInterest = $data->TOTAL_INTEREST;
        $totalInterestPaid = 0;

        for ($i = 1; $i <= $term; $i++) {
            $interest = round($remainingBalance * $monthlyRate, 2);

            if ($i < $term) {
                $principalPayment = round($angsuran - $interest, 2);
            } else {
                $principalPayment = round($remainingBalance, 2);
                $interest = round($totalInterest - $totalInterestPaid, 2);
            }

            $totalPayment = round($principalPayment + $interest, 2);
            $remainingBalance = $i === $term ? 0.00 : round($remainingBalance - $principalPayment, 2);
            $totalInterestPaid += $interest;

            $schedule[] = [
                'angsuran_ke' => $i,
                'tgl_angsuran' => setPaymentDate($setDate, $i),
                'baki_debet_awal' => floatval($remainingBalance + $principalPayment),
                'pokok' => floatval($principalPayment),
                'bunga' => floatval($interest),
                'total_angsuran' => floatval($totalPayment),
                'baki_debet' => floatval($remainingBalance),
            ];
        }

        return $schedule;
    }

    // private function generateMusiman(string $setDate, object $data): array
    // {
    //     $this->ensureRequiredFields($data);

    //     $tenorMonths = (int) ceil($data->TENOR);
    //     $period = (int) ($data->PERIOD ?? $data->OPT_PERIODE ?? 0);

    //     // if ($period <= 0) {
    //     //     $period = self::LEGACY_MUSIMAN_PERIOD_MAP[$tenorMonths] ?? 0;
    //     // }

    //     if ($period <= 0 || $tenorMonths <= 0) {
    //         throw new Exception("Data ada yang kurang lengkap", 404);
    //     }

    //     $monthsToAdd = (int) round($tenorMonths / $period);
    //     $schedule = [];
    //     $remainingBalance = $data->POKOK_PEMBAYARAN;
    //     $angsuran = $data->INSTALLMENT;
    //     $rate = round($data->FLAT_RATE / 100, 10);
    //     $totalInterest = $data->TOTAL_INTEREST;
    //     $totalInterestPaid = 0;
    //     $startDate = new DateTime($setDate);

    //     for ($i = 1; $i <= $period; $i++) {
    //         $interest = round($remainingBalance * $rate, 2);

    //         if ($i < $period) {
    //             $principalPayment = round($angsuran - $interest, 2);
    //         } else {
    //             $principalPayment = round($remainingBalance, 2);
    //             $interest = round($totalInterest - $totalInterestPaid, 2);
    //         }

    //         $totalPayment = round($principalPayment + $interest, 2);
    //         $remainingBalance = $i === $period ? 0.00 : round($remainingBalance - $principalPayment, 2);
    //         $totalInterestPaid += $interest;

    //         $paymentDate = (clone $startDate)->modify("+{$monthsToAdd} months");
    //         $startDate = $paymentDate;

    //         $schedule[] = [
    //             'angsuran_ke' => $i,
    //             'tgl_angsuran' => $paymentDate->format('Y-m-d'),
    //             'pokok' => floatval($principalPayment),
    //             'bunga' => floatval($interest),
    //             'total_angsuran' => floatval($totalPayment),
    //             'baki_debet' => floatval($remainingBalance),
    //         ];
    //     }

    //     return $schedule;
    // }

    private function generateMusiman(string $setDate, object $data): array
    {
        $this->ensureRequiredFields($data);

        $tenorMonths = (int) ceil($data->TENOR);
        $period = (int) ($data->PERIOD ?? $data->OPT_PERIODE ?? 0); // bulan per angsuran

        if ($period <= 0 || $tenorMonths <= 0) {
            throw new Exception("Data ada yang kurang lengkap", 404);
        }

        $jumlahAngsuran = intdiv($tenorMonths, $period); // 3/3 = 1, 6/6 = 1, 12/6 = 2
        if ($jumlahAngsuran <= 0) {
            throw new Exception("Data ada yang kurang lengkap", 404);
        }

        $schedule = [];
        $remainingBalance = $data->POKOK_PEMBAYARAN;
        $angsuran = $data->INSTALLMENT;
        $rate = round($data->FLAT_RATE / 100, 10);
        $totalInterest = $data->TOTAL_INTEREST;
        $totalInterestPaid = 0;
        $startDate = new DateTime($setDate);

        for ($i = 1; $i <= $jumlahAngsuran; $i++) {
            $interest = round($remainingBalance * $rate, 2);

            if ($i < $jumlahAngsuran) {
                $principalPayment = round($angsuran - $interest, 2);
            } else {
                $principalPayment = round($remainingBalance, 2);
                $interest = round($totalInterest - $totalInterestPaid, 2);
            }

            $totalPayment = round($principalPayment + $interest, 2);
            $remainingBalance = $i === $jumlahAngsuran ? 0.00 : round($remainingBalance - $principalPayment, 2);
            $totalInterestPaid += $interest;

            $paymentDate = (clone $startDate)->modify("+{$period} months");
            $startDate = $paymentDate;

            $schedule[] = [
                'angsuran_ke'    => $i,
                'tgl_angsuran'   => $paymentDate->format('Y-m-d'),
                'pokok'          => floatval($principalPayment),
                'bunga'          => floatval($interest),
                'total_angsuran' => floatval($totalPayment),
                'baki_debet'     => floatval($remainingBalance),
            ];
        }

        return $schedule;
    }

    private function generateBungaMenurun(string $setDate, object $data): array
    {
        $schedule = [];
        $totalBayar = $data->SUBMISSION_VALUE;
        $angsuranBunga = $data->INSTALLMENT;
        $term = (int) ceil($data->TENOR);
        $bakiDebet = $totalBayar;

        for ($i = 1; $i <= $term; $i++) {
            $pokok = $i === $term ? $totalBayar : 0;
            $totalAngsuran = $pokok + $angsuranBunga;
            $bakiDebet -= $pokok;

            $schedule[] = [
                'angsuran_ke' => $i,
                'tgl_angsuran' => setPaymentDate($setDate, $i),
                'baki_debet_awal' => floatval($bakiDebet + $pokok),
                'pokok' => floatval($pokok),
                'bunga' => floatval($angsuranBunga),
                'total_angsuran' => floatval($totalAngsuran),
                'baki_debet' => floatval($bakiDebet),
            ];
        }

        return $schedule;
    }

    private function ensureRequiredFields(object $data): void
    {
        $requiredFields = [
            $data->FLAT_RATE,
            $data->POKOK_PEMBAYARAN,
            $data->TENOR,
            $data->INSTALLMENT,
            $data->TOTAL_INTEREST,
        ];

        foreach ($requiredFields as $field) {
            if (empty($field) || floatval($field) == 0) {
                throw new Exception("Data ada yang kurang lengkap", 404);
            }
        }
    }
}
