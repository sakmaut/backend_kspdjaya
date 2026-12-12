<?php

namespace App\Http\PaymentV2\BungaMenurun;

use App\Http\Controllers\Payment\Model\M_ArrearsBefore;
use App\Http\Controllers\Payment\Model\M_CreditScheduleBefore;
use App\Http\Controllers\Payment\Service\S_ArrearsBefore;
use App\Http\Controllers\Payment\Service\S_CreditBefore;
use App\Http\Controllers\Payment\Service\S_CreditScheduleBefore;
use App\Http\Controllers\Repositories\TasksLogging\TasksRepository;
use App\Http\PaymentV2\Arrears\S_ArrearsV2;
use App\Http\PaymentV2\CreditLedger\S_CreditLedgerV2;
use App\Http\PaymentV2\Kwitansi\S_KwitansiV2;
use App\Http\Resources\R_Kwitansi;
use App\Models\M_Arrears;
use App\Models\M_Credit;
use App\Models\M_CreditSchedule;
use App\Models\M_Kwitansi;
use App\Models\M_Payment;
use App\Models\M_PaymentDetail;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Ramsey\Uuid\Uuid;

class S_BungaMenurunV2
{
    public function __construct(
        protected R_BungaMenurunV2 $repository,
        protected S_KwitansiV2 $kwitansiService,
        protected S_ArrearsV2 $arrearsService,
        protected S_CreditLedgerV2 $creditLedger,
        protected TasksRepository $taskslogging,
        protected S_CreditBefore $s_creditBefore,
        protected S_CreditScheduleBefore $s_creditScheduleBefore,
        protected S_ArrearsBefore $s_arrearsBefore
    ) {}

    public function resolveRate(M_Credit $credit): float
    {
        return $this->repository->resolveRate($credit);
    }

    public function recalculateMonthlyInterest(float $remainingPrincipal, float $rate): float
    {
        if ($remainingPrincipal <= 0) {
            return 0.0;
        }

        $raw = round($remainingPrincipal * $rate, 2);
        return (float) (ceil($raw / 1000) * 1000);
    }

    public function processPayment(Request $request)
    {
        $check = $request->only([
            'BAYAR_POKOK',
            'BAYAR_BUNGA',
            'BAYAR_DENDA',
            'DENDA',
            'DISKON_POKOK',
            'DISKON_BUNGA',
            'DISKON_DENDA',
        ]);

        if (array_sum(array_map('floatval', $check)) == 0.0) {
            throw new Exception('Parameter Is 0');
        }

        $kwitansi = $this->kwitansiService->createPokokSebagian($request);
        $metode = trim((string) ($kwitansi->METODE_PEMBAYARAN ?? ''));
        if ($metode === '') {
            throw new Exception('METODE PEMBAYARAN KOSONG!!');
        }

        $loanNumber = (string) $request->LOAN_NUMBER;
        $noInv = $kwitansi->NO_TRANSAKSI;
        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->firstOrFail();

        $schedules = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->orderBy('PAYMENT_DATE', 'asc')
            ->get();
        $arrears = $this->arrearsService->getByLoan($loanNumber);

        $this->captureSnapshot($credit, $schedules, $arrears, $noInv);

        $allocations = $this->buildAllocation($request, $credit, $schedules, $arrears);
        $this->kwitansiService->insertPelunasanDetails($loanNumber, $noInv, $allocations);

        $isCash = strtolower($metode) === 'cash';
        $userName = $request->user()->fullname ?? '';

        if (checkPosition($request) && $isCash) {
            $this->taskslogging->create(
                $request,
                "Pembayaran Cash Bunga Menurun {$userName}",
                'request_payment',
                $noInv,
                'PENDING',
                'Pembayaran Cash Bunga Menurun'
            );
        }

        if (filter_var($request->FLAG_DISKON, FILTER_VALIDATE_BOOLEAN)) {
            $this->taskslogging->create(
                $request,
                'Diskon Pembayaran Cash Bunga Menurun',
                'request_payment',
                $noInv,
                'PENDING',
                'Diskon Pembayaran Cash Bunga Menurun'
            );
        }

        if ($kwitansi->STTS_PAYMENT === 'PAID') {
            $this->execute($request, $kwitansi);
        } else {
            $this->markPendingFromAllocations($loanNumber, $allocations);
        }

        return new R_Kwitansi($kwitansi);
    }

