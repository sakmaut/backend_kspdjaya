<?php

namespace App\Http\PaymentV2\Payment;

use App\Http\Controllers\Repositories\TasksLogging\TasksRepository;
use App\Http\PaymentV2\Arrears\S_ArrearsV2;
use App\Http\PaymentV2\BungaMenurun\S_BungaMenurunV2;
use App\Http\PaymentV2\CreditLedger\S_CreditLedgerV2;
use App\Http\PaymentV2\Kwitansi\S_KwitansiV2;
use App\Http\PaymentV2\Pelunasan\S_PelunasanV2;
use App\Http\PaymentV2\StateLog\S_PaymentStateLogV2;
use App\Http\Resources\R_Kwitansi;
use App\Models\M_Arrears;
use App\Models\M_Branch;
use App\Models\M_Credit;
use App\Models\M_CreditSchedule;
use App\Models\M_Kwitansi;
use App\Models\M_KwitansiDetailPelunasan;
use App\Models\M_KwitansiStructurDetail;
use App\Models\M_Payment;
use App\Models\M_PaymentDetail;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

/**
 * Payment V2 orchestrator for regular angsuran, unified approval, and unified cancel.
 */
class S_PaymentV2
{
    public function __construct(
        protected R_PaymentV2 $repository,
        protected S_KwitansiV2 $kwitansiService,
        protected S_ArrearsV2 $arrearsService,
        protected S_CreditLedgerV2 $creditLedger,
        protected S_BungaMenurunV2 $bungaMenurunService,
        protected S_PelunasanV2 $pelunasanService,
        protected TasksRepository $taskslogging,
        protected S_PaymentStateLogV2 $stateLog
    ) {}

    public function storeAngsuran(Request $request)
    {
        $loanNumbersToCheck = collect($request->struktur ?? [])
            ->pluck('loan_number')
            ->filter()
            ->push($request->no_facility)
            ->filter()
            ->map(fn($v) => (string) $v)
            ->unique();

        foreach ($loanNumbersToCheck as $loanToCheck) {
            $this->kwitansiService->ensureNoPendingTransaction($loanToCheck);
        }

        $noInv = generateCodeKwitansi($request, 'kwitansi', 'NO_TRANSAKSI', 'INV');
        $branchId = $request->cabang ?? $request->user()->branch_id;
        $branch = M_Branch::findOrFail($branchId);
        $isCash = strtolower((string) $request->payment_method) === 'cash';
        $isCollector = $this->isCollectorPosition($request);
        $isDiscount = strtolower((string) $request->bayar_dengan_diskon) === 'ya';

        $this->kwitansiService->saveAngsuranKwitansi($request, $noInv, $isCollector);

        if (isset($request->struktur) && is_array($request->struktur) && !empty($request->struktur)) {
            $rows = $request->struktur;
            $this->kwitansiService->saveAngsuranStructureDetails($noInv, $rows, $isDiscount);

            $this->captureAngsuranSnapshots($noInv, $rows, $request->user()->id ?? null);

            if ($isCash && !$isDiscount && !$isCollector) {
                $this->executeInstallmentBatch($rows, $request, $branch, $noInv);
            } else {
                $this->markPendingInstallments($rows, $isDiscount);
            }
        }

        $data = M_Kwitansi::with('users')->where('NO_TRANSAKSI', $noInv)->firstOrFail();
        $message = "A/n {$data->NAMA} Nominal " . number_format((float) $data->JUMLAH_UANG);

        if (!$isCash) {
            $this->taskslogging->create($request, 'Pembayaran Transfer', 'payment', $noInv, 'PENDING', "Transfer {$message}");
        } elseif ($isDiscount) {
            $this->taskslogging->create($request, 'Permintaan Diskon', 'request_discount', $noInv, 'PENDING', "Permintaan Diskon {$message}");
        } elseif ($isCollector) {
            $fullname = $data->users->fullname ?? '';
            $this->taskslogging->create($request, "Pembayaran Cash {$fullname}", 'request_payment', $noInv, 'PENDING', "Pembayaran Cash {$message}");
        }

        return new R_Kwitansi($data);
    }

