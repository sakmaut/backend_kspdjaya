<?php

namespace App\Http\PaymentV2\Arrears;

use App\Models\M_Arrears;
use Illuminate\Support\Collection;

class R_ArrearsV2
{
    public function getByLoan(string $loanNumber, ?array $statuses = null): Collection
    {
        $query = M_Arrears::where('LOAN_NUMBER', (string) $loanNumber)->orderBy('START_DATE', 'ASC');

        if (!empty($statuses)) {
            $query->whereIn('STATUS_REC', $statuses);
        }

        return $query->get();
    }

    public function getByLoansKeyed(array $loanNumbers): Collection
    {
        $loans = array_values(array_unique(array_map('strval', $loanNumbers)));

        return M_Arrears::whereIn('LOAN_NUMBER', $loans)
            ->get()
            ->keyBy(fn($a) => $a->LOAN_NUMBER . '|' . $a->START_DATE);
    }

    public function markPending(string $loanNumber, array $dates): void
    {
        if (empty($dates)) {
            return;
        }

        M_Arrears::where('LOAN_NUMBER', (string) $loanNumber)
            ->whereIn('START_DATE', array_values(array_unique($dates)))
            ->where('STATUS_REC', 'A')
            ->update(['STATUS_REC' => 'PENDING']);
    }

    public function markAllPendingByLoan(string $loanNumber): void
    {
        M_Arrears::where('LOAN_NUMBER', (string) $loanNumber)
            ->where('STATUS_REC', 'A')
            ->update(['STATUS_REC' => 'PENDING']);
    }

    public function getPendingByDatesKeyed(string $loanNumber, array $dates): Collection
    {
        return M_Arrears::where('LOAN_NUMBER', (string) $loanNumber)
            ->whereIn('START_DATE', $dates)
            ->where('STATUS_REC', 'PENDING')
            ->get()
            ->keyBy('START_DATE');
    }
}