    public function execute(Request $request, M_Kwitansi $kwitansiRef): void
    {
        $loanNumber = (string) ($request->LOAN_NUMBER ?? $kwitansiRef->LOAN_NUMBER);
        $noTransaksi = $kwitansiRef->NO_TRANSAKSI;

        $kwitansi = M_Kwitansi::with(['kwitansi_pelunasan_detail', 'branch:ID,CODE,CODE_NUMBER'])
            ->where('LOAN_NUMBER', $loanNumber)
            ->where('NO_TRANSAKSI', $noTransaksi)
            ->first();

        if (!$kwitansi) {
            return;
        }

        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->firstOrFail();
        $details = collect($kwitansi->kwitansi_pelunasan_detail);

        $schedulesByKey = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->get()
            ->keyBy(fn($s) => (int) $s->INSTALLMENT_COUNT . '|' . Carbon::parse($s->PAYMENT_DATE)->format('Y-m-d'));

        $activeArrears = $this->arrearsService->getByLoan($loanNumber, ['A', 'PENDING']);

        $paymentsBuffer = [];
        $paymentDetailsBuffer = [];
        $today = date('Y-m-d');

        foreach ($details as $detail) {
            $detailDate = Carbon::parse($detail['tgl_angsuran'])->format('Y-m-d');
            $schedule = $schedulesByKey->get((int) $detail['angsuran_ke'] . '|' . $detailDate);
            if (!$schedule) {
                throw new Exception("Credit schedule not found for angsuran ke-{$detail['angsuran_ke']}");
            }

            $this->applyDetail(
                $request,
                $schedule,
                null,
                $detail,
                $kwitansi,
                $today,
                $paymentsBuffer,
                $paymentDetailsBuffer
            );
        }

        if (!empty($paymentsBuffer)) {
            M_Payment::insert($paymentsBuffer);
        }

        if (!empty($paymentDetailsBuffer)) {
            M_PaymentDetail::insert($paymentDetailsBuffer);
        }

        $totalPokok = (float) ($request->BAYAR_POKOK ?: $details->sum(fn($d) => (float) $d['bayar_pokok']));
        $totalBunga = (float) ($request->BAYAR_BUNGA ?: $details->sum(fn($d) => (float) $d['bayar_bunga']));
        $totalDenda = (float) ($request->BAYAR_DENDA ?: $details->sum(fn($d) => (float) $d['bayar_denda']));
        $discPokok = (float) ($request->DISKON_POKOK ?: $details->sum(fn($d) => (float) $d['diskon_pokok']));
        $discBunga = (float) ($request->DISKON_BUNGA ?: $details->sum(fn($d) => (float) $d['diskon_bunga']));
        $discDenda = (float) ($request->DISKON_DENDA ?: $details->sum(fn($d) => (float) $d['diskon_denda']));

        // Distribute penalty & discount FIFO across all active/pending arrears
        // (handles mismatched START_DATE vs PAYMENT_DATE and duplicate START_DATE rows)
        $this->arrearsService->distributeDecliningPenalties($activeArrears, $totalDenda, $discDenda);

        $isDiscountMode = filter_var($request->FLAG_DISKON, FILTER_VALIDATE_BOOLEAN)
            || strtoupper((string) $kwitansi->DISKON_FLAG) === 'YA'
            || $discPokok > 0;

        $totalScheduleInterest = (float) M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)->sum('INTEREST');
        $isFullyPaid = $isDiscountMode || $this->creditLedger->isLoanFullySettled($credit);