    public function approve(Request $request): void
    {
        $noInvoice = $request->no_invoice;
        $flag = $request->flag === 'yes' ? 'PAID' : 'REJECTED';
        $position = strtolower((string) $request->user()->position);

        $kwitansi = M_Kwitansi::where('NO_TRANSAKSI', $noInvoice)
            ->whereIn('STTS_PAYMENT', ['PENDING', 'WAITING CANCEL'])
            ->lockForUpdate()
            ->first();

        if (!$kwitansi) {
            return;
        }

        if ($kwitansi->STTS_PAYMENT === 'WAITING CANCEL') {
            $this->approveWaitingCancel($request, $kwitansi);
            return;
        }

        $loanNumber = (string) $kwitansi->LOAN_NUMBER;
        $branch = M_Branch::findOrFail($request->user()->branch_id);
        $request->merge(['payment_method' => 'transfer']);
        $typeLabel = $kwitansi->PAYMENT_TYPE === 'pelunasan' ? 'Pelunasan' : 'Angsuran';

        if ($request->flag === 'yes') {
            if ($kwitansi->PAYMENT_TYPE === 'pelunasan') {
                $this->pelunasanService->execute($request, $loanNumber, $noInvoice, 'PAID');
            } elseif ($kwitansi->PAYMENT_TYPE === 'pokok_sebagian') {
                $this->bungaMenurunService->execute($request, $kwitansi);
            } else {
                $details = M_KwitansiStructurDetail::where('no_invoice', $noInvoice)
                    ->orderBy('angsuran_ke', 'asc')
                    ->get();

                if ($details->isEmpty()) {
                    throw new Exception('Kwitansi Detail Not Found', 404);
                }

                $request->merge([
                    'approval' => 'approve',
                    'diskon_flag' => $kwitansi->DISKON_FLAG,
                ]);
                $this->executeInstallmentBatch($details->all(), $request, $branch, $noInvoice, true);
            }

            $kwitansi->update(['STTS_PAYMENT' => 'PAID']);
            $this->taskslogging->create($request, "{$typeLabel} Disetujui", 'payment', $noInvoice, $flag, $request->keterangan);
            return;
        }

        if ($position === 'admin') {
            $message = "A/n {$kwitansi->NAMA} Nominal : " . number_format((float) $kwitansi->JUMLAH_UANG) . " Keterangan Cancel ({$request->descr})";
            $this->taskslogging->create($request, 'Pembatalan Pembayaran', 'payment_cancel', $noInvoice, 'WAITING CANCEL', "Menunggu Pembatalan Pembayaran {$message}");
            $kwitansi->update(['STTS_PAYMENT' => 'WAITING CANCEL']);
            return;
        }

        $isPelunasanType = in_array($kwitansi->PAYMENT_TYPE, ['pelunasan', 'pokok_sebagian'], true);
        $detailModel = $isPelunasanType ? M_KwitansiDetailPelunasan::class : M_KwitansiStructurDetail::class;

        $details = $detailModel::where([
            'no_invoice' => $noInvoice,
            'loan_number' => $loanNumber,
        ])->orderBy('angsuran_ke', 'asc')->get();

        if ($details->isEmpty()) {
            throw new Exception('Kwitansi Detail Not Found', 404);
        }

        $dates = $details->map(fn($res) => Carbon::parse($res['tgl_angsuran'])->format('Y-m-d'))->unique()->values()->all();

        $this->repository->revertPendingSchedules($loanNumber, $dates);
        $this->arrearsService->restorePendingOnReject($loanNumber, $details, $dates, $isPelunasanType);

        $kwitansi->update(['STTS_PAYMENT' => $flag]);
        $this->taskslogging->create($request, "{$typeLabel} Ditolak", 'payment', $noInvoice, $flag, $request->keterangan);
    }

