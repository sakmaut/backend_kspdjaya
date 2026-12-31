<?php

namespace App\Http\PaymentV2\Kwitansi;

use App\Models\M_Arrears;
use App\Models\M_Credit;
use App\Models\M_CreditSchedule;
use App\Models\M_Customer;
use App\Models\M_Kwitansi;
use App\Models\M_KwitansiDetailPelunasan;
use App\Models\M_KwitansiStructurDetail;
use App\Services\Kwitansi\KwitansiService;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

class S_KwitansiV2
{
    public function __construct(
        protected KwitansiService $kwitansiService,
        protected R_KwitansiV2 $repository
    ) {}

    public function ensureNoPendingTransaction(string $loanNumber): void
    {
        $pending = M_Kwitansi::where('LOAN_NUMBER', (string) $loanNumber)
            ->whereIn('STTS_PAYMENT', ['PENDING', 'WAITING CANCEL'])
            ->lockForUpdate()
            ->first();

        if ($pending) {
            throw new Exception(
                "Kontrak {$loanNumber} masih memiliki transaksi {$pending->STTS_PAYMENT} ({$pending->NO_TRANSAKSI}). Selesaikan/approve terlebih dahulu.",
                422
            );
        }
    }

    public function getPaymentList(Request $request)
    {
        return $this->repository->getPaymentList($request);
    }

    public function getPendingPaymentList(Request $request)
    {
        return $this->repository->getPendingPaymentList($request);
    }

    public function getCancelList(Request $request)
    {
        return $this->repository->getCancelList($request);
    }

    public function createPokokSebagian(Request $request): M_Kwitansi
    {
        return $this->kwitansiService->create($request, 'pokok_sebagian');
    }

    public function savePelunasanKwitansi(Request $request, M_Customer $customer, string $noInv): void
    {
        M_Kwitansi::create([
            'PAYMENT_TYPE' => 'pelunasan',
            'PAYMENT_ID' => Uuid::uuid7()->toString(),
            'STTS_PAYMENT' => 'PENDING',
            'NO_TRANSAKSI' => $noInv,
            'LOAN_NUMBER' => (string) $request->LOAN_NUMBER,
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
            'TAGIH_POKOK' => $request->SISA_POKOK ?? 0,
            'TAGIH_BUNGA' => $request->TUNGGAKAN_BUNGA ?? 0,
            'TAGIH_DENDA' => $request->DENDA ?? 0,
            'BAYAR_POKOK' => $request->BAYAR_POKOK ?? 0,
            'BAYAR_BUNGA' => $request->BAYAR_BUNGA ?? 0,
            'BAYAR_DENDA' => $request->BAYAR_DENDA ?? 0,
            'DISKON_POKOK' => $request->DISKON_POKOK ?? 0,
            'DISKON_BUNGA' => $request->DISKON_BUNGA ?? 0,
            'DISKON_DENDA' => $request->DISKON_DENDA ?? 0,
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

    public function saveAngsuranKwitansi(Request $request, string $noInv, bool $isCollector): void
    {
        $credit = M_Credit::with('customer')->where('LOAN_NUMBER', (string) $request->no_facility)->firstOrFail();
        $isCashNoDiscount = $request->payment_method === 'cash' && strtolower((string) $request->bayar_dengan_diskon) !== 'ya';
        $sttsPayment = ($isCashNoDiscount && !$isCollector) ? 'PAID' : 'PENDING';

        M_Kwitansi::firstOrCreate(
            ['NO_TRANSAKSI' => $noInv],
            [
                'PAYMENT_TYPE' => 'angsuran',
                'PAYMENT_ID' => $request->uid,
                'STTS_PAYMENT' => $sttsPayment,
                'NO_TRANSAKSI' => $noInv,
                'LOAN_NUMBER' => $request->no_facility ? (string) $request->no_facility : null,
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

    public function insertPelunasanDetails(string $loanNumber, string $noInv, array $allocations): void
    {
        $rows = [];
        foreach ($allocations as $item) {
            $rows[] = [
                'id' => Uuid::uuid7()->toString(),
                'no_invoice' => $noInv,
                'loan_number' => (string) $loanNumber,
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

    public function buildPelunasanKwitansiDetails(Request $request, string $loanNumber, string $noInv): void
    {
        $schedules = M_CreditSchedule::where('LOAN_NUMBER', (string) $loanNumber)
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
                    'loan_number' => (string) $loanNumber,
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

        $arrears = M_Arrears::where(['LOAN_NUMBER' => (string) $loanNumber, 'STATUS_REC' => 'A'])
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
                    'loan_number' => (string) $loanNumber,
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

    public function saveAngsuranStructureDetails(string $noInv, array $rows, bool $isDiscount): void
    {
        $insertRows = [];
        foreach ($rows as $res) {
            if ($res['bayar_angsuran'] != 0 || $res['bayar_denda'] != 0 || $isDiscount) {
                $insertRows[] = [
                    'id' => Uuid::uuid7()->toString(),
                    'no_invoice' => $noInv,
                    'key' => $res['key'] ?? '',
                    'loan_number' => (string) ($res['loan_number'] ?? ''),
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
                ];
            }
        }

        if (!empty($insertRows)) {
            M_KwitansiStructurDetail::insert($insertRows);
        }
    }
}
