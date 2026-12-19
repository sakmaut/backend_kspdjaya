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
        $loanNumber = (string) $loanNumber;

        $sql = "
            SELECT
                MAX(a.ID) AS ID,
                a.LOAN_NUMBER,
                a.INSTALLMENT_COUNT,
                a.PAYMENT_DATE,
                a.PRINCIPAL,
                a.INTEREST,
                a.INSTALLMENT,
                COALESCE(ar.TOTAL_PENALTY, 0) AS PENALTY,
                DATE(b.ENTRY_DATE) AS tgl_byr,
                SUM(CASE WHEN c.ACC_KEYS = 'ANGSURAN_POKOK' THEN c.ORIGINAL_AMOUNT ELSE 0 END) AS bayar_pokok,
                SUM(CASE WHEN c.ACC_KEYS = 'ANGSURAN_BUNGA' THEN c.ORIGINAL_AMOUNT ELSE 0 END) AS bayar_bunga,
                SUM(CASE WHEN c.ACC_KEYS = 'BAYAR_DENDA' THEN c.ORIGINAL_AMOUNT ELSE 0 END) AS bayar_denda,
                CASE
                    WHEN MAX(DATE(b.ENTRY_DATE)) IS NOT NULL THEN GREATEST(0, DATEDIFF(MAX(DATE(b.ENTRY_DATE)), a.PAYMENT_DATE))
                    WHEN a.PAID_FLAG <> 'PAID' OR a.PAID_FLAG IS NULL THEN GREATEST(0, DATEDIFF(CURDATE(), a.PAYMENT_DATE))
                    ELSE 0
                END AS OD
            FROM credit_schedule a
            LEFT JOIN (
                SELECT
                    LOAN_NUMBER,
                    DATE(START_DATE) AS ARREAR_DATE,
                    SUM(COALESCE(PAST_DUE_PENALTY, 0)) AS TOTAL_PENALTY
                FROM arrears
                WHERE LOAN_NUMBER = ?
                GROUP BY LOAN_NUMBER, DATE(START_DATE)
            ) ar
                ON ar.LOAN_NUMBER = a.LOAN_NUMBER
                AND ar.ARREAR_DATE = a.PAYMENT_DATE
            LEFT JOIN payment b
                ON b.LOAN_NUM = a.LOAN_NUMBER
                AND DATE(b.START_DATE) = a.PAYMENT_DATE
                AND b.STTS_RCRD = 'PAID'
            LEFT JOIN payment_detail c
                ON c.PAYMENT_ID = b.ID
            WHERE a.LOAN_NUMBER = ?
            GROUP BY
                a.LOAN_NUMBER,
                a.INSTALLMENT_COUNT,
                a.PAYMENT_DATE,
                a.PRINCIPAL,
                a.INTEREST,
                a.INSTALLMENT,
                a.PAID_FLAG,
                ar.TOTAL_PENALTY,
                DATE(b.ENTRY_DATE)
            ORDER BY a.INSTALLMENT_COUNT ASC, DATE(b.ENTRY_DATE) ASC
        ";

        return DB::select($sql, [$loanNumber, $loanNumber]);
    }

    public function getTotalPrincipal(string $loanNumber): float
    {
        return (float) M_CreditSchedule::where('LOAN_NUMBER', (string) $loanNumber)->sum('PRINCIPAL');
    }
}
