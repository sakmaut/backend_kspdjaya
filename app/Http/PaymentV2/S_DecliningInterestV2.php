<?php

namespace App\Http\PaymentV2;

use App\Http\Master\MsRateRanges\R_MsRateRanges;
use App\Models\M_Credit;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Pure calculation engine for bunga_menurun using master rate ranges (category: bunga_menurun).
 */
class S_DecliningInterestV2
{
    public function __construct(
        protected R_MsRateRanges $rateRanges
    ) {}

    /**
     * Resolve monthly interest rate (decimal, e.g. 0.03 for 3%) from master rate ranges.
     */
    public function resolveRate(M_Credit $credit): float
    {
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

    /**
     * Recalculate monthly interest from remaining principal, rounded up to nearest 1,000.
     */
    public function recalculateMonthlyInterest(float $remainingPrincipal, float $rate): float
    {
        if ($remainingPrincipal <= 0) {
            return 0.0;
        }

        $raw = round($remainingPrincipal * $rate, 2);
        return (float) (ceil($raw / 1000) * 1000);
    }

    /**
     * Build schedule-level allocation for bunga_menurun (handles both regular & FLAG_DISKON).
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildAllocation(
        Request $request,
        M_Credit $credit,
        Collection $creditSchedules,
        Collection $arrearsList
    ): array {
        $isDiscountMode = filter_var($request->FLAG_DISKON, FILTER_VALIDATE_BOOLEAN);
        $paymentBunga = (float) ($request->BAYAR_BUNGA ?? 0);
        $paymentPokok = (float) ($request->BAYAR_POKOK ?? 0);
        $paymentDenda = (float) ($request->BAYAR_DENDA ?? 0);
        $discountPokok = (float) ($request->DISKON_POKOK ?? 0);
        $discountDenda = (float) ($request->DISKON_DENDA ?? 0);

        $rate = $this->resolveRate($credit);
        $rows = [];
        $remainingInterestPay = $paymentBunga;

        foreach ($creditSchedules as $schedule) {
            $isPaid = strtoupper((string) $schedule->PAID_FLAG) === 'PAID';
            $principal = (float) $schedule->PRINCIPAL;
            $interest = (float) $schedule->INTEREST;
            $paidInterest = (float) ($schedule->PAYMENT_VALUE_INTEREST ?? 0);

            if ($isPaid) {
                $rows[] = [
                    'ID' => $schedule->ID,
                    'INSTALLMENT_COUNT' => $schedule->INSTALLMENT_COUNT,
                    'PAYMENT_DATE' => $schedule->PAYMENT_DATE,
                    'PRINCIPAL' => $principal,
                    'INTEREST' => $interest,
                    'INSTALLMENT' => $principal + $interest,
                    'BAYAR_BUNGA' => 0.0,
                    'BAYAR_POKOK' => 0.0,
                    'BAYAR_DENDA' => 0.0,
                    'DISKON_BUNGA' => 0.0,
                    'DISKON_POKOK' => 0.0,
                    'DISKON_DENDA' => 0.0,
                    '_IS_PAID' => true,
                    '_PAID_INTEREST_BEFORE' => $paidInterest,
                ];
                continue;
            }

            $unpaidInterest = max(0.0, $interest - $paidInterest);
            $paidNow = min($remainingInterestPay, $unpaidInterest);
            $remainingInterestPay -= $paidNow;

            $discountInterest = ($isDiscountMode && $paymentBunga > 0)
                ? max(0.0, $unpaidInterest - $paidNow)
                : 0.0;

            $rows[] = [
                'ID' => $schedule->ID,
                'INSTALLMENT_COUNT' => $schedule->INSTALLMENT_COUNT,
                'PAYMENT_DATE' => $schedule->PAYMENT_DATE,
                'PRINCIPAL' => $principal,
                'INTEREST' => $interest,
                'INSTALLMENT' => $principal + $interest,
                'BAYAR_BUNGA' => $paidNow,
                'BAYAR_POKOK' => 0.0,
                'BAYAR_DENDA' => 0.0,
                'DISKON_BUNGA' => $discountInterest,
                'DISKON_POKOK' => 0.0,
                'DISKON_DENDA' => 0.0,
                '_IS_PAID' => false,
                '_PAID_INTEREST_BEFORE' => $paidInterest,
            ];
        }

        $maxIndex = $this->findMaxInstallmentIndex($rows);

        if ($paymentPokok > 0 && $maxIndex !== null) {
            $targetIndex = $this->findPrincipalTargetIndex($rows, $maxIndex);
            $this->allocatePrincipal(
                $rows,
                $targetIndex,
                $maxIndex,
                $paymentPokok,
                $paymentBunga,
                $rate,
                $isDiscountMode
            );
        }

        if ($isDiscountMode && $discountPokok > 0 && $maxIndex !== null) {
            $lastPrincipal = (float) $rows[$maxIndex]['PRINCIPAL'];
            $rows[$maxIndex]['DISKON_POKOK'] = min($discountPokok, $lastPrincipal);
        }

        $this->allocateArrears($rows, $arrearsList, $paymentDenda, $isDiscountMode ? $discountDenda : 0.0);

        foreach ($rows as $i => $row) {
            $rows[$i]['INSTALLMENT'] = (float) $row['PRINCIPAL'] + (float) $row['INTEREST'];
            unset($rows[$i]['_IS_PAID'], $rows[$i]['_PAID_INTEREST_BEFORE']);
        }

        return $rows;
    }

    protected function findMaxInstallmentIndex(array $rows): ?int
    {
        $maxIndex = null;
        foreach ($rows as $index => $row) {
            if ($maxIndex === null || $row['INSTALLMENT_COUNT'] > $rows[$maxIndex]['INSTALLMENT_COUNT']) {
                $maxIndex = $index;
            }
        }
        return $maxIndex;
    }

    protected function findPrincipalTargetIndex(array $rows, int $maxIndex): int
    {
        $currentMonth = date('m');
        $currentYear = date('Y');
        $firstUnpaidIndex = null;

        foreach ($rows as $index => $row) {
            if ($row['_IS_PAID']) {
                continue;
            }

            if ($firstUnpaidIndex === null) {
                $firstUnpaidIndex = $index;
            }

            $rowMonth = date('m', strtotime((string) $row['PAYMENT_DATE']));
            $rowYear = date('Y', strtotime((string) $row['PAYMENT_DATE']));

            if ($rowMonth === $currentMonth && $rowYear === $currentYear) {
                return $index;
            }
        }

        return $firstUnpaidIndex ?? $maxIndex;
    }

    protected function allocatePrincipal(
        array &$rows,
        int $targetIndex,
        int $maxIndex,
        float $paymentPokok,
        float $paymentBunga,
        float $rate,
        bool $isDiscountMode
    ): void {
        if ($targetIndex === $maxIndex) {
            $rows[$maxIndex]['PRINCIPAL'] = max((float) $rows[$maxIndex]['PRINCIPAL'], $paymentPokok);
            $rows[$maxIndex]['BAYAR_POKOK'] = $paymentPokok;
            return;
        }

        $rows[$targetIndex]['PRINCIPAL'] += $paymentPokok;
        $rows[$targetIndex]['BAYAR_POKOK'] = $paymentPokok;
        $rows[$maxIndex]['PRINCIPAL'] = max(0.0, (float) $rows[$maxIndex]['PRINCIPAL'] - $paymentPokok);

        if ($isDiscountMode) {
            return;
        }

        // Recalculate future unpaid schedules' interest based on remaining principal
        $newInterest = $this->recalculateMonthlyInterest((float) $rows[$maxIndex]['PRINCIPAL'], $rate);
        $minCount = $rows[$targetIndex]['INSTALLMENT_COUNT'];
        $remainingInterestPay = $paymentBunga;

        foreach ($rows as $index => $row) {
            if ($row['_IS_PAID']) {
                continue;
            }

            if (
                $row['INSTALLMENT_COUNT'] > $minCount
                && (float) $row['_PAID_INTEREST_BEFORE'] === 0.0
                && (float) $row['BAYAR_BUNGA'] === 0.0
            ) {
                $rows[$index]['INTEREST'] = $newInterest;
            }

            $unpaidInterest = max(0.0, (float) $rows[$index]['INTEREST'] - (float) $row['_PAID_INTEREST_BEFORE']);
            $paidNow = min($remainingInterestPay, $unpaidInterest);
            $remainingInterestPay -= $paidNow;
            $rows[$index]['BAYAR_BUNGA'] = $paidNow;
        }
    }

    protected function allocateArrears(
        array &$rows,
        Collection $arrearsList,
        float $paymentDenda,
        float $discountDenda
    ): void {
        $remainingPay = $paymentDenda;
        $remainingDisc = $discountDenda;

        foreach ($arrearsList as $arrear) {
            if (in_array(strtoupper((string) ($arrear->STATUS_REC ?? '')), ['S', 'D', 'PENDING'], true)) {
                continue;
            }

            $sisaPenalty = (float) ($arrear->PAST_DUE_PENALTY ?? 0)
                - (float) ($arrear->PAID_PENALTY ?? 0)
                - (float) ($arrear->WOFF_PENALTY ?? 0);

            if ($sisaPenalty <= 0) {
                continue;
            }

            $bayarNow = min($remainingPay, $sisaPenalty);
            $remainingPay -= $bayarNow;

            $diskonNow = min($remainingDisc, max(0.0, $sisaPenalty - $bayarNow));
            $remainingDisc -= $diskonNow;

            $arrearsDate = date('Y-m-d', strtotime((string) $arrear->START_DATE));
            $foundIndex = null;

            foreach ($rows as $i => $row) {
                if (date('Y-m-d', strtotime((string) $row['PAYMENT_DATE'])) === $arrearsDate) {
                    $foundIndex = $i;
                    break;
                }
            }

            if ($foundIndex === null) {
                foreach ($rows as $i => $row) {
                    if ((float) $row['PRINCIPAL'] > 0 || (float) $row['INTEREST'] > 0) {
                        $foundIndex = $i;
                        break;
                    }
                }
            }

            if ($foundIndex !== null) {
                $rows[$foundIndex]['BAYAR_DENDA'] += $bayarNow;
                $rows[$foundIndex]['DISKON_DENDA'] += $diskonNow;
            }

            if ($remainingPay <= 0 && $remainingDisc <= 0) {
                break;
            }
        }
    }
}