    public function cancel(Request $request): void
    {
        $request->validate([
            'no_invoice' => 'required|string',
            'flag' => 'in:yes,no',
        ]);

        $noInvoice = $request->no_invoice;
        $flag = $request->flag;

        $kwitansi = M_Kwitansi::where('NO_TRANSAKSI', $noInvoice)
            ->whereIn('STTS_PAYMENT', ['PAID', 'WAITING CANCEL'])
            ->lockForUpdate()
            ->first();

        if (!$kwitansi) {
            throw new Exception('Kwitansi Number Not Exist', 404);
        }

        $kwitansi->update(['STTS_PAYMENT' => 'WAITING CANCEL']);
        $setTitle = $kwitansi->PAYMENT_TYPE === 'pelunasan' ? 'Pembatalan Pelunasan' : 'Pembatalan Pembayaran';
        $message = "A/n {$kwitansi->NAMA} Nominal : " . number_format((float) $kwitansi->JUMLAH_UANG) . " Keterangan Cancel ({$request->descr})";

        $this->taskslogging->create($request, $setTitle, 'payment_cancel', $noInvoice, 'WAITING CANCEL', "Menunggu {$setTitle} {$message}");

        if (strtolower((string) $request->user()->position) !== 'ho' || empty($flag)) {
            return;
        }

        $type = $kwitansi->PAYMENT_TYPE === 'pelunasan' ? 'repayment_cancel' : 'payment_cancel';
        $title = $flag === 'yes' ? "{$setTitle} Disetujui" : "{$setTitle} Ditolak";
        $status = $flag === 'yes' ? 'APPROVE' : 'REJECTED';

        $this->taskslogging->create($request, $title, $type, $noInvoice, $status, "{$title} {$message} " . ($request->keterangan ?? ''));

        if (strtolower((string) $flag) !== 'yes') {
            $kwitansi->update(['STTS_PAYMENT' => 'PAID']);
            return;
        }

        if ($kwitansi->PAYMENT_TYPE === 'pelunasan') {
            $this->pelunasanService->cancel($kwitansi);
        } elseif ($kwitansi->PAYMENT_TYPE === 'pokok_sebagian') {
            $this->bungaMenurunService->cancel($kwitansi);
        } else {
            $this->cancelAngsuran($request, $kwitansi);
        }
    }

    protected function approveWaitingCancel(Request $request, M_Kwitansi $kwitansi): void
    {
        $noInvoice = $kwitansi->NO_TRANSAKSI;
        $isApproved = strtolower((string) $request->flag) === 'yes';
        $setTitle = $kwitansi->PAYMENT_TYPE === 'pelunasan' ? 'Pembatalan Pelunasan' : 'Pembatalan Pembayaran';
        $type = $kwitansi->PAYMENT_TYPE === 'pelunasan' ? 'repayment_cancel' : 'payment_cancel';
        $title = $isApproved ? "{$setTitle} Disetujui" : "{$setTitle} Ditolak";
        $status = $isApproved ? 'APPROVE' : 'REJECTED';
        $message = "A/n {$kwitansi->NAMA} Nominal : " . number_format((float) $kwitansi->JUMLAH_UANG);

        $this->taskslogging->create($request, $title, $type, $noInvoice, $status, "{$title} {$message} " . ($request->keterangan ?? ''));

        if (!$isApproved) {
            $kwitansi->update(['STTS_PAYMENT' => 'PAID']);
            return;
        }

        if ($kwitansi->PAYMENT_TYPE === 'pelunasan') {
            $this->pelunasanService->cancel($kwitansi);
        } elseif ($kwitansi->PAYMENT_TYPE === 'pokok_sebagian') {
            $this->bungaMenurunService->cancel($kwitansi);
        } else {
            $this->cancelAngsuran($request, $kwitansi);
        }
    }

