<?php

namespace App\Http\PaymentV2\Pelunasan;

use App\Http\Controllers\Repositories\TasksLogging\TasksRepository;
use App\Http\PaymentV2\Arrears\S_ArrearsV2;
use App\Http\PaymentV2\CreditLedger\S_CreditLedgerV2;
use App\Http\PaymentV2\Kwitansi\S_KwitansiV2;
use App\Http\PaymentV2\StateLog\S_PaymentStateLogV2;
use App\Http\Resources\R_KwitansiPelunasan;
use App\Models\M_Branch;
use App\Models\M_Credit;
use App\Models\M_CreditSchedule;
use App\Models\M_Customer;
use App\Models\M_Kwitansi;
use App\Models\M_KwitansiDetailPelunasan;
use App\Models\M_Payment;
use App\Models\M_PaymentDetail;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

class S_PelunasanV2
{
    public function __construct(
        protected R_PelunasanV2 $repository,
        protected S_KwitansiV2 $kwitansiService,
        protected S_ArrearsV2 $arrearsService,
        protected S_CreditLedgerV2 $creditLedger,
        protected TasksRepository $taskslogging,
        protected S_PaymentStateLogV2 $stateLog
    ) {}

    public function getSummary(string $loanNumber): array
    {
        return $this->repository->getSummary($loanNumber);
    }

    public function processPayment(Request $request)
    {
        $check = $request->only([
            'BAYAR_POKOK',
            'BAYAR_BUNGA',
            'BAYAR_PINALTI',
            'BAYAR_DENDA',
            'DISKON_POKOK',
            'DISKON_PINALTI',
            'DISKON_BUNGA',
            'DISKON_DENDA',
        ]);

        if (array_sum(array_map('floatval', $check)) == 0.0) {
            throw new Exception('Parameter Pelunasan Kosong');
        }

        $loanNumber = (string) $request->LOAN_NUMBER;
        $this->kwitansiService->ensureNoPendingTransaction($loanNumber);

        $noInv = generateCodeKwitansi($request, 'kwitansi', 'NO_TRANSAKSI', 'INV');
        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->firstOrFail();
        $customer = M_Customer::where('CUST_CODE', $credit->CUST_CODE)->firstOrFail();

        if (!M_Kwitansi::where('NO_TRANSAKSI', $noInv)->exists()) {
            $this->kwitansiService->savePelunasanKwitansi($request, $customer, $noInv);
            $this->kwitansiService->buildPelunasanKwitansiDetails($request, $loanNumber, $noInv);

            if ((float) ($request->DISKON_POKOK ?? 0) > 0) {
                $this->creditLedger->ensureBlacklisted($credit, $noInv);
            }
        }

        $schedulesSnapshot = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)->orderBy('PAYMENT_DATE', 'asc')->get();
        $arrearsSnapshot = $this->arrearsService->getByLoan($loanNumber);
        $this->stateLog->capture(
            $noInv,
            $loanNumber,
            'pelunasan',
            $credit,
            $schedulesSnapshot,
            $arrearsSnapshot,
            $request->user()->id ?? null
        );

        M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->where(fn($q) => $q->where('PAID_FLAG', '!=', 'PAID')->orWhereNull('PAID_FLAG'))
            ->update(['PAID_FLAG' => 'PENDING']);

        $this->arrearsService->markAllPendingByLoan($loanNumber);

        $kwitansi = M_Kwitansi::with([
            'branch:ID,NAME',
            'attachment:payment_id,file_attach',
            'print_log:ID,COUNT',
            'kwitansi_pelunasan_detail',
        ])->where('NO_TRANSAKSI', $noInv)->firstOrFail();
        
        $message = "A/n {$kwitansi->NAMA} Nominal " . number_format((float) $kwitansi->JUMLAH_UANG);
        $this->taskslogging->create($request, 'Pelunasan', 'repayment', $noInv, 'PENDING', "Pelunasan {$message}");

