<?php

namespace App\Http\PaymentV2;

use App\Http\Resources\R_Kwitansi;
use App\Models\M_Credit;
use App\Models\M_Kwitansi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Unified repository queries for PaymentV2 (pelunasan inquiry & cancel list).
 */
class R_PaymentV2
{
    public function getCancelList(Request $request)
    {
        $status = $request->query('status');
        $statuses = !empty($status) ? [$status] : ['WAITING CANCEL', 'CANCEL'];

        $query = M_Kwitansi::with('users')
            ->whereIn('STTS_PAYMENT', $statuses)
            ->orderBy('CREATED_AT', 'desc');

        if (!empty($request->query('notrx'))) {
            $query->where('NO_TRANSAKSI', 'like', '%' . $request->query('notrx') . '%');
        }
        if (!empty($request->query('no_kontrak'))) {
            $query->where('LOAN_NUMBER', 'like', '%' . $request->query('no_kontrak') . '%');
        }
        if (!empty($request->query('nama'))) {
            $query->where('NAMA', 'like', '%' . $request->query('nama') . '%');
        }

        $limit = (int) ($request->query('limit', 50));

        return R_Kwitansi::collection($query->limit($limit)->get());
    }
    /**
     * Return payoff summary for either bunga_menurun or regular/flat credit.
     *
     * @return array<int, array<string, float>>
     */
    public function getPelunasanSummary(string $loanNumber): array
    {
        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->firstOrFail();

        if (strtolower((string) $credit->CREDIT_TYPE) === 'bunga_menurun') {
            return $this->getDecliningSummary($loanNumber);
        }

        return $this->getRegularSummary($loanNumber);
    }