    protected function markPendingInstallments(array $rows, bool $isDiscount): void
    {
        $byLoanSchedules = [];
        $byLoanArrears = [];

        foreach ($rows as $res) {
            $loanNumber = (string) $res['loan_number'];
            $tgl = Carbon::parse($res['tgl_angsuran'])->format('Y-m-d');

            if ($res['bayar_angsuran'] != 0 && $res['installment'] != 0) {
                $byLoanSchedules[$loanNumber][] = $tgl;
            }
            if ($res['bayar_denda'] != 0 || $isDiscount) {
                $byLoanArrears[$loanNumber][] = $tgl;
            }
        }

        foreach ($byLoanSchedules as $loan => $dates) {
            $this->repository->markSchedulesPending((string) $loan, $dates);
        }

        foreach ($byLoanArrears as $loan => $dates) {
            $this->arrearsService->markPending((string) $loan, $dates);
        }
    }

    protected function executeInstallmentBatch(
        array $rows,
        Request $request,
        M_Branch $branch,
        string $noInv,
        bool $isApproval = false
    ): void {
        $loanNumbers = collect($rows)->pluck('loan_number')->filter()->map(fn($v) => (string) $v)->unique()->values()->all();
        if (empty($loanNumbers)) {
            return;
        }

        $kwitansi = M_Kwitansi::where('NO_TRANSAKSI', $noInv)->first();
        $kwBranch = $kwitansi ? M_Branch::find($kwitansi->BRANCH_CODE) : null;
        $branchCode = $kwBranch->CODE_NUMBER ?? $branch->CODE_NUMBER;

        $credits = $this->repository->getCreditsByLoansKeyed($loanNumbers);
        $schedulesByLoanDate = $this->repository->getSchedulesByLoansKeyed($loanNumbers);
        $arrearsByLoanDate = $this->arrearsService->getByLoansKeyed($loanNumbers);

        $isDiscount = strtolower((string) $request->diskon_flag) === 'ya' && !empty($request->diskon_flag);
        $schedulesBuffer = [];
        $paymentsBuffer = [];
        $paymentDetailsBuffer = [];
        $creditTotals = [];

        foreach ($rows as $res) {
            $loanNumber = (string) $res['loan_number'];
            $credit = $credits->get($loanNumber);
            if (!$credit) {
                throw new Exception("Credit {$loanNumber} Not Found", 404);
            }

            $tglAngsuran = Carbon::parse($res['tgl_angsuran'])->format('Y-m-d');
            $uid = Uuid::uuid7()->toString();
            $key = $loanNumber . '|' . $tglAngsuran;

            $schedule = $schedulesByLoanDate->get($key);
            $arrear = $arrearsByLoanDate->get($key);
            $interestFirst = $credit->CREDIT_TYPE === 'bunga_menurun';

            [$deltaP, $deltaI] = $this->updateScheduleRowInMemory(
                $schedule,
                $res,
                $uid,
                $interestFirst,
                $schedulesBuffer,
                $paymentDetailsBuffer
            );

            $bayarDenda = (float) ($res['bayar_denda'] ?? 0);
            $diskonDenda = (float) ($res['diskon_denda'] ?? 0);

            if ($arrear) {
                if ($bayarDenda != 0.0) {
                    $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'BAYAR_DENDA', $bayarDenda);
                }
                if ($isDiscount && $diskonDenda > 0) {
                    $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'DISKON_DENDA', $diskonDenda);
                }
            }

            [$deltaDenda, $deltaDiscDenda] = $this->arrearsService->applyInstallmentArrear(
                $arrear,
                $schedule,
                $res,
                $isDiscount
            );

            $creditTotals[$loanNumber]['p'] = ($creditTotals[$loanNumber]['p'] ?? 0.0) + $deltaP;
            $creditTotals[$loanNumber]['i'] = ($creditTotals[$loanNumber]['i'] ?? 0.0) + $deltaI;
            $creditTotals[$loanNumber]['d'] = ($creditTotals[$loanNumber]['d'] ?? 0.0) + $deltaDenda;
            $creditTotals[$loanNumber]['dd'] = ($creditTotals[$loanNumber]['dd'] ?? 0.0) + $deltaDiscDenda;

