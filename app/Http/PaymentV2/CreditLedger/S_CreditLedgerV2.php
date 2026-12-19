<?php

namespace App\Http\PaymentV2\CreditLedger;

use App\Enums\CreditStatus;
use App\Models\M_Arrears;
use App\Models\M_CrBlacklist;
use App\Models\M_Credit;
use App\Models\M_CreditSchedule;
use App\Models\M_Customer;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * Shared ledger service for M_Credit totals, global statuses (AC/PT/BL/CL), and M_CrBlacklist.
 */
class S_CreditLedgerV2
{
    public function applyPayment(
        M_Credit $credit,
        float $paidPrincipal,
        float $paidInterest,
        float $paidPenalty,
        float $discountPrincipal = 0,
        float $discountInterest = 0,
        float $discountPenalty = 0,
        bool $isFullyPaid = false,
        ?float $overrideInterestOri = null,
        ?string $invoiceNo = null
    ): void {
        $statusRec = $credit->STATUS_REC;
        $status = $credit->STATUS;

        if ($isFullyPaid) {
            $statusRec = CreditStatus::resolvePayoffStatus($discountPrincipal);
            $status = CreditStatus::STATUS_DONE;
        }

        $payload = [
            'STATUS_REC' => $statusRec,
            'STATUS' => $status,
            'PAID_PRINCIPAL' => (float) $credit->PAID_PRINCIPAL + $paidPrincipal,
            'PAID_INTEREST' => (float) $credit->PAID_INTEREST + $paidInterest,
            'PAID_PENALTY' => (float) $credit->PAID_PENALTY + $paidPenalty,
            'DISCOUNT_PRINCIPAL' => (float) $credit->DISCOUNT_PRINCIPAL + $discountPrincipal,
            'DISCOUNT_INTEREST' => (float) $credit->DISCOUNT_INTEREST + $discountInterest,
            'DISCOUNT_PENALTY' => (float) $credit->DISCOUNT_PENALTY + $discountPenalty,
        ];

        if ($overrideInterestOri !== null) {
            $payload['INTRST_ORI'] = $overrideInterestOri;
        }

        if ($isFullyPaid) {
            $payload['END_DATE'] = Carbon::now('Asia/Jakarta');
        }

        $credit->update($payload);

        if (CreditStatus::shouldBlacklist($statusRec)) {
            $this->ensureBlacklisted($credit, $invoiceNo);
        }
    }

    public function refreshInstallmentStatus(string $loanNumber): void
    {
        $loanNumber = (string) $loanNumber;
        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->first();
        if (!$credit) {
            return;
        }

        $this->closeZeroBalanceArrears($loanNumber);

        $unpaidSchedules = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->where(fn($q) => $q->whereNull('PAID_FLAG')->orWhere('PAID_FLAG', '!=', 'PAID'))
            ->count();

        $activeArrears = $this->countActiveArrearsWithBalance($loanNumber);

        $isDone = ($unpaidSchedules === 0 && $activeArrears === 0);

        $credit->update([
            'STATUS' => $isDone ? CreditStatus::STATUS_DONE : CreditStatus::STATUS_ACTIVE,
            'STATUS_REC' => $isDone ? CreditStatus::REC_CLOSED : CreditStatus::REC_ACTIVE,
        ]);
    }

    public function isLoanFullySettled(M_Credit $credit, float $addedPrincipal = 0, float $addedInterest = 0): bool
    {
        $loanNumber = (string) $credit->LOAN_NUMBER;
        $this->closeZeroBalanceArrears($loanNumber);

        $unpaidSchedules = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->where(fn($q) => $q->whereNull('PAID_FLAG')->orWhere('PAID_FLAG', '!=', 'PAID'))
            ->count();

        $activeArrears = $this->countActiveArrearsWithBalance($loanNumber);

        $totalOriginal = (float) $credit->PCPL_ORI + (float) $credit->INTRST_ORI;
        $totalPaid = (float) $credit->PAID_PRINCIPAL + (float) $credit->PAID_INTEREST + $addedPrincipal + $addedInterest;

        return $totalOriginal <= $totalPaid && $unpaidSchedules === 0 && $activeArrears === 0;
    }

    protected function countActiveArrearsWithBalance(string $loanNumber): int
    {
        return M_Arrears::where('LOAN_NUMBER', $loanNumber)
            ->whereIn('STATUS_REC', ['A', 'PENDING'])
            ->whereRaw('(COALESCE(PAST_DUE_PENALTY, 0) - COALESCE(PAID_PENALTY, 0) - COALESCE(WOFF_PENALTY, 0)) > 0')
            ->count();
    }