    protected function getDecliningSummary(string $loanNumber): array
    {
        $today = date('Y-m-d');

        $query = "
            SELECT
                COALESCE(a.PCPL_ORI - COALESCE(a.PAID_PRINCIPAL, 0), 0) AS SISA_POKOK,
                COALESCE(b.INT_ARR, 0) AS TUNGGAKAN_BUNGA,
                COALESCE(e.TUNGGAKAN_DENDA, 0) AS TUNGGAKAN_DENDA,
                COALESCE(e.DENDA_TOTAL, 0) AS DENDA,
                COALESCE(d.DISC_BUNGA, 0) AS DISC_BUNGA
            FROM credit a
            LEFT JOIN (
                SELECT
                    cs.LOAN_NUMBER,
                    SUM(COALESCE(cs.INTEREST, 0)) - SUM(COALESCE(cs.PAYMENT_VALUE_INTEREST, 0)) AS INT_ARR
                FROM credit_schedule cs
                WHERE cs.LOAN_NUMBER = ?
                    AND (
                        cs.PAYMENT_DATE < DATE_ADD(CURDATE(), INTERVAL 1 MONTH)
                        OR (
                            NOT EXISTS (
                                SELECT 1 FROM credit_schedule x
                                WHERE x.LOAN_NUMBER = cs.LOAN_NUMBER
                                AND x.PAYMENT_DATE < DATE_ADD(CURDATE(), INTERVAL 1 MONTH)
                            )
                            AND cs.PAYMENT_DATE < DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 1 MONTH), INTERVAL 1 DAY)
                        )
                    )
                GROUP BY cs.LOAN_NUMBER
            ) b ON b.LOAN_NUMBER = a.LOAN_NUMBER
            LEFT JOIN (
                SELECT
                    LOAN_NUMBER,
                    COALESCE(SUM(INTEREST), 0) AS DISC_BUNGA
                FROM credit_schedule
                WHERE LOAN_NUMBER = ?
                    AND PAYMENT_DATE > (
                        SELECT COALESCE(
                            MIN(PAYMENT_DATE),
                            (SELECT MAX(PAYMENT_DATE) FROM credit_schedule WHERE LOAN_NUMBER = ? AND PAYMENT_DATE < ?)
                        )
                        FROM credit_schedule
                        WHERE LOAN_NUMBER = ? AND PAYMENT_DATE > ?
                    )
                GROUP BY LOAN_NUMBER
            ) d ON d.LOAN_NUMBER = a.LOAN_NUMBER
            LEFT JOIN (
                SELECT
                    LOAN_NUMBER,
                    SUM(CASE WHEN STATUS_REC <> 'A' THEN COALESCE(PAST_DUE_PENALTY, 0) ELSE 0 END)
                        - SUM(CASE WHEN STATUS_REC <> 'A' THEN COALESCE(PAID_PENALTY, 0) ELSE 0 END) AS TUNGGAKAN_DENDA,
                    SUM(COALESCE(PAST_DUE_PENALTY, 0)) - SUM(COALESCE(PAID_PENALTY, 0)) AS DENDA_TOTAL
                FROM arrears
                WHERE LOAN_NUMBER = ? AND STATUS_REC != 'PENDING'
                GROUP BY LOAN_NUMBER
            ) e ON e.LOAN_NUMBER = a.LOAN_NUMBER
            WHERE a.LOAN_NUMBER = ?
        ";

        $rows = DB::select($query, [
            $loanNumber,
            $loanNumber,
            $loanNumber,
            $today,
            $loanNumber,
            $today,
            $loanNumber,
            $loanNumber,
        ]);

        return array_map(fn($item) => [
            'SISA_POKOK' => round((float) $item->SISA_POKOK, 2),
            'TUNGGAKAN_BUNGA' => round((float) $item->TUNGGAKAN_BUNGA, 2),
            'TUNGGAKAN_DENDA' => round((float) $item->TUNGGAKAN_DENDA, 2),
            'DENDA' => round((float) $item->DENDA, 2),
            'DISC_BUNGA' => round((float) $item->DISC_BUNGA, 2),
        ], $rows);
    }

    protected function getRegularSummary(string $loanNumber): array
    {
        $penaltyRate = 5;

        $query = "
            SELECT
                (a.PCPL_ORI - COALESCE(a.PAID_PRINCIPAL, 0)) AS SISA_POKOK,
                b.INT_ARR AS TUNGGAKAN_BUNGA,
                e.TUNGGAKAN_DENDA AS TUNGGAKAN_DENDA,
                e.DENDA_TOTAL AS DENDA,
                ((? / 100) * (a.PCPL_ORI - COALESCE(a.PAID_PRINCIPAL, 0))) AS PINALTI,
                d.DISC_BUNGA
            FROM credit a
            LEFT JOIN (
                SELECT
                    LOAN_NUMBER,
                    SUM(COALESCE(INTEREST, 0)) - SUM(COALESCE(PAYMENT_VALUE_INTEREST, 0)) AS INT_ARR
                FROM credit_schedule
                WHERE LOAN_NUMBER = ?
                    AND PAYMENT_DATE <= (
                        SELECT COALESCE(
                            MIN(PAYMENT_DATE),
                            (SELECT MAX(PAYMENT_DATE) FROM credit_schedule WHERE LOAN_NUMBER = ? AND PAYMENT_DATE < NOW())
                        )
                        FROM credit_schedule
                        WHERE LOAN_NUMBER = ? AND PAYMENT_DATE > NOW()
                    )
                GROUP BY LOAN_NUMBER
            ) b ON b.LOAN_NUMBER = a.LOAN_NUMBER
            LEFT JOIN (
                SELECT
                    LOAN_NUMBER,
                    COALESCE(SUM(INTEREST), 0) AS DISC_BUNGA
                FROM credit_schedule
                WHERE LOAN_NUMBER = ?
                    AND PAYMENT_DATE > (
                        SELECT COALESCE(
                            MIN(PAYMENT_DATE),
                            (SELECT MAX(PAYMENT_DATE) FROM credit_schedule WHERE LOAN_NUMBER = ? AND PAYMENT_DATE < NOW())
                        )
                        FROM credit_schedule
                        WHERE LOAN_NUMBER = ? AND PAYMENT_DATE > NOW()
                    )
                GROUP BY LOAN_NUMBER
            ) d ON d.LOAN_NUMBER = a.LOAN_NUMBER
            LEFT JOIN (
                SELECT
                    LOAN_NUMBER,
                    SUM(CASE WHEN STATUS_REC <> 'A' THEN COALESCE(PAST_DUE_PENALTY, 0) ELSE 0 END)
                        - SUM(CASE WHEN STATUS_REC <> 'A' THEN COALESCE(PAID_PENALTY, 0) ELSE 0 END) AS TUNGGAKAN_DENDA,
                    SUM(COALESCE(PAST_DUE_PENALTY, 0)) - SUM(COALESCE(PAID_PENALTY, 0)) AS DENDA_TOTAL
                FROM arrears
                WHERE LOAN_NUMBER = ? AND STATUS_REC != 'PENDING'
                GROUP BY LOAN_NUMBER
            ) e ON e.LOAN_NUMBER = a.LOAN_NUMBER
            WHERE a.LOAN_NUMBER = ?
        ";

        $rows = DB::select($query, [
            $penaltyRate,
            $loanNumber,
            $loanNumber,
            $loanNumber,
            $loanNumber,
            $loanNumber,
            $loanNumber,
            $loanNumber,
            $loanNumber,
        ]);

        return array_map(fn($item) => [
            'SISA_POKOK' => round((float) $item->SISA_POKOK, 2),
            'TUNGGAKAN_BUNGA' => round((float) $item->TUNGGAKAN_BUNGA, 2),
            'TUNGGAKAN_DENDA' => round((float) $item->TUNGGAKAN_DENDA, 2),
            'DENDA' => round((float) $item->DENDA, 2),
            'PINALTI' => round((float) $item->PINALTI, 2),
            'DISC_BUNGA' => round((float) $item->DISC_BUNGA, 2),
        ], $rows);
    }
}
