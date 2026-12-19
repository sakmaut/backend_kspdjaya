<?php

namespace App\Http\PaymentV2\StateLog;

use App\Models\M_Arrears;
use App\Models\M_Credit;
use App\Models\M_CreditSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Ramsey\Uuid\Uuid;

/**
 * Single-row JSON snapshot log for fast & exact payment rollback across all PaymentV2 types.
 */
class S_PaymentStateLogV2
{
    public function capture(
        string $noInvoice,
        string $loanNumber,
        string $paymentType,
        M_Credit $credit,
        Collection $schedules,
        Collection $arrears,
        mixed $createdBy = null
    ): void {
        M_PaymentStateLogV2::create([
            'id' => Uuid::uuid7()->toString(),
            'no_invoice' => $noInvoice,
            'loan_number' => (string) $loanNumber,
            'payment_type' => $paymentType,
            'before_state' => [
                'credit' => $credit->getAttributes(),
                'schedules' => $schedules->map(fn($s) => $s->getAttributes())->values()->all(),
                'arrears' => $arrears->map(fn($a) => $a->getAttributes())->values()->all(),
            ],
            'status' => 'APPLIED',
            'created_by' => $createdBy !== null ? (string) $createdBy : null,
            'created_at' => Carbon::now('Asia/Jakarta'),
        ]);
    }

    /**
     * Restore exact credit, schedule, and arrears state from snapshot.
     * Returns true if a snapshot existed and was restored; false if caller should use legacy fallback.
     */
    public function restore(string $noInvoice, string $loanNumber): bool
    {
        $loanNumber = (string) $loanNumber;
        $log = M_PaymentStateLogV2::where('no_invoice', $noInvoice)
            ->where('loan_number', $loanNumber)
            ->where('status', 'APPLIED')
            ->first();

        if (!$log || empty($log->before_state)) {
            return false;
        }

        $state = $log->before_state;

        if (!empty($state['credit'])) {
            $creditData = $state['credit'];
            unset($creditData['ID'], $creditData['LOAN_NUMBER']);
            M_Credit::where('LOAN_NUMBER', $loanNumber)->update($creditData);
        }

        if (array_key_exists('schedules', $state)) {
            M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)->delete();
            if (!empty($state['schedules'])) {
                $rows = array_map(function ($row) {
                    if (empty($row['ID'])) {
                        $row['ID'] = Uuid::uuid7()->toString();
                    }
                    return $row;
                }, $state['schedules']);
                M_CreditSchedule::insert($rows);
            }
        }

        if (array_key_exists('arrears', $state)) {
            M_Arrears::where('LOAN_NUMBER', $loanNumber)->delete();
            if (!empty($state['arrears'])) {
                $rows = array_map(function ($row) {
                    if (empty($row['ID'])) {
                        $row['ID'] = Uuid::uuid7()->toString();
                    }
                    return $row;
                }, $state['arrears']);
                M_Arrears::insert($rows);
            }
        }

        $log->update([
            'status' => 'REVERTED',
            'reverted_at' => Carbon::now('Asia/Jakarta'),
        ]);

        return true;
    }
}