    protected function closeZeroBalanceArrears(string $loanNumber): void
    {
        M_Arrears::where('LOAN_NUMBER', $loanNumber)
            ->whereIn('STATUS_REC', ['A', 'PENDING'])
            ->whereRaw('(COALESCE(PAST_DUE_PENALTY, 0) - COALESCE(PAID_PENALTY, 0) - COALESCE(WOFF_PENALTY, 0)) <= 0')
            ->update([
                'STATUS_REC' => 'S',
                'UPDATED_AT' => Carbon::now('Asia/Jakarta'),
            ]);
    }

    public function revertTotals(
        M_Credit $credit,
        float $paidPrincipal,
        float $paidInterest,
        float $paidPenalty,
        float $discountPrincipal = 0,
        float $discountInterest = 0,
        float $discountPenalty = 0,
        ?int $modUserId = null
    ): void {
        $payload = [
            'STATUS_REC' => CreditStatus::REC_ACTIVE,
            'STATUS' => CreditStatus::STATUS_ACTIVE,
            'PAID_PRINCIPAL' => max(0.0, (float) $credit->PAID_PRINCIPAL - $paidPrincipal),
            'PAID_INTEREST' => max(0.0, (float) $credit->PAID_INTEREST - $paidInterest),
            'PAID_PENALTY' => max(0.0, (float) $credit->PAID_PENALTY - $paidPenalty),
            'DISCOUNT_PRINCIPAL' => max(0.0, (float) $credit->DISCOUNT_PRINCIPAL - $discountPrincipal),
            'DISCOUNT_INTEREST' => max(0.0, (float) $credit->DISCOUNT_INTEREST - $discountInterest),
            'DISCOUNT_PENALTY' => max(0.0, (float) $credit->DISCOUNT_PENALTY - $discountPenalty),
            'MOD_DATE' => Carbon::now('Asia/Jakarta'),
        ];

        if ($modUserId !== null) {
            $payload['MOD_USER'] = $modUserId;
        }

        $credit->update($payload);
    }

    /**
     * Bulk update credit_schedule rows in a single SQL UPDATE ... CASE WHEN query.
     * Safe even when credit_schedule.ID lacks a PRIMARY KEY / UNIQUE index (unlike upsert()).
     */
    public function bulkUpdateSchedules(array $rows, array $columns): void
    {
        if (empty($rows) || empty($columns)) {
            return;
        }

        $ids = [];
        $bindings = [];
        $setClauses = [];

        foreach ($columns as $col) {
            $cases = [];
            foreach ($rows as $row) {
                $id = (string) $row['ID'];
                $cases[] = 'WHEN ? THEN ?';
                $bindings[] = $id;
                $bindings[] = $row[$col] ?? null;
            }
            $setClauses[] = "`{$col}` = CASE `ID` " . implode(' ', $cases) . ' END';
        }

        foreach ($rows as $row) {
            $ids[] = (string) $row['ID'];
        }
        $ids = array_values(array_unique($ids));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        foreach ($ids as $id) {
            $bindings[] = $id;
        }

        $sql = 'UPDATE `credit_schedule` SET ' . implode(', ', $setClauses) . " WHERE `ID` IN ({$placeholders})";
        DB::update($sql, $bindings);
    }

    public function ensureBlacklisted(M_Credit $credit, ?string $invoiceNo = null): void
    {
        if (empty($credit->CUST_CODE)) {
            return;
        }

        if (M_CrBlacklist::where('LOAN_NUMBER', (string) $credit->LOAN_NUMBER)->exists()) {
            return;
        }

        $customer = M_Customer::where('CUST_CODE', $credit->CUST_CODE)->first();
        if (!$customer) {
            return;
        }

        M_CrBlacklist::create([
            'ID' => Uuid::uuid7()->toString(),
            'LOAN_NUMBER' => (string) $credit->LOAN_NUMBER,
            'KTP' => $customer->ID_NUMBER ?? null,
            'KK' => $customer->KK_NUMBER ?? null,
            'PERSON' => 'SYSTEM',
            'DATE_ADD' => Carbon::now('Asia/Jakarta'),
            'NOTE' => 'BL Pelunasan/Diskon Pokok' . ($invoiceNo ? " No Transaksi: {$invoiceNo}" : ''),
        ]);
    }
}
