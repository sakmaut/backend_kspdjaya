<?php

namespace App\Http\Report\StrukturCredit;

use App\Models\M_Credit;
use App\Models\M_CreditSchedule;
use Illuminate\Support\Facades\DB;

class R_StrukturCredit
{
    public function findCreditWithCustomer(string $loanNumber): ?M_Credit
    {
        return M_Credit::with(['customer:CUST_CODE,NAME'])
            ->where('LOAN_NUMBER', (string) $loanNumber)
            ->first();
    }

    public function getRegularDetails(string $loanNumber): array
    {
        return DB::select('CALL inquiry_details(?)', [(string) $loanNumber]);
    }

    public function getDecliningDetails(string $loanNumber): array
    {
        return DB::select('CALL inquiry_details_bunga_menurun(?)', [(string) $loanNumber]);
    }

    public function getTotalPrincipal(string $loanNumber): float
    {
        return (float) M_CreditSchedule::where('LOAN_NUMBER', (string) $loanNumber)->sum('PRINCIPAL');
    }
}