        return new R_KwitansiPelunasan($kwitansi);
    }

    public function execute(Request $request, string $loanNumber, string $noInv, string $status): void
    {
        $loanNumber = (string) $loanNumber;
        $details = M_KwitansiDetailPelunasan::where(['no_invoice' => $noInv, 'loan_number' => $loanNumber])->get();
        $kwitansi = M_Kwitansi::where('NO_TRANSAKSI', $noInv)->first();
        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->firstOrFail();

        $branchCode = $kwitansi
            ? (M_Branch::find($kwitansi->BRANCH_CODE)?->CODE_NUMBER ?? '')
            : (M_Branch::find($request->cabang ?? $request->user()->branch_id)?->CODE_NUMBER ?? '');

        $schedulesByDate = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)->get()->keyBy('PAYMENT_DATE');
        $arrearsByDate = $this->arrearsService->getByLoan($loanNumber)->keyBy('START_DATE');
        $schedulesBuffer = [];
        $paymentsBuffer = [];
        $paymentDetailsBuffer = [];
        $now = Carbon::now('Asia/Jakarta');

        if ($kwitansi && ((float) $kwitansi->PINALTY_PELUNASAN != 0.0 || (float) $kwitansi->DISKON_PINALTY_PELUNASAN != 0.0)) {
            $uid = Uuid::uuid7()->toString();

            M_Payment::create([
                'ID' => $uid,
                'ACC_KEY' => 'Bayar Pelunasan Pinalty',
                'STTS_RCRD' => $status,
                'NO_TRX' => $noInv,
                'PAYMENT_METHOD' => $kwitansi->METODE_PEMBAYARAN ?? $request->payment_method,
                'INVOICE' => $noInv,
                'BRANCH' => $branchCode,
                'LOAN_NUM' => $loanNumber,
                'ENTRY_DATE' => $now,
                'TITLE' => 'Bayar Pelunasan Pinalty',
                'ORIGINAL_AMOUNT' => $kwitansi->PINALTY_PELUNASAN ?? 0,
                'END_DATE' => $now,
                'USER_ID' => $kwitansi->CREATED_BY ?? $request->user()->id,
                'AUTH_BY' => $request->user()->fullname ?? '',
                'AUTH_DATE' => $now,
            ]);

            if ((float) $kwitansi->PINALTY_PELUNASAN != 0.0) {
                $paymentDetailsBuffer[] = ['ID' => Uuid::uuid7()->toString(), 'PAYMENT_ID' => $uid, 'ACC_KEYS' => 'BAYAR PELUNASAN PINALTY', 'ORIGINAL_AMOUNT' => (float) $kwitansi->PINALTY_PELUNASAN];
            }
            if ((float) $kwitansi->DISKON_PINALTY_PELUNASAN != 0.0) {
                $paymentDetailsBuffer[] = ['ID' => Uuid::uuid7()->toString(), 'PAYMENT_ID' => $uid, 'ACC_KEYS' => 'BAYAR PELUNASAN DISKON PINALTY', 'ORIGINAL_AMOUNT' => (float) $kwitansi->DISKON_PINALTY_PELUNASAN];
            }
        }

        $ttlPokok = 0.0;
        $ttlBunga = 0.0;
        $ttlDenda = 0.0;
        $ttlDiscPokok = 0.0;
        $ttlDiscBunga = 0.0;
        $ttlDiscDenda = 0.0;

        foreach ($details as $res) {
            $uid = Uuid::uuid7()->toString();
            $originalAmount = (float) ($res['bayar_pokok'] ?? 0)
                + (float) ($res['bayar_bunga'] ?? 0)
                + (float) ($res['bayar_denda'] ?? 0)
                + (float) ($res['diskon_pokok'] ?? 0)
                + (float) ($res['diskon_bunga'] ?? 0)
                + (float) ($res['diskon_denda'] ?? 0);

            $paymentsBuffer[] = [
                'ID' => $uid,
                'ACC_KEY' => 'Pelunasan Angsuran Ke-' . ($res['angsuran_ke'] ?? ''),
                'STTS_RCRD' => $status,
                'NO_TRX' => $noInv,
                'PAYMENT_METHOD' => $kwitansi->METODE_PEMBAYARAN ?? $request->payment_method,
                'INVOICE' => $noInv,
                'BRANCH' => $branchCode,
                'LOAN_NUM' => (string) ($res['loan_number'] ?? $loanNumber),
                'ENTRY_DATE' => $now,
                'TITLE' => 'Angsuran Ke-' . ($res['angsuran_ke'] ?? ''),
                'ORIGINAL_AMOUNT' => $originalAmount,
                'START_DATE' => $res['tgl_angsuran'] ?? '',
                'END_DATE' => $now,
                'USER_ID' => $kwitansi->CREATED_BY ?? $request->user()->id,
                'AUTH_BY' => $request->user()->fullname ?? '',
                'AUTH_DATE' => $now,
            ];

            foreach (['BAYAR_POKOK', 'BAYAR_BUNGA', 'BAYAR_DENDA', 'DISKON_POKOK', 'DISKON_BUNGA', 'DISKON_DENDA'] as $type) {
                $amt = (float) ($res[strtolower($type)] ?? 0);
                if ($amt != 0.0) {
                    $paymentDetailsBuffer[] = ['ID' => Uuid::uuid7()->toString(), 'PAYMENT_ID' => $uid, 'ACC_KEYS' => $type, 'ORIGINAL_AMOUNT' => $amt];
                }
            }

            if ((float) ($res['installment'] ?? 0) != 0.0) {
                $schedule = $schedulesByDate->get($res['tgl_angsuran']);
                if ($schedule) {
                    $p = (float) $schedule->PAYMENT_VALUE_PRINCIPAL + (float) ($res['bayar_pokok'] ?? 0);
                    $i = (float) $schedule->PAYMENT_VALUE_INTEREST + (float) ($res['bayar_bunga'] ?? 0);
                    $dp = (float) $schedule->DISCOUNT_PRINCIPAL + (float) ($res['diskon_pokok'] ?? 0);
                    $di = (float) $schedule->DISCOUNT_INTEREST + (float) ($res['diskon_bunga'] ?? 0);
                    $ttlPay = $p + $i + $dp + $di;
                    $insuff = (float) $schedule->INSTALLMENT - $ttlPay;

                    $schedulesBuffer[] = array_merge($schedule->getAttributes(), [
                        'PAYMENT_VALUE_PRINCIPAL' => $p,
                        'PAYMENT_VALUE_INTEREST' => $i,
                        'DISCOUNT_PRINCIPAL' => $dp,
                        'DISCOUNT_INTEREST' => $di,
                        'PAID_FLAG' => 'PAID',
                        'INSUFFICIENT_PAYMENT' => $insuff == 0.0 ? 0 : $insuff,
                        'PAYMENT_VALUE' => $ttlPay,
                    ]);
                }
            }

            $this->arrearsService->applyPelunasanArrear($arrearsByDate->get($res['tgl_angsuran']), $res, $now);

            $ttlPokok += (float) ($res['bayar_pokok'] ?? 0);
            $ttlBunga += (float) ($res['bayar_bunga'] ?? 0);
            $ttlDenda += (float) ($res['bayar_denda'] ?? 0);
            $ttlDiscPokok += (float) ($res['diskon_pokok'] ?? 0);
            $ttlDiscBunga += (float) ($res['diskon_bunga'] ?? 0);
            $ttlDiscDenda += (float) ($res['diskon_denda'] ?? 0);
        }

        if (!empty($schedulesBuffer)) {
            M_CreditSchedule::upsert(
                $schedulesBuffer,
                ['ID'],
                [
                    'PAYMENT_VALUE_PRINCIPAL',
                    'PAYMENT_VALUE_INTEREST',
                    'DISCOUNT_PRINCIPAL',
                    'DISCOUNT_INTEREST',
                    'PAID_FLAG',
                    'INSUFFICIENT_PAYMENT',
                    'PAYMENT_VALUE',
                ]
            );
        }

        if (!empty($paymentsBuffer)) {
            M_Payment::insert($paymentsBuffer);
        }

        if (!empty($paymentDetailsBuffer)) {
            M_PaymentDetail::insert($paymentDetailsBuffer);
        }

        $this->creditLedger->applyPayment(
            $credit,
            $ttlPokok,
            $ttlBunga,
            $ttlDenda,
            $ttlDiscPokok,
            $ttlDiscBunga,
            $ttlDiscDenda,
            true,
            null,
            $noInv
        );
    }

    public function cancel(M_Kwitansi $kwitansi): void
    {
        $loanNumber = (string) $kwitansi->LOAN_NUMBER;
        $noInv = $kwitansi->NO_TRANSAKSI;

        $kwitansi->update(['STTS_PAYMENT' => 'CANCEL']);
        M_Payment::where('INVOICE', $noInv)->update(['STTS_RCRD' => 'CANCEL']);

        // Fast path: 1-row JSON snapshot restore (no calculateArrears() recalculation)
        if ($this->stateLog->restore($noInv, $loanNumber)) {
            return;
        }

        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->first();
        if ($credit) {
            $credit->update([
                'PINALTY_PELUNASAN' => max(0.0, (float) ($credit->PINALTY_PELUNASAN ?? 0) - (float) ($kwitansi->PINALTY_PELUNASAN ?? 0)),
                'DISKON_PINALTY_PELUNASAN' => max(0.0, (float) ($credit->DISKON_PINALTY_PELUNASAN ?? 0) - (float) ($kwitansi->DISKON_PINALTY_PELUNASAN ?? 0)),
            ]);
        }

        $details = M_KwitansiDetailPelunasan::where(['no_invoice' => $noInv, 'loan_number' => $loanNumber])->get();
        $schedulesByDate = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)->get()->keyBy('PAYMENT_DATE');
        $arrearsByDate = $this->arrearsService->getByLoan($loanNumber)->keyBy('START_DATE');
        $now = Carbon::now('Asia/Jakarta');

        $ttlPokok = 0.0;
        $ttlBunga = 0.0;
        $ttlDenda = 0.0;
        $ttlDiscPokok = 0.0;
        $ttlDiscBunga = 0.0;
        $ttlDiscDenda = 0.0;

        foreach ($details as $res) {
            if ((float) ($res['installment'] ?? 0) != 0.0) {
                $schedule = $schedulesByDate->get($res['tgl_angsuran']);
                if ($schedule) {
                    $schedule->update([
                        'PAYMENT_VALUE_PRINCIPAL' => max(0.0, (float) $schedule->PAYMENT_VALUE_PRINCIPAL - (float) ($res['bayar_pokok'] ?? 0)),
                        'PAYMENT_VALUE_INTEREST' => max(0.0, (float) $schedule->PAYMENT_VALUE_INTEREST - (float) ($res['bayar_bunga'] ?? 0)),
                        'DISCOUNT_PRINCIPAL' => max(0.0, (float) $schedule->DISCOUNT_PRINCIPAL - (float) ($res['diskon_pokok'] ?? 0)),
                        'DISCOUNT_INTEREST' => max(0.0, (float) $schedule->DISCOUNT_INTEREST - (float) ($res['diskon_bunga'] ?? 0)),
                        'PAYMENT_VALUE' => max(0.0, (float) $schedule->PAYMENT_VALUE - ((float) ($res['bayar_pokok'] ?? 0) + (float) ($res['bayar_bunga'] ?? 0) + (float) ($res['diskon_pokok'] ?? 0) + (float) ($res['diskon_bunga'] ?? 0))),
                        'PAID_FLAG' => '',
                    ]);
                }
            }

            if ((float) ($res['bayar_denda'] ?? 0) != 0.0 || (float) ($res['diskon_denda'] ?? 0) != 0.0) {
                $tgl = Carbon::parse($res['tgl_angsuran'])->format('Y-m-d');
                $arrear = $arrearsByDate->get($tgl);
                if ($arrear) {
                    $installment = (float) ($res['installment'] ?? 0);
                    $calcPenalty = $installment != 0.0 ? calculateArrears($installment, $tgl) : (float) ($res['denda'] ?? 0);

                    $arrear->update([
                        'PAST_DUE_PENALTY' => $calcPenalty,
                        'END_DATE' => $now->format('Y-m-d'),
                        'PAID_PCPL' => max(0.0, (float) $arrear->PAID_PCPL - (float) ($res['bayar_pokok'] ?? 0)),
                        'PAID_INT' => max(0.0, (float) $arrear->PAID_INT - (float) ($res['bayar_bunga'] ?? 0)),
                        'PAID_PENALTY' => max(0.0, (float) $arrear->PAID_PENALTY - (float) ($res['bayar_denda'] ?? 0)),
                        'WOFF_PCPL' => max(0.0, (float) $arrear->WOFF_PCPL - (float) ($res['diskon_pokok'] ?? 0)),
                        'WOFF_INT' => max(0.0, (float) $arrear->WOFF_INT - (float) ($res['diskon_bunga'] ?? 0)),
                        'WOFF_PENALTY' => max(0.0, (float) $arrear->WOFF_PENALTY - (float) ($res['diskon_denda'] ?? 0)),
                        'STATUS_REC' => 'A',
                        'UPDATED_AT' => $now,
                    ]);
                }
            }

            $ttlPokok += (float) ($res['bayar_pokok'] ?? 0);
            $ttlBunga += (float) ($res['bayar_bunga'] ?? 0);
            $ttlDenda += (float) ($res['bayar_denda'] ?? 0);
            $ttlDiscPokok += (float) ($res['diskon_pokok'] ?? 0);
            $ttlDiscBunga += (float) ($res['diskon_bunga'] ?? 0);
            $ttlDiscDenda += (float) ($res['diskon_denda'] ?? 0);
        }

        if ($credit) {
            $this->creditLedger->revertTotals($credit, $ttlPokok, $ttlBunga, $ttlDenda, $ttlDiscPokok, $ttlDiscBunga, $ttlDiscDenda);
        }
    }
}
