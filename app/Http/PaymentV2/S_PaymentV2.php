<?php

namespace App\Http\PaymentV2;

use App\Http\Controllers\Payment\Service\S_ArrearsBefore;
use App\Http\Controllers\Payment\Service\S_CreditBefore;
use App\Http\Controllers\Payment\Service\S_CreditScheduleBefore;
use App\Http\Controllers\Repositories\TasksLogging\TasksRepository;
use App\Http\Resources\R_Kwitansi;
use App\Http\Resources\R_KwitansiPelunasan;
use App\Models\M_Arrears;
use App\Models\M_Branch;
use App\Models\M_Credit;
use App\Models\M_CreditSchedule;
use App\Models\M_Customer;
use App\Models\M_Kwitansi;
use App\Models\M_KwitansiDetailPelunasan;
use App\Models\M_KwitansiStructurDetail;
use App\Models\M_Payment;
use App\Models\M_PaymentDetail;
use App\Services\Kwitansi\KwitansiService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

/**
 * Unified payment orchestrator for angsuran, pelunasan, bunga_menurun, approval, and cancel.
 */
class S_PaymentV2
{
    public function __construct(
        protected R_PaymentV2 $repository,
        protected S_DecliningInterestV2 $decliningInterest,
        protected S_CreditLedgerV2 $creditLedger,
        protected KwitansiService $kwitansiService,
        protected TasksRepository $taskslogging,
        protected S_CreditBefore $s_creditBefore,
        protected S_CreditScheduleBefore $s_creditScheduleBefore,
        protected S_ArrearsBefore $s_arrearsBefore
    ) {}

    // =========================================================================
    // 1. BUNGA MENURUN (POKOK SEBAGIAN)
    // =========================================================================

    public function processBungaMenurun(Request $request)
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

        $kwitansi = $this->kwitansiService->create($request, 'pokok_sebagian');
        $metode = trim((string) ($kwitansi->METODE_PEMBAYARAN ?? ''));
        if ($metode === '') {
            throw new Exception('METODE PEMBAYARAN KOSONG!!');
        }

        $loanNumber = $request->LOAN_NUMBER;
        $noInv = $kwitansi->NO_TRANSAKSI;
        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->firstOrFail();

        $schedules = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->orderBy('PAYMENT_DATE', 'asc')
            ->get();
        $arrears = M_Arrears::where('LOAN_NUMBER', $loanNumber)->get();

        $this->captureSnapshot($credit, $schedules, $arrears, $noInv);

