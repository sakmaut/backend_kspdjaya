<?php

namespace App\Http\PaymentV2\Payment;

use App\Models\M_Credit;
use App\Models\M_CreditSchedule;
use Illuminate\Support\Collection;

class R_PaymentV2
{
    public function getCreditsByLoansKeyed(array $loanNumbers): Collection
    {
        $loans = array_values(array_unique(array_map('strval', $loanNumbers)));

        return M_Credit::whereIn('LOAN_NUMBER', $loans)->get()->keyBy('LOAN_NUMBER');
    }

    public function getSchedulesByLoansKeyed(array $loanNumbers): Collection
    {
        $loans = array_values(array_unique(array_map('strval', $loanNumbers)));

        return M_CreditSchedule::whereIn('LOAN_NUMBER', $loans)
            ->get()
            ->keyBy(fn($s) => $s->LOAN_NUMBER . '|' . $s->PAYMENT_DATE);
    }

    public function markSchedulesPending(string $loanNumber, array $dates): void
    {
        if (empty($dates)) {
            return;
        }

        M_CreditSchedule::where('LOAN_NUMBER', (string) $loanNumber)
            ->whereIn('PAYMENT_DATE', array_values(array_unique($dates)))
            ->update(['PAID_FLAG' => 'PENDING']);
    }

    public function revertPendingSchedules(string $loanNumber, array $dates): void
    {
        if (empty($dates)) {
            return;
        }

        M_CreditSchedule::where('LOAN_NUMBER', (string) $loanNumber)
            ->whereIn('PAYMENT_DATE', array_values(array_unique($dates)))
            ->where('PAID_FLAG', 'PENDING')
            ->update(['PAID_FLAG' => '']);
    }
}