            if ($res['bayar_angsuran'] != 0 || $res['bayar_denda'] != 0 || strtolower((string) $request->bayar_dengan_diskon) !== 'ya') {
                $accKey = $isApproval
                    ? (($res['flag'] ?? '') === 'PAID' ? 'angsuran_denda' : ($res['bayar_denda'] != 0 ? 'angsuran_denda' : 'angsuran'))
                    : (($res['flag'] ?? '') === 'PAID' ? 'angsuran_denda' : ($request->pembayaran ?? ''));

                $paymentsBuffer[] = [
                    'ID' => $uid,
                    'ACC_KEY' => $accKey,
                    'STTS_RCRD' => 'PAID',
                    'INVOICE' => $noInv,
                    'NO_TRX' => $request->uid ?? '',
                    'PAYMENT_METHOD' => $kwitansi->METODE_PEMBAYARAN ?? $request->payment_method,
                    'BRANCH' => $branchCode,
                    'LOAN_NUM' => $loanNumber,
                    'VALUE_DATE' => null,
                    'ENTRY_DATE' => now(),
                    'SUSPENSION_PENALTY_FLAG' => $request->penangguhan_denda ?? '',
                    'TITLE' => 'Angsuran Ke-' . ($res['angsuran_ke'] ?? ''),
                    'ORIGINAL_AMOUNT' => (float) $res['bayar_angsuran'] + (float) $res['bayar_denda'],
                    'OS_AMOUNT' => 0,
                    'START_DATE' => $tglAngsuran,
                    'END_DATE' => now(),
                    'USER_ID' => $kwitansi->CREATED_BY ?? $request->user()->id,
                    'AUTH_BY' => $request->user()->fullname ?? '',
                    'AUTH_DATE' => now(),
                    'ARREARS_ID' => $res['id_arrear'] ?? '',
                    'BANK_NAME' => round(microtime(true) * 1000),
                ];
            }
        }

        if (!empty($schedulesBuffer)) {
            M_CreditSchedule::upsert(
                $schedulesBuffer,
                ['ID'],
                [
                    'PAYMENT_VALUE_PRINCIPAL',
                    'PAYMENT_VALUE_INTEREST',
                    'INSUFFICIENT_PAYMENT',
                    'PAYMENT_VALUE',
                    'PAID_FLAG',
                ]
            );
        }

        if (!empty($paymentsBuffer)) {
            M_Payment::insert($paymentsBuffer);
        }

        if (!empty($paymentDetailsBuffer)) {
            M_PaymentDetail::insert($paymentDetailsBuffer);
        }

        foreach ($creditTotals as $loanNumber => $tot) {
            $loanStr = (string) $loanNumber;
            $credit = $credits->get($loanStr);
            if ($credit && ($tot['p'] + $tot['i'] + $tot['d'] + $tot['dd']) != 0.0) {
                $this->creditLedger->applyPayment(
                    $credit,
                    $tot['p'],
                    $tot['i'],
                    $tot['d'],
                    0,
                    0,
                    $tot['dd']
                );
            }
            $this->creditLedger->refreshInstallmentStatus($loanStr);
        }
    }

    protected function updateScheduleRowInMemory(
        ?M_CreditSchedule $schedule,
        $res,
        string $uid,
        bool $interestFirst,
        array &$schedulesBuffer,
        array &$paymentDetailsBuffer
    ): array {
        $byrAngsuran = (float) $res['bayar_angsuran'];
        if (!$schedule) {
            return [0.0, 0.0];
        }

        $valBeforePrincipal = (float) $schedule->PAYMENT_VALUE_PRINCIPAL;
        $valBeforeInterest = (float) $schedule->PAYMENT_VALUE_INTEREST;
        $targetPrincipal = (float) $schedule->PRINCIPAL;
        $targetInterest = (float) $schedule->INTEREST;

        $newPrincipal = $valBeforePrincipal;
        $newInterest = $valBeforeInterest;

        if ($interestFirst) {
            $rem = $byrAngsuran;
            if ($valBeforeInterest < $targetInterest) {
                $take = min($rem, $targetInterest - $valBeforeInterest);
                $newInterest += $take;
                $rem -= $take;
            }
            if ($rem > 0 && $valBeforePrincipal < $targetPrincipal) {
                $newPrincipal += min($rem, $targetPrincipal - $valBeforePrincipal);
            }
        } else {
            $rem = $byrAngsuran;
            if ($valBeforePrincipal < $targetPrincipal) {
                $take = min($rem, $targetPrincipal - $valBeforePrincipal);
                $newPrincipal += $take;
                $rem -= $take;
            }
            if ($newPrincipal == $targetPrincipal && $valBeforeInterest < $targetInterest) {
                $newInterest = min($valBeforeInterest + $rem, $targetInterest);
            }
        }

        $deltaPrincipal = $newPrincipal - $valBeforePrincipal;
        $deltaInterest = $newInterest - $valBeforeInterest;

        if ($deltaPrincipal != 0.0) {
            $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'ANGSURAN_POKOK', $deltaPrincipal);
        }
        if ($deltaInterest != 0.0) {
            $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'ANGSURAN_BUNGA', $deltaInterest);
        }

        $totalPaid = $newPrincipal + $newInterest;
        $paymentValue = $byrAngsuran + (float) $schedule->PAYMENT_VALUE;
        $insufficient = ($targetPrincipal > $newPrincipal || $targetInterest > $newInterest)
            ? ($totalPaid - (float) $schedule->INSTALLMENT)
            : 0;

        $schedulesBuffer[] = array_merge($schedule->getAttributes(), [
            'PAYMENT_VALUE_PRINCIPAL' => $newPrincipal,
            'PAYMENT_VALUE_INTEREST' => $newInterest,
            'INSUFFICIENT_PAYMENT' => $insufficient,
            'PAYMENT_VALUE' => $paymentValue,
            'PAID_FLAG' => $paymentValue >= (float) $schedule->INSTALLMENT ? 'PAID' : '',
        ]);

        return [$deltaPrincipal, $deltaInterest];
    }

    protected function cancelAngsuran(Request $request, M_Kwitansi $kwitansi): void
    {
        $noInv = $kwitansi->NO_TRANSAKSI;
        $loanNumber = (string) $kwitansi->LOAN_NUMBER;

        $kwitansi->update(['STTS_PAYMENT' => 'CANCEL']);
        M_Payment::where('INVOICE', $noInv)->update([
            'STTS_RCRD' => 'CANCEL',
            'AUTH_BY' => $request->user()->fullname ?? '',
            'AUTH_DATE' => Carbon::now(),
        ]);

        // Fast path: 1-row JSON snapshot restore (no calculateArrears() recalculation)
        if ($this->stateLog->restore($noInv, $loanNumber)) {
            return;
        }

        $details = M_KwitansiStructurDetail::where([
            'no_invoice' => $noInv,
            'loan_number' => $loanNumber,
        ])->orderBy('angsuran_ke', 'asc')->get();

        if ($details->isEmpty()) {
            throw new Exception('Kwitansi Detail Not Found', 404);
        }

        $schedulesByKey = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->get()
            ->keyBy(fn($s) => $s->INSTALLMENT_COUNT . '|' . $s->PAYMENT_DATE);
        $arrearsByDate = $this->arrearsService->getByLoan($loanNumber)->keyBy('START_DATE');

        $ttlPrincipal = 0.0;
        $ttlInterest = 0.0;
        $ttlDenda = 0.0;

        foreach ($details as $res) {
            $tgl = Carbon::parse($res['tgl_angsuran'])->format('Y-m-d');
            $schedule = $schedulesByKey->get((int) ($res['angsuran_ke'] ?? 0) . '|' . $tgl);

            if ($schedule && (float) $res['bayar_angsuran'] != 0.0) {
                $prevP = (float) ($res['principal_prev'] ?? 0);
                $prevI = (float) ($res['interest_prev'] ?? 0);

                $schedule->update([
                    'PAYMENT_VALUE_PRINCIPAL' => $prevP,
                    'PAYMENT_VALUE_INTEREST' => $prevI,
                    'INSUFFICIENT_PAYMENT' => (float) ($res['insuficient_payment_prev'] ?? 0),
                    'PAYMENT_VALUE' => (float) ($res['payment'] ?? 0),
                    'PAID_FLAG' => $res['flag'] ?? '',
                ]);

                $ttlPrincipal += $prevP != 0.0 ? $prevP : (float) ($res['principal'] ?? 0);
                $ttlInterest += $prevI != 0.0 ? $prevI : (float) ($res['interest'] ?? 0);
            }

            $arrear = $arrearsByDate->get($tgl);
            $bayarDenda = (float) ($res['bayar_denda'] ?? 0);
            $diskonDenda = (float) ($res['diskon_denda'] ?? 0);

            if ($arrear && ($bayarDenda != 0.0 || $diskonDenda != 0.0 || $kwitansi->DISKON_FLAG === 'ya')) {
                $subPenalty = $bayarDenda != 0.0 ? $bayarDenda : (float) ($res['denda'] ?? 0);
                $updateArrear = [
                    'PAID_PCPL' => (float) ($res['principal_prev'] ?? 0),
                    'PAID_INT' => (float) ($res['interest_prev'] ?? 0),
                    'PAID_PENALTY' => (float) $arrear->PAID_PENALTY - $subPenalty,
                    'WOFF_PENALTY' => (float) $arrear->WOFF_PENALTY - $diskonDenda,
                    'STATUS_REC' => 'A',
                ];

                if (($res['flag'] ?? '') !== 'PAID') {
                    $updateArrear['PAST_DUE_PENALTY'] = calculateArrears((float) ($res['installment'] ?? 0), $tgl);
                }

                $arrear->update($updateArrear);
                $ttlDenda += $bayarDenda;
            }
        }

        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->whereIn('STATUS', ['A', 'D'])->first();
        if ($credit) {
            $this->creditLedger->revertTotals($credit, $ttlPrincipal, $ttlInterest, $ttlDenda, 0, 0, 0, $request->user()->id);
        }
    }

    protected function captureAngsuranSnapshots(string $noInv, array $rows, mixed $createdBy): void
    {
        $loanNumbers = collect($rows)->pluck('loan_number')->filter()->map(fn($v) => (string) $v)->unique()->values()->all();
        if (empty($loanNumbers)) {
            return;
        }

        $credits = $this->repository->getCreditsByLoansKeyed($loanNumbers);
        $schedulesByLoan = M_CreditSchedule::whereIn('LOAN_NUMBER', $loanNumbers)
            ->orderBy('PAYMENT_DATE', 'asc')
            ->get()
            ->groupBy('LOAN_NUMBER');
        $arrearsByLoan = M_Arrears::whereIn('LOAN_NUMBER', $loanNumbers)
            ->orderBy('START_DATE', 'asc')
            ->get()
            ->groupBy('LOAN_NUMBER');

        foreach ($loanNumbers as $loanNumber) {
            $credit = $credits->get($loanNumber);
            if (!$credit) {
                continue;
            }
            $this->stateLog->capture(
                $noInv,
                $loanNumber,
                'angsuran',
                $credit,
                $schedulesByLoan->get($loanNumber, collect()),
                $arrearsByLoan->get($loanNumber, collect()),
                $createdBy
            );
        }
    }

    protected function pushPaymentDetail(array &$buffer, string $paymentId, string $accKey, float $amount): void
    {
        $buffer[] = [
            'ID' => Uuid::uuid7()->toString(),
            'PAYMENT_ID' => $paymentId,
            'ACC_KEYS' => $accKey,
            'ORIGINAL_AMOUNT' => $amount,
        ];
    }

    protected function isCollectorPosition(Request $request): bool
    {
        return in_array(strtolower((string) $request->user()->position), ['mcf', 'kolektor'], true);
    }
}