        $this->creditLedger->applyPayment(
            $credit,
            $totalPokok,
            $totalBunga,
            $totalDenda,
            $discPokok,
            $discBunga,
            $discDenda,
            $isFullyPaid,
            $totalScheduleInterest,
            $noTransaksi
        );
    }

    public function cancel(M_Kwitansi $kwitansi): void
    {
        $loanNumber = (string) $kwitansi->LOAN_NUMBER;
        $noInv = $kwitansi->NO_TRANSAKSI;

        M_Kwitansi::where('LOAN_NUMBER', $loanNumber)
            ->whereRaw("NO_TRANSAKSI LIKE 'INV-%'")
            ->whereRaw('RIGHT(NO_TRANSAKSI, 9) >= RIGHT(?, 9)', [$noInv])
            ->update(['STTS_PAYMENT' => 'CANCEL']);

        M_Payment::where('LOAN_NUM', $loanNumber)
            ->whereRaw("INVOICE LIKE 'INV-%'")
            ->whereRaw('RIGHT(INVOICE, 9) >= RIGHT(?, 9)', [$noInv])
            ->update(['STTS_RCRD' => 'CANCEL']);

        $scheduleBefore = $this->s_creditScheduleBefore->getDataCreditSchedule($loanNumber, $noInv);
        $arrearsBefore = $this->s_arrearsBefore->getDataArrears($noInv);
        $creditBefore = $this->s_creditBefore->getDataCredit($loanNumber, $noInv);

        if ($creditBefore) {
            M_Credit::where('LOAN_NUMBER', $loanNumber)->update([
                'STATUS_REC' => 'AC',
                'STATUS' => 'A',
                'INTRST_ORI' => $creditBefore->INTRST_ORI,
                'PAID_PRINCIPAL' => $creditBefore->PAID_PRINCIPAL,
                'PAID_INTEREST' => $creditBefore->PAID_INTEREST,
                'PAID_PENALTY' => $creditBefore->PAID_PENALTY,
                'DISCOUNT_PRINCIPAL' => $creditBefore->DISCOUNT_PRINCIPAL,
                'DISCOUNT_INTEREST' => $creditBefore->DISCOUNT_INTEREST,
                'DISCOUNT_PENALTY' => $creditBefore->DISCOUNT_PENALTY,
            ]);
        }

        M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)->delete();
        $scheduleRestoreRows = [];
        foreach ($scheduleBefore as $value) {
            $scheduleRestoreRows[] = [
                'ID' => Uuid::uuid7()->toString(),
                'LOAN_NUMBER' => $value['LOAN_NUMBER'],
                'INSTALLMENT_COUNT' => $value['INSTALLMENT_COUNT'],
                'PAYMENT_DATE' => $value['PAYMENT_DATE'],
                'PRINCIPAL' => $value['PRINCIPAL'] ?? 0,
                'INTEREST' => $value['INTEREST'] ?? 0,
                'INSTALLMENT' => $value['INSTALLMENT'] ?? 0,
                'PRINCIPAL_REMAINS' => $value['PRINCIPAL_REMAINS'] ?? 0,
                'PAYMENT_VALUE_PRINCIPAL' => $value['PAYMENT_VALUE_PRINCIPAL'] ?? 0,
                'PAYMENT_VALUE_INTEREST' => $value['PAYMENT_VALUE_INTEREST'] ?? 0,
                'DISCOUNT_PRINCIPAL' => $value['DISCOUNT_PRINCIPAL'] ?? 0,
                'DISCOUNT_INTEREST' => $value['DISCOUNT_INTEREST'] ?? 0,
                'INSUFFICIENT_PAYMENT' => $value['INSUFFICIENT_PAYMENT'] ?? 0,
                'PAYMENT_VALUE' => $value['PAYMENT_VALUE'] ?? 0,
                'PAID_FLAG' => $value['PAID_FLAG'],
            ];
        }
        if (!empty($scheduleRestoreRows)) {
            M_CreditSchedule::insert($scheduleRestoreRows);
        }

        M_Arrears::where('LOAN_NUMBER', $loanNumber)->delete();
        $arrearsRestoreRows = [];
        foreach ($arrearsBefore as $details) {
            $arrearsRestoreRows[] = [
                'ID' => Uuid::uuid7()->toString(),
                'STATUS_REC' => $details['STATUS_REC'],
                'LOAN_NUMBER' => $details['LOAN_NUMBER'],
                'START_DATE' => $details['START_DATE'],
                'END_DATE' => $details['END_DATE'],
                'PAST_DUE_PCPL' => $details['PAST_DUE_PCPL'],
                'PAST_DUE_INTRST' => $details['PAST_DUE_INTRST'],
                'PAST_DUE_PENALTY' => $details['PAST_DUE_PENALTY'],
                'PAID_PCPL' => $details['PAID_PCPL'],
                'PAID_INT' => $details['PAID_INT'],
                'PAID_PENALTY' => $details['PAID_PENALTY'],
                'WOFF_PCPL' => $details['WOFF_PCPL'],
                'WOFF_INT' => $details['WOFF_INT'],
                'WOFF_PENALTY' => $details['WOFF_PENALTY'],
                'PENALTY_RATE' => $details['PENALTY_RATE'],
                'TRNS_CODE' => $details['TRNS_CODE'],
                'CREATED_AT' => $details['CREATED_AT'],
                'UPDATED_AT' => $details['UPDATED_AT'],
            ];
        }
        if (!empty($arrearsRestoreRows)) {
            M_Arrears::insert($arrearsRestoreRows);
        }
    }

    public function buildAllocation(
        Request $request,
        M_Credit $credit,
        Collection $creditSchedules,
        Collection $arrearsList
    ): array {
        $isDiscountMode = filter_var($request->FLAG_DISKON, FILTER_VALIDATE_BOOLEAN);
        $paymentBunga = (float) ($request->BAYAR_BUNGA ?? 0);
        $paymentPokok = (float) ($request->BAYAR_POKOK ?? 0);
        $paymentDenda = (float) ($request->BAYAR_DENDA ?? 0);
        $discountPokok = (float) ($request->DISKON_POKOK ?? 0);
        $discountDenda = (float) ($request->DISKON_DENDA ?? 0);

        $rate = $this->resolveRate($credit);
        $rows = [];
        $remainingInterestPay = $paymentBunga;

        foreach ($creditSchedules as $schedule) {
            $isPaid = strtoupper((string) $schedule->PAID_FLAG) === 'PAID';
            $principal = (float) $schedule->PRINCIPAL;
            $interest = (float) $schedule->INTEREST;
            $paidInterest = (float) ($schedule->PAYMENT_VALUE_INTEREST ?? 0);

            if ($isPaid) {
                $rows[] = [
                    'ID' => $schedule->ID,
                    'INSTALLMENT_COUNT' => $schedule->INSTALLMENT_COUNT,
                    'PAYMENT_DATE' => $schedule->PAYMENT_DATE,
                    'PRINCIPAL' => $principal,
                    'INTEREST' => $interest,
                    'INSTALLMENT' => $principal + $interest,
                    'BAYAR_BUNGA' => 0.0,
                    'BAYAR_POKOK' => 0.0,
                    'BAYAR_DENDA' => 0.0,
                    'DISKON_BUNGA' => 0.0,
                    'DISKON_POKOK' => 0.0,
                    'DISKON_DENDA' => 0.0,
                    '_IS_PAID' => true,
                    '_PAID_INTEREST_BEFORE' => $paidInterest,
                ];
                continue;
            }

            $unpaidInterest = max(0.0, $interest - $paidInterest);
            $paidNow = min($remainingInterestPay, $unpaidInterest);
            $remainingInterestPay -= $paidNow;

            $discountInterest = ($isDiscountMode && $paymentBunga > 0)
                ? max(0.0, $unpaidInterest - $paidNow)
                : 0.0;

            $rows[] = [
                'ID' => $schedule->ID,
                'INSTALLMENT_COUNT' => $schedule->INSTALLMENT_COUNT,
                'PAYMENT_DATE' => $schedule->PAYMENT_DATE,
                'PRINCIPAL' => $principal,
                'INTEREST' => $interest,
                'INSTALLMENT' => $principal + $interest,
                'BAYAR_BUNGA' => $paidNow,
                'BAYAR_POKOK' => 0.0,
                'BAYAR_DENDA' => 0.0,
                'DISKON_BUNGA' => $discountInterest,
                'DISKON_POKOK' => 0.0,
                'DISKON_DENDA' => 0.0,
                '_IS_PAID' => false,
                '_PAID_INTEREST_BEFORE' => $paidInterest,
            ];
        }

        $maxIndex = $this->findMaxInstallmentIndex($rows);

        if ($paymentPokok > 0 && $maxIndex !== null) {
            $targetIndex = $this->findPrincipalTargetIndex($rows, $maxIndex);
            $this->allocatePrincipal($rows, $targetIndex, $maxIndex, $paymentPokok, $paymentBunga, $rate, $isDiscountMode);
        }

        if ($isDiscountMode && $discountPokok > 0 && $maxIndex !== null) {
            $lastPrincipal = (float) $rows[$maxIndex]['PRINCIPAL'];
            $rows[$maxIndex]['DISKON_POKOK'] = min($discountPokok, $lastPrincipal);
        }

        $this->allocateArrears($rows, $arrearsList, $paymentDenda, $isDiscountMode ? $discountDenda : 0.0);

        foreach ($rows as $i => $row) {
            $rows[$i]['INSTALLMENT'] = (float) $row['PRINCIPAL'] + (float) $row['INTEREST'];
            unset($rows[$i]['_IS_PAID'], $rows[$i]['_PAID_INTEREST_BEFORE']);
        }

        return $rows;
    }

    protected function captureSnapshot(M_Credit $credit, $schedules, $arrears, string $noInv): void
    {
        $createdBy = request()->user()->id ?? null;

        $scheduleRows = [];
        foreach ($schedules as $data) {
            $scheduleRows[] = [
                'ID' => Uuid::uuid7()->toString(),
                'NO_INVOICE' => $noInv,
                'LOAN_NUMBER' => $data->LOAN_NUMBER ?? '',
                'INSTALLMENT_COUNT' => $data->INSTALLMENT_COUNT ?? 0,
                'PAYMENT_DATE' => $data->PAYMENT_DATE ?? null,
                'PRINCIPAL' => $data->PRINCIPAL ?? 0,
                'INTEREST' => $data->INTEREST ?? 0,
                'INSTALLMENT' => $data->INSTALLMENT ?? 0,
                'PRINCIPAL_REMAINS' => $data->PRINCIPAL_REMAINS ?? 0,
                'PAYMENT_VALUE_PRINCIPAL' => $data->PAYMENT_VALUE_PRINCIPAL ?? 0,
                'PAYMENT_VALUE_INTEREST' => $data->PAYMENT_VALUE_INTEREST ?? 0,
                'DISCOUNT_PRINCIPAL' => $data->DISCOUNT_PRINCIPAL ?? 0,
                'DISCOUNT_INTEREST' => $data->DISCOUNT_INTEREST ?? 0,
                'INSUFFICIENT_PAYMENT' => $data->INSUFFICIENT_PAYMENT ?? 0,
                'PAYMENT_VALUE' => $data->PAYMENT_VALUE ?? 0,
                'PAID_FLAG' => $data->PAID_FLAG ?? '',
                'CREATED_BY' => $createdBy,
            ];
        }
        if (!empty($scheduleRows)) {
            M_CreditScheduleBefore::insert($scheduleRows);
        }

        $arrearRows = [];
        foreach ($arrears as $data) {
            $arrearRows[] = [
                'ID' => Uuid::uuid7()->toString(),
                'NO_INVOICE' => $noInv,
                'STATUS_REC' => $data->STATUS_REC,
                'LOAN_NUMBER' => $data->LOAN_NUMBER,
                'START_DATE' => $data->START_DATE,
                'END_DATE' => $data->END_DATE,
                'PAST_DUE_PCPL' => $data->PAST_DUE_PCPL,
                'PAST_DUE_INTRST' => $data->PAST_DUE_INTRST,
                'PAST_DUE_PENALTY' => $data->PAST_DUE_PENALTY,
                'PAID_PCPL' => $data->PAID_PCPL,
                'PAID_INT' => $data->PAID_INT,
                'PAID_PENALTY' => $data->PAID_PENALTY,
                'WOFF_PCPL' => $data->WOFF_PCPL,
                'WOFF_INT' => $data->WOFF_INT,
                'WOFF_PENALTY' => $data->WOFF_PENALTY,
                'PENALTY_RATE' => $data->PENALTY_RATE,
                'TRNS_CODE' => $data->TRNS_CODE,
                'CREATED_AT' => $data->CREATED_AT,
                'UPDATED_AT' => $data->UPDATED_AT,
            ];
        }
        if (!empty($arrearRows)) {
            M_ArrearsBefore::insert($arrearRows);
        }

        $this->s_creditBefore->created($credit, $noInv);
    }

    protected function markPendingFromAllocations(string $loanNumber, array $allocations): void
    {
        $scheduleDates = [];
        $arrearDates = [];

        foreach ($allocations as $item) {
            $tgl = Carbon::parse($item['PAYMENT_DATE'])->format('Y-m-d');
            if (($item['BAYAR_POKOK'] ?? 0) > 0 || ($item['BAYAR_BUNGA'] ?? 0) > 0) {
                $scheduleDates[] = $tgl;
            }
            if (($item['BAYAR_DENDA'] ?? 0) > 0 || ($item['DISKON_DENDA'] ?? 0) > 0) {
                $arrearDates[] = $tgl;
            }
        }

        if (!empty($scheduleDates)) {
            M_CreditSchedule::where('LOAN_NUMBER', (string) $loanNumber)
                ->whereIn('PAYMENT_DATE', array_values(array_unique($scheduleDates)))
                ->where('PAID_FLAG', '!=', 'PAID')
                ->update(['PAID_FLAG' => 'PENDING']);
        }

        $this->arrearsService->markPending($loanNumber, $arrearDates);
    }

    protected function applyDetail(
        Request $request,
        M_CreditSchedule $schedule,
        ?M_Arrears $arrear,
        $detail,
        M_Kwitansi $kwitansi,
        string $today,
        array &$paymentsBuffer,
        array &$paymentDetailsBuffer
    ): void {
        $principalDetail = (float) $detail['principal'];
        $interestDetail = (float) $detail['interest'];
        $paidPrincipal = (float) $detail['bayar_pokok'];
        $paidInterest = (float) $detail['bayar_bunga'];
        $paidArrears = (float) $detail['bayar_denda'];
        $installmentValue = (float) $detail['installment'];
        $discPrincipal = (float) $detail['diskon_pokok'];
        $discInterest = (float) $detail['diskon_bunga'];
        $discArrears = (float) $detail['diskon_denda'];

        $totalInterest = (float) $schedule->PAYMENT_VALUE_INTEREST + $paidInterest;
        $totalPrincipal = (float) $schedule->PAYMENT_VALUE_PRINCIPAL + $paidPrincipal;
        $totalPaid = $totalPrincipal + $totalInterest + $discPrincipal + $discInterest;

        $isPastDue = strtotime((string) $schedule->PAYMENT_DATE) < strtotime($today);

        $fields = [
            'PRINCIPAL' => $principalDetail,
            'INTEREST' => $interestDetail,
            'INSTALLMENT' => $installmentValue,
            'PAYMENT_VALUE_PRINCIPAL' => $totalPrincipal,
            'PAYMENT_VALUE_INTEREST' => $totalInterest,
            'DISCOUNT_PRINCIPAL' => $discPrincipal,
            'DISCOUNT_INTEREST' => $discInterest,
        ];

        if (!$isPastDue) {
            $fields['PRINCIPAL_REMAINS'] = $principalDetail;
        }

        $insufficient = max(0.0, $installmentValue - $totalPaid);
        if ($totalPaid > 0 || $insufficient == 0.0) {
            $fields['INSUFFICIENT_PAYMENT'] = $insufficient;
            $fields['PAYMENT_VALUE'] = $totalPaid;
            $fields['PAID_FLAG'] = $insufficient == 0.0 ? 'PAID' : '';
        }

        $schedule->update($fields);

        $this->arrearsService->applyDecliningArrear(
            $arrear,
            $paidPrincipal,
            $paidInterest,
            $paidArrears,
            $discPrincipal,
            $discInterest,
            $discArrears
        );

        if ($totalPaid > 0 || $insufficient == 0.0) {
            $uid = Uuid::uuid7()->toString();
            $paymentsBuffer[] = [
                'ID' => $uid,
                'ACC_KEY' => 'angsuran',
                'STTS_RCRD' => 'PAID',
                'INVOICE' => $kwitansi->NO_TRANSAKSI ?? '',
                'NO_TRX' => $request->uid ?? '',
                'PAYMENT_METHOD' => $kwitansi->METODE_PEMBAYARAN ?? '',
                'BRANCH' => $kwitansi->branch['CODE_NUMBER'] ?? '',
                'LOAN_NUM' => (string) ($request->LOAN_NUMBER ?? $kwitansi->LOAN_NUMBER),
                'VALUE_DATE' => null,
                'ENTRY_DATE' => now(),
                'SUSPENSION_PENALTY_FLAG' => $request->penangguhan_denda ?? '',
                'TITLE' => 'Pembayaran Pokok Sebagian',
                'ORIGINAL_AMOUNT' => $paidPrincipal + $paidInterest + $paidArrears,
                'OS_AMOUNT' => 0,
                'START_DATE' => $detail['tgl_angsuran'] ?? null,
                'END_DATE' => now(),
                'USER_ID' => $kwitansi->CREATED_BY ?? $request->user()->id,
                'AUTH_BY' => $request->user()->fullname ?? '',
                'AUTH_DATE' => now(),
                'ARREARS_ID' => '',
            ];

            if ($paidPrincipal != 0.0) {
                $paymentDetailsBuffer[] = ['ID' => Uuid::uuid7()->toString(), 'PAYMENT_ID' => $uid, 'ACC_KEYS' => 'ANGSURAN_POKOK', 'ORIGINAL_AMOUNT' => $paidPrincipal];
            }
            if ($paidInterest != 0.0) {
                $paymentDetailsBuffer[] = ['ID' => Uuid::uuid7()->toString(), 'PAYMENT_ID' => $uid, 'ACC_KEYS' => 'ANGSURAN_BUNGA', 'ORIGINAL_AMOUNT' => $paidInterest];
            }
            if ($paidArrears != 0.0) {
                $paymentDetailsBuffer[] = ['ID' => Uuid::uuid7()->toString(), 'PAYMENT_ID' => $uid, 'ACC_KEYS' => 'BAYAR_DENDA', 'ORIGINAL_AMOUNT' => $paidArrears];
            }
        }
    }

    protected function findMaxInstallmentIndex(array $rows): ?int
    {
        $maxIndex = null;
        foreach ($rows as $index => $row) {
            if ($maxIndex === null || $row['INSTALLMENT_COUNT'] > $rows[$maxIndex]['INSTALLMENT_COUNT']) {
                $maxIndex = $index;
            }
        }
        return $maxIndex;
    }

    protected function findPrincipalTargetIndex(array $rows, int $maxIndex): int
    {
        $currentMonth = date('m');
        $currentYear = date('Y');
        $firstUnpaidIndex = null;

        foreach ($rows as $index => $row) {
            if ($row['_IS_PAID']) {
                continue;
            }
            if ($firstUnpaidIndex === null) {
                $firstUnpaidIndex = $index;
            }
            $rowMonth = date('m', strtotime((string) $row['PAYMENT_DATE']));
            $rowYear = date('Y', strtotime((string) $row['PAYMENT_DATE']));
            if ($rowMonth === $currentMonth && $rowYear === $currentYear) {
                return $index;
            }
        }

        return $firstUnpaidIndex ?? $maxIndex;
    }

    protected function allocatePrincipal(
        array &$rows,
        int $targetIndex,
        int $maxIndex,
        float $paymentPokok,
        float $paymentBunga,
        float $rate,
        bool $isDiscountMode
    ): void {
        if ($targetIndex === $maxIndex) {
            $rows[$maxIndex]['PRINCIPAL'] = max((float) $rows[$maxIndex]['PRINCIPAL'], $paymentPokok);
            $rows[$maxIndex]['BAYAR_POKOK'] = $paymentPokok;
            return;
        }

        $rows[$targetIndex]['PRINCIPAL'] += $paymentPokok;
        $rows[$targetIndex]['BAYAR_POKOK'] = $paymentPokok;
        $rows[$maxIndex]['PRINCIPAL'] = max(0.0, (float) $rows[$maxIndex]['PRINCIPAL'] - $paymentPokok);

        if ($isDiscountMode) {
            return;
        }

        $newInterest = $this->recalculateMonthlyInterest((float) $rows[$maxIndex]['PRINCIPAL'], $rate);
        $minCount = $rows[$targetIndex]['INSTALLMENT_COUNT'];
        $remainingInterestPay = $paymentBunga;

        foreach ($rows as $index => $row) {
            if ($row['_IS_PAID']) {
                continue;
            }
            if (
                $row['INSTALLMENT_COUNT'] > $minCount
                && (float) $row['_PAID_INTEREST_BEFORE'] === 0.0
                && (float) $row['BAYAR_BUNGA'] === 0.0
            ) {
                $rows[$index]['INTEREST'] = $newInterest;
            }

            $unpaidInterest = max(0.0, (float) $rows[$index]['INTEREST'] - (float) $row['_PAID_INTEREST_BEFORE']);
            $paidNow = min($remainingInterestPay, $unpaidInterest);
            $remainingInterestPay -= $paidNow;
            $rows[$index]['BAYAR_BUNGA'] = $paidNow;
        }
    }

    protected function allocateArrears(
        array &$rows,
        Collection $arrearsList,
        float $paymentDenda,
        float $discountDenda
    ): void {
        $remainingPay = $paymentDenda;
        $remainingDisc = $discountDenda;

        foreach ($arrearsList as $arrear) {
            if (in_array(strtoupper((string) ($arrear->STATUS_REC ?? '')), ['S', 'D', 'PENDING'], true)) {
                continue;
            }

            $sisaPenalty = (float) ($arrear->PAST_DUE_PENALTY ?? 0)
                - (float) ($arrear->PAID_PENALTY ?? 0)
                - (float) ($arrear->WOFF_PENALTY ?? 0);

            if ($sisaPenalty <= 0) {
                continue;
            }

            $bayarNow = min($remainingPay, $sisaPenalty);
            $remainingPay -= $bayarNow;

            $diskonNow = min($remainingDisc, max(0.0, $sisaPenalty - $bayarNow));
            $remainingDisc -= $diskonNow;

            $arrearsDate = date('Y-m-d', strtotime((string) $arrear->START_DATE));
            $foundIndex = null;

            foreach ($rows as $i => $row) {
                if (date('Y-m-d', strtotime((string) $row['PAYMENT_DATE'])) === $arrearsDate) {
                    $foundIndex = $i;
                    break;
                }
            }

            if ($foundIndex === null) {
                foreach ($rows as $i => $row) {
                    if ((float) $row['PRINCIPAL'] > 0 || (float) $row['INTEREST'] > 0) {
                        $foundIndex = $i;
                        break;
                    }
                }
            }

            if ($foundIndex !== null) {
                $rows[$foundIndex]['BAYAR_DENDA'] += $bayarNow;
                $rows[$foundIndex]['DISKON_DENDA'] += $diskonNow;
            }

            if ($remainingPay <= 0 && $remainingDisc <= 0) {
                break;
            }
        }
    }
}