        $allocations = $this->decliningInterest->buildAllocation($request, $credit, $schedules, $arrears);
        $this->insertPelunasanDetails($loanNumber, $noInv, $allocations);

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
            $this->executePokokBungaMenurun($request, $kwitansi);
        } else {
            $this->markPendingFromAllocations($loanNumber, $allocations);
        }

        return new R_Kwitansi($kwitansi);
    }

    public function executePokokBungaMenurun(Request $request, M_Kwitansi $kwitansiRef): void
    {
        $loanNumber = $request->LOAN_NUMBER ?? $kwitansiRef->LOAN_NUMBER;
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

        // Pre-load schedules & arrears once (avoid N+1)
        $schedulesByKey = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->get()
            ->keyBy(fn($s) => $s->INSTALLMENT_COUNT . '|' . $s->PAYMENT_DATE);

        $arrearsByDate = M_Arrears::where('LOAN_NUMBER', $loanNumber)
            ->whereIn('STATUS_REC', ['A', 'PENDING'])
            ->orderBy('START_DATE', 'ASC')
            ->get()
            ->keyBy('START_DATE');

        $paymentDetailsBuffer = [];
        $today = date('Y-m-d');

        foreach ($details as $detail) {
            $key = $detail['angsuran_ke'] . '|' . $detail['tgl_angsuran'];
            $schedule = $schedulesByKey->get($key);

            if (!$schedule) {
                throw new Exception("Credit schedule not found for angsuran ke-{$detail['angsuran_ke']}");
            }

            $this->applyDecliningDetail(
                $request,
                $schedule,
                $arrearsByDate->get($detail['tgl_angsuran']),
                $detail,
                $kwitansi,
                $today,
                $paymentDetailsBuffer
            );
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

    // =========================================================================
    // 2. PELUNASAN (FLAT & BUNGA MENURUN)
    // =========================================================================

    public function processPelunasan(Request $request)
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

        $loanNumber = $request->LOAN_NUMBER;
        $noInv = generateCodeKwitansi($request, 'kwitansi', 'NO_TRANSAKSI', 'INV');
        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->firstOrFail();
        $customer = M_Customer::where('CUST_CODE', $credit->CUST_CODE)->firstOrFail();

        if (!M_Kwitansi::where('NO_TRANSAKSI', $noInv)->exists()) {
            $this->savePelunasanKwitansi($request, $customer, $noInv);
            $this->buildPelunasanKwitansiDetails($request, $loanNumber, $noInv);

            if ((float) ($request->DISKON_POKOK ?? 0) > 0) {
                $this->creditLedger->ensureBlacklisted($credit, $noInv);
            }
        }

        M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->where(fn($q) => $q->where('PAID_FLAG', '!=', 'PAID')->orWhereNull('PAID_FLAG'))
            ->update(['PAID_FLAG' => 'PENDING']);

        M_Arrears::where(['LOAN_NUMBER' => $loanNumber, 'STATUS_REC' => 'A'])
            ->update(['STATUS_REC' => 'PENDING']);

        $kwitansi = M_Kwitansi::where('NO_TRANSAKSI', $noInv)->firstOrFail();
        $message = "A/n {$kwitansi->NAMA} Nominal " . number_format((float) $kwitansi->JUMLAH_UANG);
        $this->taskslogging->create($request, 'Pelunasan', 'repayment', $noInv, 'PENDING', "Pelunasan {$message}");

        return new R_KwitansiPelunasan($kwitansi);
    }

    // =========================================================================
    // 3. ANGSURAN REGULER
    // =========================================================================

    public function storeAngsuran(Request $request)
    {
        $noInv = generateCodeKwitansi($request, 'kwitansi', 'NO_TRANSAKSI', 'INV');
        $branchId = $request->cabang ?? $request->user()->branch_id;
        $branch = M_Branch::findOrFail($branchId);
        $isCash = strtolower((string) $request->payment_method) === 'cash';
        $isCollector = $this->isCollectorPosition($request);
        $isDiscount = strtolower((string) $request->bayar_dengan_diskon) === 'ya';

        $this->saveAngsuranKwitansi($request, $noInv);

        if (isset($request->struktur) && is_array($request->struktur) && !empty($request->struktur)) {
            $rows = $request->struktur;

            foreach ($rows as $res) {
                if ($res['bayar_angsuran'] != 0 || $res['bayar_denda'] != 0 || $isDiscount) {
                    M_KwitansiStructurDetail::firstOrCreate([
                        'no_invoice' => $noInv,
                        'key' => $res['key'] ?? '',
                        'loan_number' => $res['loan_number'] ?? '',
                    ], [
                        'angsuran_ke' => $res['angsuran_ke'] ?? '',
                        'tgl_angsuran' => $res['tgl_angsuran'] ?? '',
                        'principal' => $res['principal'] ?? '',
                        'interest' => $res['interest'] ?? '',
                        'installment' => $res['installment'] ?? '',
                        'principal_remains' => $res['principal_remains'] ?? '',
                        'principal_prev' => $res['principal_prev'] ?? 0,
                        'interest_prev' => $res['interest_prev'] ?? 0,
                        'insuficient_payment_prev' => $res['insuficient_payment_prev'] ?? 0,
                        'payment' => $res['payment'] ?? '',
                        'bayar_angsuran' => $res['bayar_angsuran'] ?? '',
                        'bayar_denda' => $res['bayar_denda'] ?? '0',
                        'total_bayar' => $res['total_bayar'] ?? '',
                        'flag' => $res['flag'] ?? '',
                        'denda' => $res['denda'] ?? '',
                        'diskon_denda' => $isDiscount ? (float) $res['denda'] - (float) $res['bayar_denda'] : 0,
                    ]);
                }
            }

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

    // =========================================================================
    // 4. APPROVAL & REJECT (UNIFIED)
    // =========================================================================

    public function approve(Request $request): void
    {
        $noInvoice = $request->no_invoice;
        $flag = $request->flag === 'yes' ? 'PAID' : 'REJECTED';
        $position = strtolower((string) $request->user()->position);

        $kwitansi = M_Kwitansi::where(['NO_TRANSAKSI' => $noInvoice, 'STTS_PAYMENT' => 'PENDING'])
            ->lockForUpdate()
            ->first();

        if (!$kwitansi) {
            return;
        }

        $loanNumber = $kwitansi->LOAN_NUMBER;
        $branch = M_Branch::findOrFail($request->user()->branch_id);
        $request->merge(['payment_method' => 'transfer']);
        $typeLabel = $kwitansi->PAYMENT_TYPE === 'pelunasan' ? 'Pelunasan' : 'Angsuran';

        if ($request->flag === 'yes') {
            if ($kwitansi->PAYMENT_TYPE === 'pelunasan') {
                $this->executePelunasan($request, $loanNumber, $noInvoice, 'PAID');
            } elseif ($kwitansi->PAYMENT_TYPE === 'pokok_sebagian') {
                $this->executePokokBungaMenurun($request, $kwitansi);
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

        M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->whereIn('PAYMENT_DATE', $dates)
            ->where('PAID_FLAG', 'PENDING')
            ->update(['PAID_FLAG' => '']);

        $arrearsByDate = M_Arrears::where('LOAN_NUMBER', $loanNumber)
            ->whereIn('START_DATE', $dates)
            ->where('STATUS_REC', 'PENDING')
            ->get()
            ->keyBy('START_DATE');

        $now = Carbon::now('Asia/Jakarta');

        foreach ($details as $res) {
            $tgl = Carbon::parse($res['tgl_angsuran'])->format('Y-m-d');
            $arrear = $arrearsByDate->get($tgl);
            if (!$arrear) {
                continue;
            }

            $installment = (float) ($res['installment'] ?? 0);
            $denda = (float) ($res['denda'] ?? 0);
            $calcPenalty = calculateArrears($installment, $tgl);

            $pastDuePenalty = $isPelunasanType
                ? ($installment != 0.0 ? $calcPenalty : $denda)
                : (($res['flag'] ?? '') === 'PAID' ? $denda : $calcPenalty);

            $arrear->update([
                'STATUS_REC' => 'A',
                'PAST_DUE_PENALTY' => $pastDuePenalty,
                'UPDATED_AT' => $now,
            ]);
        }

        $kwitansi->update(['STTS_PAYMENT' => $flag]);
        $this->taskslogging->create($request, "{$typeLabel} Ditolak", 'payment', $noInvoice, $flag, $request->keterangan);
    }

    // =========================================================================
    // 5. CANCEL & ROLLBACK (UNIFIED)
    // =========================================================================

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
            $this->cancelPelunasan($kwitansi);
        } elseif ($kwitansi->PAYMENT_TYPE === 'pokok_sebagian') {
            $this->cancelBungaMenurun($kwitansi);
        } else {
            $this->cancelAngsuran($request, $kwitansi);
        }
    }

    // =========================================================================
    // INTERNAL HELPERS (BATCHED, NO N+1)
    // =========================================================================

    protected function captureSnapshot(M_Credit $credit, $schedules, $arrears, string $noInv): void
    {
        foreach ($schedules as $schedule) {
            $this->s_creditScheduleBefore->created($schedule, $noInv);
        }
        foreach ($arrears as $arrear) {
            $this->s_arrearsBefore->created($arrear, $noInv);
        }
        $this->s_creditBefore->created($credit, $noInv);
    }

    protected function insertPelunasanDetails(string $loanNumber, string $noInv, array $allocations): void
    {
        $rows = [];
        foreach ($allocations as $item) {
            $rows[] = [
                'id' => Uuid::uuid7()->toString(),
                'no_invoice' => $noInv,
                'loan_number' => $loanNumber,
                'angsuran_ke' => $item['INSTALLMENT_COUNT'] ?? 0,
                'tgl_angsuran' => $item['PAYMENT_DATE'] ?? null,
                'principal' => $item['PRINCIPAL'] ?? 0,
                'interest' => $item['INTEREST'] ?? 0,
                'installment' => ($item['PRINCIPAL'] ?? 0) + ($item['INTEREST'] ?? 0),
                'bayar_pokok' => $item['BAYAR_POKOK'] ?? 0,
                'bayar_bunga' => $item['BAYAR_BUNGA'] ?? 0,
                'bayar_denda' => $item['BAYAR_DENDA'] ?? 0,
                'diskon_pokok' => $item['DISKON_POKOK'] ?? 0,
                'diskon_bunga' => $item['DISKON_BUNGA'] ?? 0,
                'diskon_denda' => $item['DISKON_DENDA'] ?? 0,
            ];
        }

        if (!empty($rows)) {
            M_KwitansiDetailPelunasan::insert($rows);
        }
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
            M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
                ->whereIn('PAYMENT_DATE', array_unique($scheduleDates))
                ->where('PAID_FLAG', '!=', 'PAID')
                ->update(['PAID_FLAG' => 'PENDING']);
        }

        if (!empty($arrearDates)) {
            M_Arrears::where('LOAN_NUMBER', $loanNumber)
                ->whereIn('START_DATE', array_unique($arrearDates))
                ->where('STATUS_REC', 'A')
                ->update(['STATUS_REC' => 'PENDING']);
        }
    }

    protected function applyDecliningDetail(
        Request $request,
        M_CreditSchedule $schedule,
        ?M_Arrears $arrear,
        $detail,
        M_Kwitansi $kwitansi,
        string $today,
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

        if ($arrear && ($paidArrears > 0 || $discArrears > 0)) {
            $ttlPenalty = (float) $arrear->PAID_PENALTY + $paidArrears;
            $ttlDiscPenalty = (float) $arrear->WOFF_PENALTY + $discArrears;

            $arrear->update([
                'END_DATE' => Carbon::now('Asia/Jakarta')->format('Y-m-d'),
                'PAID_PCPL' => (float) $arrear->PAID_PCPL + $paidPrincipal,
                'PAID_INT' => (float) $arrear->PAID_INT + $paidInterest,
                'PAID_PENALTY' => $ttlPenalty,
                'WOFF_PCPL' => (float) $arrear->WOFF_PCPL + $discPrincipal,
                'WOFF_INT' => (float) $arrear->WOFF_INT + $discInterest,
                'WOFF_PENALTY' => $ttlDiscPenalty,
                'STATUS_REC' => ((float) $arrear->PAST_DUE_PENALTY == $ttlPenalty && $ttlDiscPenalty == 0.0) ? 'S' : 'D',
                'UPDATED_AT' => Carbon::now('Asia/Jakarta'),
            ]);
        }

        if ($totalPaid > 0 || $insufficient == 0.0) {
            $this->queueDecliningPaymentRecord($request, $kwitansi, $detail, $paymentDetailsBuffer);
        }
    }

    protected function queueDecliningPaymentRecord(
        Request $request,
        M_Kwitansi $kwitansi,
        $data,
        array &$paymentDetailsBuffer
    ): void {
        $uid = Uuid::uuid7()->toString();
        $loanNumber = $request->LOAN_NUMBER ?? $kwitansi->LOAN_NUMBER;
        $bayarPokok = (float) ($data['bayar_pokok'] ?? 0);
        $bayarBunga = (float) ($data['bayar_bunga'] ?? 0);
        $bayarDenda = (float) ($data['bayar_denda'] ?? 0);

        M_Payment::create([
            'ID' => $uid,
            'ACC_KEY' => 'angsuran',
            'STTS_RCRD' => 'PAID',
            'INVOICE' => $kwitansi->NO_TRANSAKSI ?? '',
            'NO_TRX' => $request->uid ?? '',
            'PAYMENT_METHOD' => $kwitansi->METODE_PEMBAYARAN ?? '',
            'BRANCH' => $kwitansi->branch['CODE_NUMBER'] ?? '',
            'LOAN_NUM' => $loanNumber,
            'VALUE_DATE' => null,
            'ENTRY_DATE' => now(),
            'SUSPENSION_PENALTY_FLAG' => $request->penangguhan_denda ?? '',
            'TITLE' => 'Pembayaran Pokok Sebagian',
            'ORIGINAL_AMOUNT' => $bayarPokok + $bayarBunga + $bayarDenda,
            'OS_AMOUNT' => 0,
            'START_DATE' => $data['tgl_angsuran'] ?? null,
            'END_DATE' => now(),
            'USER_ID' => $kwitansi->CREATED_BY ?? $request->user()->id,
            'AUTH_BY' => $request->user()->fullname ?? '',
            'AUTH_DATE' => now(),
            'ARREARS_ID' => '',
        ]);

        if ($bayarPokok != 0.0) {
            $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'ANGSURAN_POKOK', $bayarPokok);
        }
        if ($bayarBunga != 0.0) {
            $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'ANGSURAN_BUNGA', $bayarBunga);
        }
        if ($bayarDenda != 0.0) {
            $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'BAYAR_DENDA', $bayarDenda);
        }
    }

    protected function markPendingInstallments(array $rows, bool $isDiscount): void
    {
        $byLoanSchedules = [];
        $byLoanArrears = [];

        foreach ($rows as $res) {
            $loanNumber = $res['loan_number'];
            $tgl = Carbon::parse($res['tgl_angsuran'])->format('Y-m-d');

            if ($res['bayar_angsuran'] != 0 && $res['installment'] != 0) {
                $byLoanSchedules[$loanNumber][] = $tgl;
            }
            if ($res['bayar_denda'] != 0 || $isDiscount) {
                $byLoanArrears[$loanNumber][] = $tgl;
            }
        }

        foreach ($byLoanSchedules as $loan => $dates) {
            M_CreditSchedule::where('LOAN_NUMBER', (string) $loan)
                ->whereIn('PAYMENT_DATE', array_unique($dates))
                ->update(['PAID_FLAG' => 'PENDING']);
        }

        foreach ($byLoanArrears as $loan => $dates) {
            M_Arrears::where('LOAN_NUMBER', (string) $loan)
                ->whereIn('START_DATE', array_unique($dates))
                ->where('STATUS_REC', 'A')
                ->update(['STATUS_REC' => 'PENDING']);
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

        $credits = M_Credit::whereIn('LOAN_NUMBER', $loanNumbers)->get()->keyBy('LOAN_NUMBER');
        $schedulesByLoanDate = M_CreditSchedule::whereIn('LOAN_NUMBER', $loanNumbers)
            ->get()
            ->keyBy(fn($s) => $s->LOAN_NUMBER . '|' . $s->PAYMENT_DATE);
        $arrearsByLoanDate = M_Arrears::whereIn('LOAN_NUMBER', $loanNumbers)
            ->get()
            ->keyBy(fn($a) => $a->LOAN_NUMBER . '|' . $a->START_DATE);

        $isDiscount = strtolower((string) $request->diskon_flag) === 'ya' && !empty($request->diskon_flag);
        $paymentDetailsBuffer = [];
        $creditTotals = [];

        foreach ($rows as $res) {
            $loanNumber = $res['loan_number'];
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
                $paymentDetailsBuffer
            );

            [$deltaDenda, $deltaDiscDenda] = $this->updateArrearsRowInMemory(
                $arrear,
                $schedule,
                $res,
                $uid,
                $isDiscount,
                $paymentDetailsBuffer
            );

            $creditTotals[$loanNumber]['p'] = ($creditTotals[$loanNumber]['p'] ?? 0.0) + $deltaP;
            $creditTotals[$loanNumber]['i'] = ($creditTotals[$loanNumber]['i'] ?? 0.0) + $deltaI;
            $creditTotals[$loanNumber]['d'] = ($creditTotals[$loanNumber]['d'] ?? 0.0) + $deltaDenda;
            $creditTotals[$loanNumber]['dd'] = ($creditTotals[$loanNumber]['dd'] ?? 0.0) + $deltaDiscDenda;

            if ($res['bayar_angsuran'] != 0 || $res['bayar_denda'] != 0 || strtolower((string) $request->bayar_dengan_diskon) !== 'ya') {
                $accKey = $isApproval
                    ? (($res['flag'] ?? '') === 'PAID' ? 'angsuran_denda' : ($res['bayar_denda'] != 0 ? 'angsuran_denda' : 'angsuran'))
                    : (($res['flag'] ?? '') === 'PAID' ? 'angsuran_denda' : ($request->pembayaran ?? ''));

                M_Payment::create([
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
                ]);
            }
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

        $schedule->update([
            'PAYMENT_VALUE_PRINCIPAL' => $newPrincipal,
            'PAYMENT_VALUE_INTEREST' => $newInterest,
            'INSUFFICIENT_PAYMENT' => $insufficient,
            'PAYMENT_VALUE' => $paymentValue,
            'PAID_FLAG' => $paymentValue >= (float) $schedule->INSTALLMENT ? 'PAID' : '',
        ]);

        return [$deltaPrincipal, $deltaInterest];
    }

    protected function updateArrearsRowInMemory(
        ?M_Arrears $arrear,
        ?M_CreditSchedule $schedule,
        $res,
        string $uid,
        bool $isDiscount,
        array &$paymentDetailsBuffer
    ): array {
        if (!$arrear) {
            return [0.0, 0.0];
        }

        $bayarDenda = (float) ($res['bayar_denda'] ?? 0);
        $diskonDenda = (float) ($res['diskon_denda'] ?? 0);

        if ($bayarDenda != 0.0) {
            $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'BAYAR_DENDA', $bayarDenda);
        }
        if ($isDiscount && $diskonDenda > 0) {
            $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'DISKON_DENDA', $diskonDenda);
        }

        $newPenalty = $isDiscount ? $bayarDenda : ((float) $arrear->PAID_PENALTY + $bayarDenda);
        $statusRec = $isDiscount
            ? ($diskonDenda > 0 ? 'D' : 'S')
            : (bccomp((string) $arrear->PAST_DUE_PENALTY, (string) $newPenalty, 2) === 0 && ($schedule->PAID_FLAG ?? '') === 'PAID' ? 'S' : 'A');

        $arrear->update([
            'PAID_PENALTY' => $newPenalty,
            'WOFF_PENALTY' => $isDiscount ? $diskonDenda : $arrear->WOFF_PENALTY,
            'STATUS_REC' => $statusRec,
            'END_DATE' => now(),
            'UPDATED_AT' => now(),
        ]);

        return [$bayarDenda, $isDiscount ? $diskonDenda : 0.0];
    }

    protected function executePelunasan(Request $request, string $loanNumber, string $noInv, string $status): void
    {
        $details = M_KwitansiDetailPelunasan::where(['no_invoice' => $noInv, 'loan_number' => $loanNumber])->get();
        $kwitansi = M_Kwitansi::where('NO_TRANSAKSI', $noInv)->first();
        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->firstOrFail();

        $branchCode = $kwitansi
            ? (M_Branch::find($kwitansi->BRANCH_CODE)?->CODE_NUMBER ?? '')
            : (M_Branch::find($request->cabang ?? $request->user()->branch_id)?->CODE_NUMBER ?? '');

        $schedulesByDate = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)->get()->keyBy('PAYMENT_DATE');
        $arrearsByDate = M_Arrears::where('LOAN_NUMBER', $loanNumber)->get()->keyBy('START_DATE');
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
                $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'BAYAR PELUNASAN PINALTY', (float) $kwitansi->PINALTY_PELUNASAN);
            }
            if ((float) $kwitansi->DISKON_PINALTY_PELUNASAN != 0.0) {
                $this->pushPaymentDetail($paymentDetailsBuffer, $uid, 'BAYAR PELUNASAN DISKON PINALTY', (float) $kwitansi->DISKON_PINALTY_PELUNASAN);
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

            M_Payment::create([
                'ID' => $uid,
                'ACC_KEY' => 'Pelunasan Angsuran Ke-' . ($res['angsuran_ke'] ?? ''),
                'STTS_RCRD' => $status,
                'NO_TRX' => $noInv,
                'PAYMENT_METHOD' => $kwitansi->METODE_PEMBAYARAN ?? $request->payment_method,
                'INVOICE' => $noInv,
                'BRANCH' => $branchCode,
                'LOAN_NUM' => $res['loan_number'] ?? $loanNumber,
                'ENTRY_DATE' => $now,
                'TITLE' => 'Angsuran Ke-' . ($res['angsuran_ke'] ?? ''),
                'ORIGINAL_AMOUNT' => $originalAmount,
                'START_DATE' => $res['tgl_angsuran'] ?? '',
                'END_DATE' => $now,
                'USER_ID' => $kwitansi->CREATED_BY ?? $request->user()->id,
                'AUTH_BY' => $request->user()->fullname ?? '',
                'AUTH_DATE' => $now,
            ]);

            foreach (['BAYAR_POKOK', 'BAYAR_BUNGA', 'BAYAR_DENDA', 'DISKON_POKOK', 'DISKON_BUNGA', 'DISKON_DENDA'] as $type) {
                $amt = (float) ($res[strtolower($type)] ?? 0);
                if ($amt != 0.0) {
                    $this->pushPaymentDetail($paymentDetailsBuffer, $uid, $type, $amt);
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

                    $schedule->update([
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

            $arrear = $arrearsByDate->get($res['tgl_angsuran']);
            if ($arrear) {
                $woffTotal = (float) $arrear->WOFF_PCPL + (float) ($res['diskon_pokok'] ?? 0)
                    + (float) $arrear->WOFF_INT + (float) ($res['diskon_bunga'] ?? 0)
                    + (float) $arrear->WOFF_PENALTY + (float) ($res['diskon_denda'] ?? 0);

                $arrear->update([
                    'END_DATE' => $now->format('Y-m-d'),
                    'PAID_PCPL' => (float) $arrear->PAID_PCPL + (float) ($res['bayar_pokok'] ?? 0),
                    'PAID_INT' => (float) $arrear->PAID_INT + (float) ($res['bayar_bunga'] ?? 0),
                    'PAID_PENALTY' => (float) $arrear->PAID_PENALTY + (float) ($res['bayar_denda'] ?? 0),
                    'WOFF_PCPL' => (float) $arrear->WOFF_PCPL + (float) ($res['diskon_pokok'] ?? 0),
                    'WOFF_INT' => (float) $arrear->WOFF_INT + (float) ($res['diskon_bunga'] ?? 0),
                    'WOFF_PENALTY' => (float) $arrear->WOFF_PENALTY + (float) ($res['diskon_denda'] ?? 0),
                    'STATUS_REC' => $woffTotal == 0.0 ? 'S' : 'D',
                    'UPDATED_AT' => $now,
                ]);
            }

            $ttlPokok += (float) ($res['bayar_pokok'] ?? 0);
            $ttlBunga += (float) ($res['bayar_bunga'] ?? 0);
            $ttlDenda += (float) ($res['bayar_denda'] ?? 0);
            $ttlDiscPokok += (float) ($res['diskon_pokok'] ?? 0);
            $ttlDiscBunga += (float) ($res['diskon_bunga'] ?? 0);
            $ttlDiscDenda += (float) ($res['diskon_denda'] ?? 0);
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

    protected function cancelBungaMenurun(M_Kwitansi $kwitansi): void
    {
        $loanNumber = $kwitansi->LOAN_NUMBER;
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
        foreach ($scheduleBefore as $value) {
            M_CreditSchedule::create([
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
            ]);
        }

        M_Arrears::where('LOAN_NUMBER', $loanNumber)->delete();
        foreach ($arrearsBefore as $details) {
            M_Arrears::create([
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
            ]);
        }
    }

    protected function cancelPelunasan(M_Kwitansi $kwitansi): void
    {
        $loanNumber = $kwitansi->LOAN_NUMBER;
        $noInv = $kwitansi->NO_TRANSAKSI;

        $kwitansi->update(['STTS_PAYMENT' => 'CANCEL']);
        M_Payment::where('INVOICE', $noInv)->update(['STTS_RCRD' => 'CANCEL']);

        $credit = M_Credit::where('LOAN_NUMBER', $loanNumber)->first();
        if ($credit) {
            $credit->update([
                'PINALTY_PELUNASAN' => max(0.0, (float) ($credit->PINALTY_PELUNASAN ?? 0) - (float) ($kwitansi->PINALTY_PELUNASAN ?? 0)),
                'DISKON_PINALTY_PELUNASAN' => max(0.0, (float) ($credit->DISKON_PINALTY_PELUNASAN ?? 0) - (float) ($kwitansi->DISKON_PINALTY_PELUNASAN ?? 0)),
            ]);
        }

        $details = M_KwitansiDetailPelunasan::where(['no_invoice' => $noInv, 'loan_number' => $loanNumber])->get();
        $schedulesByDate = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)->get()->keyBy('PAYMENT_DATE');
        $arrearsByDate = M_Arrears::where('LOAN_NUMBER', $loanNumber)->get()->keyBy('START_DATE');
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

    protected function cancelAngsuran(Request $request, M_Kwitansi $kwitansi): void
    {
        $noInv = $kwitansi->NO_TRANSAKSI;
        $loanNumber = $kwitansi->LOAN_NUMBER;

        $kwitansi->update(['STTS_PAYMENT' => 'CANCEL']);
        M_Payment::where('INVOICE', $noInv)->update([
            'STTS_RCRD' => 'CANCEL',
            'AUTH_BY' => $request->user()->fullname ?? '',
            'AUTH_DATE' => Carbon::now(),
        ]);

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
        $arrearsByDate = M_Arrears::where('LOAN_NUMBER', $loanNumber)->get()->keyBy('START_DATE');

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

    protected function savePelunasanKwitansi(Request $request, M_Customer $customer, string $noInv): void
    {
        M_Kwitansi::create([
            'PAYMENT_TYPE' => 'pelunasan',
            'PAYMENT_ID' => Uuid::uuid7()->toString(),
            'STTS_PAYMENT' => 'PENDING',
            'NO_TRANSAKSI' => $noInv,
            'LOAN_NUMBER' => $request->LOAN_NUMBER,
            'TGL_TRANSAKSI' => Carbon::now('Asia/Jakarta'),
            'BRANCH_CODE' => $request->user()->branch_id,
            'CUST_CODE' => $customer->CUST_CODE ?? '',
            'NAMA' => $customer->NAME ?? '',
            'ALAMAT' => $customer->ADDRESS ?? '',
            'RT' => $customer->RT ?? '',
            'RW' => $customer->RW ?? '',
            'PROVINSI' => $customer->PROVINCE ?? '',
            'KOTA' => $customer->CITY ?? '',
            'KELURAHAN' => $customer->KELURAHAN ?? '',
            'KECAMATAN' => $customer->KECAMATAN ?? '',
            'METODE_PEMBAYARAN' => $request->METODE_PEMBAYARAN ?? null,
            'PINALTY_PELUNASAN' => $request->BAYAR_PINALTI ?? 0,
            'DISKON_PINALTY_PELUNASAN' => $request->DISKON_PINALTI ?? 0,
            'JUMLAH_UANG' => $request->UANG_PELANGGAN ?? 0,
            'KEMBALIAN' => $request->KEMBALIAN ?? 0,
            'PEMBULATAN' => $request->PEMBULATAN ?? 0,
            'TOTAL_BAYAR' => $request->TOTAL_BAYAR ?? 0,
            'NAMA_BANK' => $request->NAMA_BANK ?? null,
            'NO_REKENING' => $request->NO_REKENING ?? null,
            'BUKTI_TRANSFER' => $request->BUKTI_TRANSFER ?? null,
            'DISKON_FLAG' => $request->DISKON_FLAG ?? null,
            'CREATED_BY' => $request->user()->id,
            'CREATED_AT' => Carbon::now('Asia/Jakarta'),
        ]);
    }

    protected function buildPelunasanKwitansiDetails(Request $request, string $loanNumber, string $noInv): void
    {
        $schedules = M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->orderBy('PAYMENT_DATE', 'asc')
            ->get();
        $schedulesByDate = $schedules->keyBy('PAYMENT_DATE');

        $remPokok = (float) ($request->BAYAR_POKOK ?? 0);
        $remDiscPokok = (float) ($request->DISKON_POKOK ?? 0);
        $remBunga = (float) ($request->BAYAR_BUNGA ?? 0);

        $rowsByDate = [];

        foreach ($schedules as $s) {
            $tgl = $s->PAYMENT_DATE;
            $needPokok = max(0.0, (float) $s->PRINCIPAL - (float) $s->PAYMENT_VALUE_PRINCIPAL);
            $bayarPokok = min($remPokok, $needPokok);
            $remPokok -= $bayarPokok;

            $discPokok = min($remDiscPokok, max(0.0, $needPokok - $bayarPokok));
            $remDiscPokok -= $discPokok;

            $needBunga = max(0.0, (float) $s->INTEREST - (float) $s->PAYMENT_VALUE_INTEREST);
            $bayarBunga = min($remBunga, $needBunga);
            $remBunga -= $bayarBunga;
            $discBunga = max(0.0, $needBunga - $bayarBunga);

            if ($bayarPokok + $discPokok + $bayarBunga + $discBunga > 0.0) {
                $rowsByDate[$tgl] = [
                    'id' => Uuid::uuid7()->toString(),
                    'no_invoice' => $noInv,
                    'loan_number' => $loanNumber,
                    'angsuran_ke' => $s->INSTALLMENT_COUNT ?? 0,
                    'tgl_angsuran' => $tgl,
                    'installment' => $s->INSTALLMENT ?? 0,
                    'bayar_pokok' => $bayarPokok,
                    'bayar_bunga' => $bayarBunga,
                    'bayar_denda' => 0.0,
                    'diskon_pokok' => $discPokok,
                    'diskon_bunga' => $discBunga,
                    'diskon_denda' => 0.0,
                    'denda' => 0.0,
                ];
            }
        }

        $arrears = M_Arrears::where(['LOAN_NUMBER' => $loanNumber, 'STATUS_REC' => 'A'])
            ->orderBy('START_DATE', 'ASC')
            ->get();

        $remDenda = (float) ($request->BAYAR_DENDA ?? 0);
        $remDiscDenda = (float) ($request->DISKON_DENDA ?? 0);

        foreach ($arrears as $arrear) {
            $tgl = $arrear->START_DATE;
            $needDenda = max(0.0, (float) $arrear->PAST_DUE_PENALTY - (float) $arrear->PAID_PENALTY);
            if ($needDenda <= 0.0) {
                continue;
            }

            $bayarDenda = min($remDenda, $needDenda);
            $remDenda -= $bayarDenda;
            $discDenda = min($remDiscDenda, max(0.0, $needDenda - $bayarDenda));
            $remDiscDenda -= $discDenda;

            if (!isset($rowsByDate[$tgl])) {
                $schedule = $schedulesByDate->get($tgl);
                $rowsByDate[$tgl] = [
                    'id' => Uuid::uuid7()->toString(),
                    'no_invoice' => $noInv,
                    'loan_number' => $loanNumber,
                    'angsuran_ke' => $schedule->INSTALLMENT_COUNT ?? 0,
                    'tgl_angsuran' => $tgl,
                    'installment' => $schedule->INSTALLMENT ?? 0,
                    'bayar_pokok' => 0.0,
                    'bayar_bunga' => 0.0,
                    'bayar_denda' => 0.0,
                    'diskon_pokok' => 0.0,
                    'diskon_bunga' => 0.0,
                    'diskon_denda' => 0.0,
                    'denda' => 0.0,
                ];
            }

            $rowsByDate[$tgl]['bayar_denda'] = $bayarDenda;
            $rowsByDate[$tgl]['diskon_denda'] = $discDenda;
            $rowsByDate[$tgl]['denda'] = (float) ($arrear->PAST_DUE_PENALTY ?? 0);
        }

        if (!empty($rowsByDate)) {
            M_KwitansiDetailPelunasan::insert(array_values($rowsByDate));
        }
    }

    protected function saveAngsuranKwitansi(Request $request, string $noInv): void
    {
        $credit = M_Credit::with('customer')->where('LOAN_NUMBER', $request->no_facility)->firstOrFail();
        $isCashNoDiscount = $request->payment_method === 'cash' && strtolower((string) $request->bayar_dengan_diskon) !== 'ya';
        $sttsPayment = ($isCashNoDiscount && !$this->isCollectorPosition($request)) ? 'PAID' : 'PENDING';

        M_Kwitansi::firstOrCreate(
            ['NO_TRANSAKSI' => $noInv],
            [
                'PAYMENT_TYPE' => 'angsuran',
                'PAYMENT_ID' => $request->uid,
                'STTS_PAYMENT' => $sttsPayment,
                'NO_TRANSAKSI' => $noInv,
                'LOAN_NUMBER' => $request->no_facility ?? null,
                'TGL_TRANSAKSI' => Carbon::now('Asia/Jakarta')->format('d-m-Y'),
                'BRANCH_CODE' => $request->cabang ?? $request->user()->branch_id,
                'CUST_CODE' => $credit->customer['CUST_CODE'] ?? '',
                'NAMA' => $credit->customer['NAME'] ?? '',
                'ALAMAT' => $credit->customer['ADDRESS'] ?? '',
                'RT' => $credit->customer['RT'] ?? '',
                'RW' => $credit->customer['RW'] ?? '',
                'PROVINSI' => $credit->customer['PROVINCE'] ?? '',
                'KOTA' => $credit->customer['CITY'] ?? '',
                'KELURAHAN' => $credit->customer['KELURAHAN'] ?? '',
                'KECAMATAN' => $credit->customer['KECAMATAN'] ?? '',
                'METODE_PEMBAYARAN' => $request->payment_method ?? null,
                'TOTAL_BAYAR' => $request->total_bayar ?? null,
                'DISKON' => $request->diskon_tunggakan ?? null,
                'DISKON_FLAG' => $request->bayar_dengan_diskon ?? null,
                'PEMBULATAN' => $request->pembulatan ?? null,
                'KEMBALIAN' => $request->kembalian ?? null,
                'JUMLAH_UANG' => $request->jumlah_uang ?? null,
                'NAMA_BANK' => $request->nama_bank ?? null,
                'NO_REKENING' => $request->no_rekening ?? null,
                'CREATED_BY' => $request->user()->id,
                'CREATED_AT' => Carbon::now('Asia/Jakarta'),
            ]
        );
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
