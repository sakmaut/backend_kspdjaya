<?php

namespace App\Http\PaymentV2\Arrears;

use App\Models\M_Arrears;
use App\Models\M_CreditSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class S_ArrearsV2
{
    public function __construct(
        protected R_ArrearsV2 $repository
    ) {}

    public function getByLoan(string $loanNumber, ?array $statuses = null): Collection
    {
        return $this->repository->getByLoan($loanNumber, $statuses);
    }

    public function getByLoansKeyed(array $loanNumbers): Collection
    {
        return $this->repository->getByLoansKeyed($loanNumbers);
    }

    public function markPending(string $loanNumber, array $dates): void
    {
        $this->repository->markPending($loanNumber, $dates);
    }

    public function markAllPendingByLoan(string $loanNumber): void
    {
        $this->repository->markAllPendingByLoan($loanNumber);
    }

    public function restorePendingOnReject(string $loanNumber, Collection $details, array $dates, bool $isPelunasanType): void
    {
        $arrearsByDate = $this->repository->getPendingByDatesKeyed($loanNumber, $dates);
        $now = Carbon::now('Asia/Jakarta');

        foreach ($details as $res) {
            $tgl = Carbon::parse($res['tgl_angsuran'])->format('Y-m-d');
            $arrear = $arrearsByDate->get($tgl);
            if (!$arrear) {
                continue;
            }

            $installment = (float) ($res['installment'] ?? 0);
            $denda = (float) ($res['denda'] ?? 0);
            $calcPenalty = calculateArrears($installment, $tgl);

            $pastDuePenalty = $isPelunasanType
                ? ($installment != 0.0 ? $calcPenalty : $denda)
                : (($res['flag'] ?? '') === 'PAID' ? $denda : $calcPenalty);

            $arrear->update([
                'STATUS_REC' => 'A',
                'PAST_DUE_PENALTY' => $pastDuePenalty,
                'UPDATED_AT' => $now,
            ]);
        }
    }

    public function applyDecliningArrear(
        ?M_Arrears $arrear,
        float $paidPrincipal,
        float $paidInterest,
        float $paidArrears,
        float $discPrincipal,
        float $discInterest,
        float $discArrears
    ): void {
        if (!$arrear || ($paidArrears <= 0 && $discArrears <= 0)) {
            return;
        }

        $ttlPenalty = (float) $arrear->PAID_PENALTY + $paidArrears;
        $ttlDiscPenalty = (float) $arrear->WOFF_PENALTY + $discArrears;

        $arrear->update([
            'END_DATE' => Carbon::now('Asia/Jakarta')->format('Y-m-d'),
            'PAID_PCPL' => (float) $arrear->PAID_PCPL + $paidPrincipal,
            'PAID_INT' => (float) $arrear->PAID_INT + $paidInterest,
            'PAID_PENALTY' => $ttlPenalty,
            'WOFF_PCPL' => (float) $arrear->WOFF_PCPL + $discPrincipal,
            'WOFF_INT' => (float) $arrear->WOFF_INT + $discInterest,
            'WOFF_PENALTY' => $ttlDiscPenalty,
            'STATUS_REC' => ((float) $arrear->PAST_DUE_PENALTY == $ttlPenalty && $ttlDiscPenalty == 0.0) ? 'S' : 'D',
            'UPDATED_AT' => Carbon::now('Asia/Jakarta'),
        ]);
    }

    public function applyInstallmentArrear(
        ?M_Arrears $arrear,
        ?M_CreditSchedule $schedule,
        $res,
        bool $isDiscount
    ): array {
        if (!$arrear) {
            return [0.0, 0.0];
        }

        $bayarDenda = (float) ($res['bayar_denda'] ?? 0);
        $diskonDenda = (float) ($res['diskon_denda'] ?? 0);

        $newPenalty = $isDiscount ? $bayarDenda : ((float) $arrear->PAID_PENALTY + $bayarDenda);
        $statusRec = $isDiscount
            ? ($diskonDenda > 0 ? 'D' : 'S')
            : (bccomp((string) $arrear->PAST_DUE_PENALTY, (string) $newPenalty, 2) === 0 && ($schedule->PAID_FLAG ?? '') === 'PAID' ? 'S' : 'A');

        $arrear->update([
            'PAID_PENALTY' => $newPenalty,
            'WOFF_PENALTY' => $isDiscount ? $diskonDenda : $arrear->WOFF_PENALTY,
            'STATUS_REC' => $statusRec,
            'END_DATE' => now(),
            'UPDATED_AT' => now(),
        ]);

        return [$bayarDenda, $isDiscount ? $diskonDenda : 0.0];
    }

    public function applyPelunasanArrear(?M_Arrears $arrear, $res, Carbon $now): void
    {
        if (!$arrear) {
            return;
        }

        $woffTotal = (float) $arrear->WOFF_PCPL + (float) ($res['diskon_pokok'] ?? 0)
            + (float) $arrear->WOFF_INT + (float) ($res['diskon_bunga'] ?? 0)
            + (float) $arrear->WOFF_PENALTY + (float) ($res['diskon_denda'] ?? 0);

        $arrear->update([
            'END_DATE' => $now->format('Y-m-d'),
            'PAID_PCPL' => (float) $arrear->PAID_PCPL + (float) ($res['bayar_pokok'] ?? 0),
            'PAID_INT' => (float) $arrear->PAID_INT + (float) ($res['bayar_bunga'] ?? 0),
            'PAID_PENALTY' => (float) $arrear->PAID_PENALTY + (float) ($res['bayar_denda'] ?? 0),
            'WOFF_PCPL' => (float) $arrear->WOFF_PCPL + (float) ($res['diskon_pokok'] ?? 0),
            'WOFF_INT' => (float) $arrear->WOFF_INT + (float) ($res['diskon_bunga'] ?? 0),
            'WOFF_PENALTY' => (float) $arrear->WOFF_PENALTY + (float) ($res['diskon_denda'] ?? 0),
            'STATUS_REC' => $woffTotal == 0.0 ? 'S' : 'D',
            'UPDATED_AT' => $now,
        ]);
    }
}
