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
        $schedulesByDate = M_CreditSchedule::where('LOAN_NUMBER', (string) $loanNumber)
            ->whereIn('PAYMENT_DATE', $dates)
            ->get()
            ->keyBy(fn($s) => Carbon::parse($s->PAYMENT_DATE)->format('Y-m-d'));

        $now = Carbon::now('Asia/Jakarta');

        foreach ($details as $res) {
            $tgl = Carbon::parse($res['tgl_angsuran'])->format('Y-m-d');
            $arrear = $arrearsByDate->get($tgl);
            if (!$arrear) {
                continue;
            }

            $schedule = $schedulesByDate->get($tgl);
            $isAlreadyPaid = strtoupper((string) ($schedule->PAID_FLAG ?? '')) === 'PAID'
                || strtoupper((string) ($res['flag'] ?? '')) === 'PAID';

            $updateData = [
                'STATUS_REC' => 'A',
                'UPDATED_AT' => $now,
            ];

            // Only recalculate penalty when the installment is NOT already PAID
            if (!$isAlreadyPaid) {
                $installment = (float) ($res['installment'] ?? 0);
                $denda = (float) ($res['denda'] ?? 0);
                $calcPenalty = $installment != 0.0 ? calculateArrears($installment, $tgl) : $denda;

                $updateData['PAST_DUE_PENALTY'] = $isPelunasanType
                    ? ($installment != 0.0 ? $calcPenalty : ($denda > 0.0 ? $denda : (float) $arrear->PAST_DUE_PENALTY))
                    : $calcPenalty;
            }

            $arrear->update($updateData);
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
        $isSettled = ($ttlPenalty + $ttlDiscPenalty) >= (float) $arrear->PAST_DUE_PENALTY;

        $statusRec = $isSettled
            ? ($ttlDiscPenalty > 0.0 ? 'D' : 'S')
            : 'A';

        $arrear->update([
            'END_DATE' => Carbon::now('Asia/Jakarta')->format('Y-m-d'),
            'PAID_PCPL' => (float) $arrear->PAID_PCPL + $paidPrincipal,
            'PAID_INT' => (float) $arrear->PAID_INT + $paidInterest,
            'PAID_PENALTY' => $ttlPenalty,
            'WOFF_PCPL' => (float) $arrear->WOFF_PCPL + $discPrincipal,
            'WOFF_INT' => (float) $arrear->WOFF_INT + $discInterest,
            'WOFF_PENALTY' => $ttlDiscPenalty,
            'STATUS_REC' => $statusRec,
            'UPDATED_AT' => Carbon::now('Asia/Jakarta'),
        ]);
    }

    /**
     * Distribute penalty payments & discounts FIFO across all active/pending arrears.
     * Handles mismatched START_DATE vs PAYMENT_DATE and multiple arrears sharing the same START_DATE.
     */
    public function distributeDecliningPenalties(
        Collection $arrears,
        float $totalBayarDenda,
        float $totalDiskonDenda
    ): void {
        $remainingPay = $totalBayarDenda;
        $remainingDisc = $totalDiskonDenda;

        if ($remainingPay <= 0.0 && $remainingDisc <= 0.0) {
            return;
        }

        $now = Carbon::now('Asia/Jakarta');

        foreach ($arrears as $arrear) {
            if ($remainingPay <= 0.0 && $remainingDisc <= 0.0) {
                break;
            }

            $sisaPenalty = (float) ($arrear->PAST_DUE_PENALTY ?? 0)
                - (float) ($arrear->PAID_PENALTY ?? 0)
                - (float) ($arrear->WOFF_PENALTY ?? 0);

            if ($sisaPenalty <= 0.0) {
                if (in_array((string) $arrear->STATUS_REC, ['A', 'PENDING'], true)) {
                    $arrear->update([
                        'STATUS_REC' => 'S',
                        'UPDATED_AT' => $now,
                    ]);
                }
                continue;
            }

            $bayarNow = min($remainingPay, $sisaPenalty);
            $remainingPay -= $bayarNow;

            $diskonNow = min($remainingDisc, max(0.0, $sisaPenalty - $bayarNow));
            $remainingDisc -= $diskonNow;

            if ($bayarNow <= 0.0 && $diskonNow <= 0.0) {
                continue;
            }

            $newPaid = (float) $arrear->PAID_PENALTY + $bayarNow;
            $newWoff = (float) $arrear->WOFF_PENALTY + $diskonNow;
            $isSettled = ($newPaid + $newWoff) >= (float) $arrear->PAST_DUE_PENALTY;

            $arrear->update([
                'END_DATE' => $now->format('Y-m-d'),
                'PAID_PENALTY' => $newPaid,
                'WOFF_PENALTY' => $newWoff,
                'STATUS_REC' => $isSettled ? ($newWoff > 0.0 ? 'D' : 'S') : 'A',
                'UPDATED_AT' => $now,
            ]);
        }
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
