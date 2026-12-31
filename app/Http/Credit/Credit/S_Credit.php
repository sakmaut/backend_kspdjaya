<?php

namespace App\Http\Credit\Credit;

use App\Http\Controllers\API\LocationStatus;
use App\Http\Controllers\API\Service\OrderValidationService;
use App\Http\Credit\Credit\R_Credit;
use App\Http\Credit\Credit\S_Amortization;
use App\Http\Master\MsRateRanges\R_MsRateRanges;
use App\Http\Master\TrxTransaksi\S_TrxTransaksi;
use App\Http\Resources\R_CreditCancelLog;
use App\Models\M_CrApplication;
use App\Models\M_Credit;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class S_Credit
{
    private const SALDO_FEES = [
        'bulanan' => [
            'PROMO_FEE'   => 'IN',
            'DANA_PROGRAM' => 'IN',
            'SUPPORT_DIVISI' => 'IN'
        ],
        'musiman' => [
            'PROMO_FEE'   => 'IN',
            'DANA_PROGRAM' => 'IN',
            'SUPPORT_DIVISI' => 'IN'
        ],
        'bunga_menurun' => [
            'PROMO_FEE'    => 'IN',
            'DANA_PROGRAM' => 'IN',
            'SUPPORT_DIVISI' => 'IN'
        ],
    ];

    private const SALDO_FEE_LABELS = [
        'PROMO_FEE'      => 'Biaya Promo',
        'DANA_PROGRAM'   => 'Dana Program',
        'SUPPORT_DIVISI' => 'Support Divisi',
    ];

    public function __construct(
        protected R_Credit $repository,
        protected S_Amortization $amortization,
        protected LocationStatus $locationStatus,
        protected OrderValidationService $validationService,
        protected S_TrxTransaksi $trxTransaksi,
        protected R_MsRateRanges $rateRanges
    ) {}

    public function handlePk(Request $request): array
    {
        return DB::transaction(function () use ($request) {
            $application = $this->repository->findApplicationWithDetails((string) $request->order_number);

            if (!$application) {
                throw new Exception("Order Number Is Not Exist", 404);
            }

            return $this->buildPkPayload($request, $application);
        });
    }

    public function pkCancel(Request $request): array
    {
        $orderNumber = (string) $request->order_number;
        $reqFlag = (string) $request->req_flag;

        if ($reqFlag === 'revisi') {
            return $this->handleRevisi($request, $orderNumber);
        }

        if ($reqFlag === 'cancel') {
            return $this->handleCancel($request, $orderNumber) ?? [];
        }

        throw new Exception("Request Flag Not Valid", 404);
    }

    public function pkCancelList()
    {
        return R_CreditCancelLog::collection($this->repository->getPendingCancelLogs());
    }

    public function creditCancel(Request $request): array
    {
        $loanNumber = (string) $request->LoanNumber;
        $credit = $this->repository->findActiveCreditByLoanNumber($loanNumber);

        if (!$credit) {
            return [
                'http_status' => 404,
                'body' => ['message' => 'Loan Number Not Exist', 'status' => 404],
            ];
        }

        $credit->update([
            'STATUS_REC' => 'CANCEL',
            'STATUS' => 'D',
            'DELETED_BY' => $request->user()->id,
            'DELETED_AT' => now(),
        ]);

        $this->repository->markSchedulesPaidByLoanNumber($loanNumber);

        return [
            'http_status' => 200,
            'body' => ['message' => 'Credit successfully cancelled', 'status' => 200],
        ];
    }

    public function checkCollateral(Request $request): array
    {
        if (collect($request->jaminan)->isNotEmpty()) {
            foreach ($request->jaminan as $result) {
                $matches = $this->repository->checkCollateralExists($result['type'], $result['number']);

                if ($matches->isNotEmpty()) {
                    return [
                        'http_status' => 400,
                        'body' => [
                            'status' => false,
                            'message' => "ADA JAMINAN YANG AKTIF BANGSAT",
                            'data' => $matches->first()->LOAN_NUMBER,
                        ],
                    ];
                }
            }
        }

        return [
            'http_status' => 200,
            'body' => ['status' => true, 'message' => "Aman Cuk"],
        ];
    }

    private function buildPkPayload(Request $request, M_CrApplication $data): array
    {
        $crPersonal = $data->cr_personal;
        $crGuarantor = $data->cr_guarantors;
        $crSpouse = $data->cr_spouse;
        $guaranteeVehicles = $data->guarantee_vehicles;
        $pihak1 = $data->getKaposByBranch?->getKapos;

        $existingCredit = $data->credits->first();
        $creditCount = $data->credits->count();

        $setTglAwal = $this->setDate();
        $setDateGenerate = $this->setDateGenerate();
        $isCreateAction = !$existingCredit && $creditCount <= 1 && $request->flag === 'yes';

        $schedule = [];
        $generatedSchedule = [];

        if ($existingCredit && !empty($existingCredit->LOAN_NUMBER)) {
            $no = 1;
            foreach ($existingCredit->schedules as $item) {
                $schedule[] = [
                    'angsuran_ke' => $no++,
                    'tgl_angsuran' => $item['PAYMENT_DATE'],
                    'pokok' => $item['PRINCIPAL'],
                    'bunga' => $item['INTEREST'],
                    'total_angsuran' => $item['INSTALLMENT'],
                    'baki_debet' => $item['PRINCIPAL_REMAINS'],
                ];
            }
        } else {
            $generatedSchedule = $this->amortization->generate((string) $data->INSTALLMENT_TYPE, $setDateGenerate, $data);
        }

        $loanNumber = $isCreateAction ? generateCode($request, 'credit', 'LOAN_NUMBER') : null;
        $ktp = $crPersonal->ID_NUMBER ?? null;
        $kk = $crPersonal->KK ?? null;

        $payload = [
            'no_perjanjian' => $isCreateAction ? $loanNumber : ($existingCredit->LOAN_NUMBER ?? null),
            'cabang' => 'CABANG ' . strtoupper($pihak1->name ?? ''),
            'kota' => strtoupper($pihak1->city ?? ''),
            'alamat_kantor' => strtoupper($pihak1->address ?? ''),
            'tgl_cetak' => $existingCredit ? Carbon::parse($existingCredit->CREATED_AT)->format('Y-m-d') : null,
            'tgl_awal_angsuran' => $existingCredit
                ? Carbon::parse($existingCredit->INSTALLMENT_DATE)->format('Y-m-d')
                : Carbon::parse($setTglAwal)->format('Y-m-d'),
            'flag' => $existingCredit ? 1 : 0,
            'pihak_1' => [
                'nama' => strtoupper($pihak1->fullname ?? ''),
                'jabatan' => strtoupper($pihak1->position ?? ''),
                'no_ktp' => strtoupper($pihak1->no_ktp ?? ''),
                'alamat' => strtoupper($pihak1->alamat ?? ''),
            ],
            'pihak_2' => [
                'nama' => strtoupper($crPersonal->NAME ?? ''),
                'no_identitas' => strtoupper($crPersonal->ID_NUMBER ?? ''),
                'alamat' => strtoupper($this->formatPersonalAddress($crPersonal)),
            ],
            'penjamin' => $this->mapGuarantors($crGuarantor),
            'pasangan' => [
                'nama_pasangan' => $crSpouse->NAME ?? null,
                'tmptlahir_pasangan' => $crSpouse->BIRTHPLACE ?? null,
                'pekerjaan_pasangan' => $crSpouse->OCCUPATION ?? null,
                'tgllahir_pasangan' => $crSpouse->BIRTHDATE ?? null,
                'alamat_pasangan' => $crSpouse->ADDRESS ?? null,
            ],
            'pokok_margin' => bilanganCreditFormat($data->INSTALLMENT_TYPE === 'bunga_menurun' ? $data->SUBMISSION_VALUE : $data->POKOK_PEMBAYARAN) ?? null,
            'tenor' => bilanganCreditFormat($data->TENOR, false) ?? null,
            'credit_id' => $existingCredit ? $existingCredit->ID : null,
            'tgl_awal_pk' => $existingCredit ? $this->setCreatedAt($existingCredit->CREATED_AT) : parseDatetoYMD($setDateGenerate),
            'tgl_akhir_pk' => $existingCredit
                ? Carbon::parse($existingCredit->END_DATE)->format('Y-m-d')
                : Carbon::parse($setDateGenerate)->addMonths((int) $data->TENOR)->format('Y-m-d'),
            'angsuran' => bilanganCreditFormat($data->INSTALLMENT) ?? null,
            'opt_periode' => $data->OPT_PERIODE ?? null,
            'jaminan' => $this->mapJaminan($existingCredit, $guaranteeVehicles),
            'order_validation' => $this->validationService->validate(
                [
                    'OrderNumber' => $request->order_number,
                    'KTP' => $ktp,
                    'KK' => $kk,
                ],
                $guaranteeVehicles
            ),
            'struktur' => ($existingCredit && !empty($existingCredit->LOAN_NUMBER)) ? $schedule : $generatedSchedule,
        ];

        if (empty($data->TENOR) || $data->TENOR == 0) {
            $payload['order_validation'][] = "Tenor Tidak Boleh Kosong";
        }

        if ($isCreateAction) {
            $this->persistCreditOrder(
                $request,
                $data,
                $loanNumber,
                $generatedSchedule,
                $setTglAwal,
                $setDateGenerate
            );
        }

        return $payload;
    }

    private function persistCreditOrder(
        Request $request,
        M_CrApplication $data,
        string $loanNumber,
        array $generatedSchedule,
        string $setDate,
        string $setDateGenerate
    ): void {
        $crPersonal = $data->cr_personal;

        if ($this->repository->countActiveCreditsByIdNumber($crPersonal->ID_NUMBER) > 2) {
            throw new Exception("Loan Number Active Is 2", 500);
        }

        if ($this->repository->loanNumberExists($loanNumber)) {
            throw new Exception("Loan Number Exist", 500);
        }

        $creditUuid = Uuid::uuid7()->toString();
        $custCode = generateCustCode($request, 'customer', 'CUST_CODE');
        $crOrder = $data->cr_oder;
        $crSpouse = $data->cr_spouse;
        $existingCustomer = $this->repository->findCustomerByIdNumber($crPersonal->ID_NUMBER, true);
        $now = Carbon::now('Asia/Jakarta');

        $this->insertCredit($creditUuid, $request, $data, $loanNumber, count($generatedSchedule), $custCode, $existingCustomer, $setDate, $setDateGenerate, $now);
        $this->insertCreditSchedules($loanNumber, $generatedSchedule);

        $resolvedCustCode = $this->upsertCustomer($request, $data, $crPersonal, $crOrder, $existingCustomer, $custCode, $now);
        $this->upsertCustomerExtra($data, $crSpouse, $crOrder, $resolvedCustCode);
        $this->insertVehicleCollaterals($request, $data, $creditUuid, $loanNumber, $now);
        $this->insertCertificationCollaterals($request, $data, $creditUuid, $now);

        if ($data->INSTALLMENT_TYPE === 'bunga_menurun') {
            $this->createBungaMenurunAutoPayment($request, $data, $crPersonal, $loanNumber);
        }

        $this->postFeesToSaldo($request, $data, $loanNumber);
    }

    private function insertCredit(
        string $uuid,
        Request $request,
        M_CrApplication $data,
        string $loanNumber,
        int $installmentCount,
        string $custCode,
        ?object $existingCustomer,
        string $setDate,
        string $setDateGenerate,
        Carbon $now
    ): void {
        $survey = $data->cr_survey;
        $tenor = (int) $data->TENOR;
        $totalPrincipal = $data->SUBMISSION_VALUE + ($data->TOTAL_ADMIN ?? 0);
        $totalInterest = $data->INSTALLMENT_TYPE === 'bunga_menurun'
            ? ($totalPrincipal * 0.03) * $tenor
            : $data->TOTAL_INTEREST;

        $this->repository->createCredit([
            'ID' => $uuid,
            'LOAN_NUMBER' => $loanNumber,
            'CUST_CODE' => $existingCustomer ? $existingCustomer->CUST_CODE : $custCode,
            'STATUS_REC' => 'AC',
            'BRANCH' => $data->BRANCH,
            'ORDER_NUMBER' => $data->ORDER_NUMBER,
            'STATUS' => 'A',
            'MCF_ID' => $survey->created_by ?? null,
            'ENTRY_DATE' => $setDateGenerate,
            'END_DATE' => Carbon::parse($setDateGenerate)->addMonths($tenor)->format('Y-m-d'),
            'FIRST_ARR_DATE' => null,
            'INSTALLMENT_DATE' => $setDate,
            'PCPL_ORI' => $totalPrincipal,
            'INTRST_ORI' => $totalInterest ?? 0,
            'PAID_PRINCIPAL' => 0,
            'PAID_INTEREST' => 0,
            'PAID_PENALTY' => 0,
            'DUE_PRINCIPAL' => 0,
            'DUE_INTEREST' => 0,
            'DUE_PENALTY' => 0,
            'CREDIT_TYPE' => $data->INSTALLMENT_TYPE ?? null,
            'INSTALLMENT_COUNT' => $installmentCount,
            'PERIOD' => $tenor,
            'INSTALLMENT' => $data->INSTALLMENT,
            'FLAT_RATE' => $data->FLAT_RATE ?? null,
            'EFF_RATE' => $data->EFF_RATE ?? null,
            'INTEREST_RATE' => $data->INTEREST_RATE ?? 0,
            'TOTAL_ADMIN' => $data->TOTAL_ADMIN ?? 0,
            'ALL_FEE' => json_encode($data->ALL_FEE ?? []),
            'PENALTY_RATE' => '5',
            'VERSION' => 1,
            'CREATED_BY' => $request->user()->id,
            'CREATED_AT' => $now
        ]);
    }

    private function insertCreditSchedules(string $loanNumber, array $generatedSchedule): void
    {
        $no = 1;
        $rows = [];
        foreach ($generatedSchedule as $list) {
            $rows[] = [
                'ID' => Uuid::uuid7()->toString(),
                'LOAN_NUMBER' => $loanNumber,
                'INSTALLMENT_COUNT' => $no++,
                'PAYMENT_DATE' => parseDatetoYMD($list['tgl_angsuran']),
                'PRINCIPAL' => $list['pokok'],
                'INTEREST' => $list['bunga'],
                'INSTALLMENT' => $list['total_angsuran'],
                'PRINCIPAL_REMAINS' => $list['baki_debet'],
            ];
        }

        $this->repository->insertCreditSchedules($rows);
    }

    private function upsertCustomer(
        Request $request,
        M_CrApplication $data,
        object $crPersonal,
        ?object $crOrder,
        ?object $existingCustomer,
        string $custCode,
        Carbon $now
    ): string {
        $attachments = $this->repository->getLatestSurveyDocuments($data->CR_SURVEY_ID, ['ktp', 'kk', 'ktp_pasangan']);

        $customerData = [
            'NAME' => $crPersonal->NAME,
            'ALIAS' => $crPersonal->ALIAS,
            'GENDER' => $crPersonal->GENDER,
            'BIRTHPLACE' => $crPersonal->BIRTHPLACE,
            'BIRTHDATE' => $crPersonal->BIRTHDATE,
            'BLOOD_TYPE' => $crPersonal->BLOOD_TYPE,
            'MOTHER_NAME' => $crOrder->MOTHER_NAME ?? null,
            'NPWP' => $crOrder->NO_NPWP ?? null,
            'MARTIAL_STATUS' => $crPersonal->MARTIAL_STATUS,
            'MARTIAL_DATE' => $crPersonal->MARTIAL_DATE,
            'ID_TYPE' => $crPersonal->ID_TYPE,
            'ID_NUMBER' => $crPersonal->ID_NUMBER,
            'KK_NUMBER' => $crPersonal->KK,
            'ID_ISSUE_DATE' => $crPersonal->ID_ISSUE_DATE,
            'ID_VALID_DATE' => $crPersonal->ID_VALID_DATE,
            'ADDRESS' => $crPersonal->ADDRESS,
            'RT' => $crPersonal->RT,
            'RW' => $crPersonal->RW,
            'PROVINCE' => $crPersonal->PROVINCE,
            'CITY' => $crPersonal->CITY,
            'KELURAHAN' => $crPersonal->KELURAHAN,
            'KECAMATAN' => $crPersonal->KECAMATAN,
            'ZIP_CODE' => $crPersonal->ZIP_CODE,
            'KK' => $crPersonal->KK,
            'CITIZEN' => $crPersonal->CITIZEN,
            'INS_ADDRESS' => $crPersonal->INS_ADDRESS,
            'INS_RT' => $crPersonal->INS_RT,
            'INS_RW' => $crPersonal->INS_RW,
            'INS_PROVINCE' => $crPersonal->INS_PROVINCE,
            'INS_CITY' => $crPersonal->INS_CITY,
            'INS_KELURAHAN' => $crPersonal->INS_KELURAHAN,
            'INS_KECAMATAN' => $crPersonal->INS_KECAMATAN,
            'INS_ZIP_CODE' => $crPersonal->INS_ZIP_CODE,
            'OCCUPATION' => $crPersonal->OCCUPATION,
            'OCCUPATION_ON_ID' => $crPersonal->OCCUPATION_ON_ID,
            'INCOME' => $crOrder->INCOME_PERSONAL ?? null,
            'RELIGION' => $crPersonal->RELIGION,
            'EDUCATION' => $crPersonal->EDUCATION,
            'PROPERTY_STATUS' => $crPersonal->PROPERTY_STATUS,
            'PHONE_HOUSE' => $crPersonal->PHONE_HOUSE,
            'PHONE_PERSONAL' => $crPersonal->PHONE_PERSONAL,
            'PHONE_OFFICE' => $crPersonal->PHONE_OFFICE,
            'EXT_1' => $crPersonal->EXT_1,
            'EXT_2' => $crPersonal->EXT_2,
            'VERSION' => 1,
            'CREATE_DATE' => $now,
            'CREATE_USER' => $request->user()->id,
        ];

        if (!$existingCustomer) {
            $customerData['ID'] = Uuid::uuid7()->toString();
            $customerData['CUST_CODE'] = $custCode;
            $created = $this->repository->createCustomer($customerData);
            $this->repository->replaceCustomerDocuments($created->ID, $attachments);

            return $custCode;
        }

        $existingCustomer->update($customerData);
        $this->repository->replaceCustomerDocuments($existingCustomer->ID, $attachments);

        return $existingCustomer->CUST_CODE;
    }

    private function upsertCustomerExtra(
        M_CrApplication $data,
        ?object $crSpouse,
        ?object $crOrder,
        string $custCode
    ): void {
        $crPersonalExtra = $data->cr_personal_extra;
        $existingExtra = $this->repository->findCustomerExtraByCustCode($custCode);

        $extraData = [
            'OTHER_OCCUPATION_1' => $crPersonalExtra->OTHER_OCCUPATION_1 ?? null,
            'OTHER_OCCUPATION_2' => $crPersonalExtra->OTHER_OCCUPATION_2 ?? null,
            'SPOUSE_NAME' => $crSpouse->NAME ?? null,
            'SPOUSE_BIRTHPLACE' => $crSpouse->BIRTHPLACE ?? null,
            'SPOUSE_BIRTHDATE' => $crSpouse->BIRTHDATE ?? null,
            'SPOUSE_ID_NUMBER' => $crSpouse->NUMBER_IDENTITY ?? null,
            'SPOUSE_INCOME' => $crOrder->INCOME_SPOUSE ?? null,
            'SPOUSE_ADDRESS' => $crSpouse->ADDRESS ?? null,
            'SPOUSE_OCCUPATION' => $crSpouse->OCCUPATION ?? null,
            'SPOUSE_RT' => null,
            'SPOUSE_RW' => null,
            'SPOUSE_PROVINCE' => null,
            'SPOUSE_CITY' => null,
            'SPOUSE_KELURAHAN' => null,
            'SPOUSE_KECAMATAN' => null,
            'SPOUSE_ZIP_CODE' => null,
            'INS_ADDRESS' => null,
            'INS_RT' => null,
            'INS_RW' => null,
            'INS_PROVINCE' => null,
            'INS_CITY' => null,
            'INS_KELURAHAN' => null,
            'INS_KECAMATAN' => null,
            'INS_ZIP_CODE' => null,
            'EMERGENCY_NAME' => $crPersonalExtra->EMERGENCY_NAME ?? null,
            'EMERGENCY_ADDRESS' => $crPersonalExtra->EMERGENCY_ADDRESS ?? null,
            'EMERGENCY_RT' => $crPersonalExtra->EMERGENCY_RT ?? null,
            'EMERGENCY_RW' => $crPersonalExtra->EMERGENCY_RW ?? null,
            'EMERGENCY_PROVINCE' => $crPersonalExtra->EMERGENCY_PROVINCE ?? null,
            'EMERGENCYL_CITY' => $crPersonalExtra->EMERGENCY_CITY ?? null,
            'EMERGENCY_KELURAHAN' => $crPersonalExtra->EMERGENCY_KELURAHAN ?? null,
            'EMERGENCYL_KECAMATAN' => $crPersonalExtra->EMERGENCY_KECAMATAN ?? null,
            'EMERGENCY_ZIP_CODE' => $crPersonalExtra->EMERGENCY_ZIP_CODE ?? null,
            'EMERGENCY_PHONE_HOUSE' => $crPersonalExtra->EMERGENCY_PHONE_HOUSE ?? null,
            'EMERGENCY_PHONE_PERSONAL' => $crPersonalExtra->EMERGENCY_PHONE_PERSONAL ?? null,
        ];

        if (!$existingExtra) {
            $extraData['ID'] = Uuid::uuid7()->toString();
            $extraData['CUST_CODE'] = $custCode;
            $this->repository->createCustomerExtra($extraData);
            return;
        }

        $existingExtra->update($extraData);
    }

    private function insertVehicleCollaterals(
        Request $request,
        M_CrApplication $data,
        string $creditId,
        string $loanNumber,
        Carbon $now
    ): void {
        $guaranteeVehicles = $data->guarantee_vehicles;
        if ($guaranteeVehicles->isEmpty()) {
            return;
        }

        $docs = $this->repository->getLatestSurveyDocuments(
            $data->CR_SURVEY_ID,
            ['no_rangka', 'no_mesin', 'stnk', 'depan', 'belakang', 'kanan', 'kiri']
        );

        $headerId = !empty($docs) ? (end($docs)->COUNTER_ID ?? '') : '';

        foreach ($guaranteeVehicles as $res) {
            $collateral = $this->repository->createCollateral([
                'HEADER_ID' => $headerId,
                'CR_CREDIT_ID' => $creditId,
                'VEHICLE_TYPE' => $res->VEHICLE_TYPE ?? '',
                'TYPE' => $res->TYPE ?? null,
                'BRAND' => $res->BRAND ?? null,
                'PRODUCTION_YEAR' => $res->PRODUCTION_YEAR ?? null,
                'COLOR' => $res->COLOR ?? null,
                'ON_BEHALF' => $res->ON_BEHALF ?? null,
                'POLICE_NUMBER' => isset($res->POLICE_NUMBER) ? preg_replace('/[^a-zA-Z0-9]/', '', $res->POLICE_NUMBER) : null,
                'CHASIS_NUMBER' => $res->CHASIS_NUMBER ?? null,
                'ENGINE_NUMBER' => $res->ENGINE_NUMBER ?? null,
                'BPKB_NUMBER' => isset($res->BPKB_NUMBER) ? preg_replace('/[^a-zA-Z0-9]/', '', $res->BPKB_NUMBER) : null,
                'BPKB_ADDRESS' => $res->BPKB_ADDRESS ?? null,
                'STNK_NUMBER' => $res->STNK_NUMBER ?? null,
                'INVOICE_NUMBER' => $res->INVOICE_NUMBER ?? null,
                'STNK_VALID_DATE' => $res->STNK_VALID_DATE ?? null,
                'VALUE' => $res->VALUE ?? null,
                'LOCATION_BRANCH' => $data->BRANCH,
                'COLLATERAL_FLAG' => $data->BRANCH,
                'STATUS' => 'NORMAL',
                'VERSION' => 1,
                'CREATE_DATE' => $now,
                'CREATE_BY' => $request->user()->id,
            ]);

            $this->locationStatus->createLocationStatusLog($collateral->ID, $data->BRANCH, 'NEW ' . $loanNumber);
            $this->repository->insertCollateralDocuments($collateral->ID, $docs);
        }
    }

    private function insertCertificationCollaterals(Request $request, M_CrApplication $data, string $creditId, Carbon $now): void
    {
        $certifications = $data->guarantee_certifications;
        if ($certifications->isEmpty()) {
            return;
        }

        $docs = $this->repository->getLatestSurveyDocuments($data->CR_SURVEY_ID, ['sertifikat']);

        foreach ($certifications as $res) {
            $collateral = $this->repository->createCollateralCertification([
                'HEADER_ID' => '',
                'CR_CREDIT_ID' => $creditId,
                'STATUS_JAMINAN' => $res->STATUS_JAMINAN,
                'NO_SERTIFIKAT' => $res->NO_SERTIFIKAT,
                'STATUS_KEPEMILIKAN' => $res->STATUS_KEPEMILIKAN,
                'IMB' => $res->IMB,
                'LUAS_TANAH' => $res->LUAS_TANAH,
                'LUAS_BANGUNAN' => $res->LUAS_BANGUNAN,
                'LOKASI' => $res->LOKASI,
                'PROVINSI' => $res->PROVINSI,
                'KAB_KOTA' => $res->KAB_KOTA,
                'KECAMATAN' => $res->KECAMATAN,
                'DESA' => $res->DESA,
                'ATAS_NAMA' => $res->ATAS_NAMA,
                'NILAI' => $res->NILAI,
                'LOCATION' => $data->BRANCH,
                'COLLATERAL_FLAG' => $data->BRANCH,
                'VERSION' => 1,
                'CREATE_DATE' => $now,
                'CREATE_BY' => $request->user()->id,
            ]);

            $this->repository->createLocationStatus([
                'COLLATERAL_ID' => $collateral->id,
                'TYPE' => 'sertifikat',
                'STATUS' => 'NORMAL',
                'COLLATERAL_FLAG' => $data->BRANCH,
                'CREATED_BY' => $request->user()->id,
                'CREATED_AT' => $now,
            ]);

            $this->repository->insertCollateralDocuments($collateral->ID, $docs);
        }
    }

    private function createBungaMenurunAutoPayment(Request $request, M_CrApplication $data, ?object $crPersonal, string $loanNumber): void
    {
        $uid = Uuid::uuid7()->toString();
        $branchCode = $data->branch?->CODE_NUMBER ?? '';
        $interestFee = (float) ($data->INSTALLMENT ?? 0);

        $plafond = (float) $data->SUBMISSION_VALUE;
        $tenor = (int) $data->TENOR;

        $ranges = $this->rateRanges->findFeeByKode('bunga_menurun', $plafond, $tenor, 'ADMIN_PROSES');

        if ($ranges->isEmpty()) {
            throw new Exception("Fee ADMIN_PROSES tidak ditemukan untuk plafon dan tenor ini", 422);
        }

        if ($ranges->count() > 1) {
            $daftar = $ranges
                ->map(fn($range) => number_format($range->min_nominal, 0, ',', '.')
                    . ' - ' . ($range->max_nominal === null
                        ? 'tanpa batas'
                        : number_format($range->max_nominal, 0, ',', '.')))
                ->implode('; ');

            throw new Exception(
                "Range rate bunga menurun tumpang tindih untuk plafon "
                    . number_format($plafond, 0, ',', '.') . ": {$daftar}. Perbaiki master rate.",
                422
            );
        }

        $processFee = (float) $ranges->first()->schemes->first()?->fees->first()?->nominal ?? 0;

        $this->repository->createAutoPaymentBungaMenurun([
            'ID' => $uid,
            'ACC_KEY' => 'bunga_menurun_fee',
            'STTS_RCRD' => 'PAID',
            'INVOICE' => 'AUTO-PAYMENT',
            'ACC_NUM' => $crPersonal->NAME ?? '',
            'PAYMENT_METHOD' => 'cash',
            'BRANCH' => $branchCode,
            'LOAN_NUM' => $loanNumber,
            'VALUE_DATE' => null,
            'ENTRY_DATE' => now(),
            'TITLE' => 'Fee Bunga Menurun',
            'ORIGINAL_AMOUNT' => $interestFee + $processFee,
            'USER_ID' => $request->user()->id,
            'AUTH_BY' => $request->user()->fullname ?? '',
            'AUTH_DATE' => now(),
        ], $interestFee, $processFee);
    }

    // private function createBungaMenurunAutoPayment(Request $request, M_CrApplication $data, ?object $crPersonal, string $loanNumber): void
    // {
    //     $uid = Uuid::uuid7()->toString();
    //     $branchCode = $this->repository->findBranch($data->BRANCH)->CODE_NUMBER ?? '';
    //     $interestFee = (float) ($data->INSTALLMENT ?? 0);
    //     $processFee = (float) ($data->TOTAL_ADMIN ?? 0);

    //     $this->repository->createAutoPaymentBungaMenurun([
    //         'ID' => $uid,
    //         'ACC_KEY' => 'bunga_menurun_fee',
    //         'STTS_RCRD' => 'PAID',
    //         'INVOICE' => 'AUTO-PAYMENT',
    //         'ACC_NUM' => $crPersonal->NAME ?? '',
    //         'PAYMENT_METHOD' => 'cash',
    //         'BRANCH' => $branchCode,
    //         'LOAN_NUM' => $loanNumber,
    //         'VALUE_DATE' => null,
    //         'ENTRY_DATE' => now(),
    //         'TITLE' => 'Fee Bunga Menurun',
    //         'ORIGINAL_AMOUNT' => $interestFee + $processFee,
    //         'USER_ID' => $request->user()->id,
    //         'AUTH_BY' => $request->user()->fullname ?? '',
    //         'AUTH_DATE' => now(),
    //     ], $interestFee, $processFee);
    // }

    private function postFeesToSaldo(Request $request, M_CrApplication $data, string $loanNumber)
    {
        $kategori = strtolower((string) $data->INSTALLMENT_TYPE);
        $rules    = self::SALDO_FEES[$kategori] ?? [];

        if (empty($rules)) {
            return;
        }

        $fees = $this->parseAllFee($data->ALL_FEE)->pluck('nominal', 'kode');

        $branchId     = (string) $data->BRANCH;
        $branchName   = $data->branch?->NAME ?? '';
        $customerName = strtoupper($data->cr_personal->NAME ?? '');
        $tipeAngsuran = $data->INSTALLMENT_TYPE ?? '';

        foreach ($rules as $kode => $type) {
            $nominal = (float) ($fees[$kode] ?? 0);

            if ($nominal <= 0) {
                continue;
            }

            $label = self::SALDO_FEE_LABELS[$kode] ?? $kode;

            $this->trxTransaksi->post(
                $branchId,
                $branchName,
                $type,
                $nominal,
                "{$label} Pinjaman {$loanNumber} a.n. {$customerName}",
                $request->user()->id,
                [
                    'no_kontrak'    => $loanNumber,
                    'nama_customer' => $customerName,
                    'tipe_angsuran' => $tipeAngsuran,
                    'ket_dana'      => str_replace('_', ' ', $kode),
                ]
            );
        }
    }

    private function parseAllFee(mixed $allFee): Collection
    {
        while (is_string($allFee)) {
            $allFee = json_decode($allFee, true);
        }

        return collect($allFee ?? []);
    }

    private function handleRevisi(Request $request, string $orderNumber): array
    {
        if ($this->repository->hasCreditByOrderNumber($orderNumber)) {
            throw new Exception("Order Number Has Created Order, You Must Cancelled", 404);
        }

        $application = $this->repository->findApplicationByOrderNumber($orderNumber);
        if (!$application) {
            throw new Exception("Order Number {$orderNumber} No Exist", 404);
        }

        $this->updateApproval($request, $application, 'REORADM', 'revisi admin');

        return ['message' => "Success Revisi Order"];
    }

    private function handleCancel(Request $request, string $orderNumber): ?array
    {
        $credit = $this->repository->findActiveCreditByOrderNumber($orderNumber);
        if (!$credit) {
            throw new Exception("Order Number Not Exist", 404);
        }

        $now = Carbon::now('Asia/Jakarta');

        $this->repository->createCancelLog([
            'CREDIT_ID' => $orderNumber,
            'REQUEST_FLAG' => 'CANCEL',
            'REQUEST_BY' => $request->user()->id ?? '',
            'REQUEST_BRANCH' => $request->user()->branch_id ?? '',
            'REQUEST_DATE' => $now,
            'REQUEST_DESCR' => $request->descr ?? '',
        ]);

        $application = $this->repository->findApplicationByOrderNumber($credit->ORDER_NUMBER);
        if ($application) {
            $this->updateApproval($request, $application, 'REQCANCELHO', 'menunggu cancel order');
        }

        if (strtolower((string) $request->user()->position) === 'ho' && !empty($request->flag)) {
            return $this->processHoApproval($request, $credit, $application, $now);
        }

        return null;
    }

    private function processHoApproval(Request $request, object $credit, ?object $application, Carbon $now): array
    {
        $flag = strtolower((string) $request->flag);

        if ($flag === 'yes') {
            $credit->update([
                'STATUS' => 'C',
                'DELETED_BY' => $request->user()->id,
                'DELETED_AT' => $now,
            ]);

            $cancelLog = $this->repository->findCancelLogByOrderNumber($credit->ORDER_NUMBER);
            if ($cancelLog) {
                $cancelLog->update([
                    'ONCHARGE_DESCR' => $request->descr_ho ?? '',
                    'ONCHARGE_PERSON' => $request->user()->id,
                    'ONCHARGE_TIME' => $now,
                    'ONCHARGE_FLAG' => $request->flag,
                ]);
            }

            if ($application) {
                $this->updateApproval($request, $application, 'CANCELHO', 'cancel order');
            }
        } elseif ($flag === 'no' && $application) {
            $this->updateApproval($request, $application, 'APHO', 'disetujui ho', 'CANCELREQADM', 'request order cancel ditolak ho');
        }

        return ['message' => "Success Cancel Order"];
    }

    private function updateApproval(
        Request $request,
        object $application,
        string $code,
        string $descr,
        ?string $logCode = null,
        ?string $logDescr = null
    ): void {
        $now = Carbon::now('Asia/Jakarta');
        $logCode ??= $code;
        $logDescr ??= $descr;

        $appApproval = $this->repository->findApplicationApproval($application->ID);
        if ($appApproval) {
            $appApproval->update([
                'code' => $code,
                'cr_prospect_id' => $application->CR_SURVEY_ID ?? null,
                'cr_application_id' => $application->ID ?? null,
                'application_result' => $descr,
                'cr_application_ho' => $request->user()->id,
                'cr_application_ho_time' => $now->format('Y-m-d'),
                'cr_application_ho_desc' => $request->descr_ho ?? '',
            ]);

            $this->repository->createApplicationApprovalLog([
                'CODE' => $logCode,
                'POSITION' => $request->user()->position ?? null,
                'APPLICATION_APPROVAL_ID' => $application->ID ?? null,
                'ONCHARGE_PERSON' => $request->user()->id,
                'ONCHARGE_TIME' => $now,
                'APPROVAL_RESULT' => $logDescr,
            ]);
        }

        $surveyApproval = $this->repository->findSurveyApproval($application->CR_SURVEY_ID);
        if ($surveyApproval) {
            $surveyApproval->update([
                'CODE' => $code,
                'ONCHARGE_PERSON' => $request->user()->id,
                'ONCHARGE_DESCR' => $request->descr_ho ?? '',
                'ONCHARGE_TIME' => $now,
                'APPROVAL_RESULT' => $descr,
            ]);

            $this->repository->createSurveyApprovalLog([
                'CODE' => $logCode,
                'SURVEY_APPROVAL_ID' => $application->CR_SURVEY_ID,
                'ONCHARGE_PERSON' => $request->user()->id,
                'ONCHARGE_TIME' => $now,
                'APPROVAL_RESULT' => $logDescr,
            ]);
        }
    }

    private function formatPersonalAddress(?object $crPersonal): string
    {
        if (!$crPersonal) {
            return '';
        }

        return trim(implode('', array_filter([
            $crPersonal->ADDRESS ?: null,
            !empty($crPersonal->RT) ? ' RT ' . str_pad($crPersonal->RT, 3, '0', STR_PAD_LEFT) : null,
            !empty($crPersonal->RW) ? ' RW ' . str_pad($crPersonal->RW, 3, '0', STR_PAD_LEFT) : null,
            !empty($crPersonal->KELURAHAN) ? ' Kel. ' . $crPersonal->KELURAHAN : null,
            !empty($crPersonal->KECAMATAN) ? ' Kec. ' . $crPersonal->KECAMATAN : null,
            !empty($crPersonal->CITY) ? ' ' . $crPersonal->CITY : null,
            !empty($crPersonal->ZIP_CODE) ? ' Kode Pos ' . $crPersonal->ZIP_CODE : null,
        ])));
    }

    private function mapGuarantors(Collection $guarantors): array
    {
        $items = [];
        foreach ($guarantors as $list) {
            $items[] = [
                'id' => $list->ID ?? null,
                'nama' => $list->NAME ?? null,
                'jenis_kelamin' => $list->GENDER ?? null,
                'tempat_lahir' => $list->BIRTHPLACE ?? null,
                'tgl_lahir' => $list->BIRTHDATE ?? null,
                'alamat' => $list->ADDRESS ?? null,
                'tipe_identitas' => $list->IDENTIY_TYPE ?? null,
                'no_identitas' => $list->NUMBER_IDENTITY ?? null,
                'pekerjaan' => $list->OCCUPATION ?? null,
                'lama_bekerja' => intval($list->WORK_PERIOD ?? null),
                'hub_cust' => $list->STATUS_WITH_DEBITUR ?? null,
                'no_hp' => $list->MOBILE_NUMBER ?? null,
                'pendapatan' => $list->INCOME ?? null,
            ];
        }

        return $items;
    }

    private function mapJaminan(?M_Credit $existingCredit, Collection $guaranteeVehicles): array
    {
        $source = $existingCredit ? $existingCredit->collaterals : $guaranteeVehicles;

        $items = [];
        foreach ($source as $list) {
            $items[] = [
                'type' => 'kendaraan',
                'counter_id' => $list->HEADER_ID,
                'atr' => [
                    'id' => $list->ID,
                    'status_jaminan' => null,
                    'tipe' => $list->TYPE,
                    'merk' => $list->BRAND,
                    'tahun' => $list->PRODUCTION_YEAR,
                    'warna' => $list->COLOR,
                    'atas_nama' => $list->ON_BEHALF,
                    'no_polisi' => $list->POLICE_NUMBER,
                    'no_rangka' => $list->CHASIS_NUMBER,
                    'no_mesin' => $list->ENGINE_NUMBER,
                    'no_bpkb' => $list->BPKB_NUMBER,
                    'alamat_bpkb' => $list->BPKB_ADDRESS,
                    'no_faktur' => $list->INVOICE_NUMBER,
                    'no_stnk' => $list->STNK_NUMBER,
                    'tgl_stnk' => $list->STNK_VALID_DATE,
                    'nilai' => (int) $list->VALUE,
                ],
            ];
        }

        return $items;
    }

    private function setDate(): string
    {
        $date = Carbon::now('Asia/Jakarta');
        if ($date->day >= 26 && $date->day <= 31) {
            $newDay = $date->day - 24;
            $date->addMonthsNoOverflow(2)->day = $newDay;
        } else {
            $date->addMonth();
        }

        return $date->format('Y-m-d');
    }

    private function setDateGenerate(): string
    {
        $date = Carbon::now('Asia/Jakarta');
        if ($date->day >= 26 && $date->day <= 31) {
            $newDay = $date->day - 24;
            $date->addMonthsNoOverflow(1)->day = $newDay;
        }

        return $date->format('Y-m-d');
    }

    private function setCreatedAt($rawDate): string
    {
        $date = Carbon::parse($rawDate);
        if ($date->day >= 26 && $date->day <= 31) {
            $newDay = $date->day - 24;
            $date->addMonthsNoOverflow(1)->day = $newDay;
        }

        return $date->format('Y-m-d');
    }
}
