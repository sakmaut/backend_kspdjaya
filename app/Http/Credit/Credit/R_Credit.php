<?php

namespace App\Http\Credit\Credit;

use App\Models\M_ApplicationApproval;
use App\Models\M_ApplicationApprovalLog;
use App\Models\M_Branch;
use App\Models\M_CrApplication;
use App\Models\M_CrCollateral;
use App\Models\M_CrCollateralDocument;
use App\Models\M_CrCollateralSertification;
use App\Models\M_Credit;
use App\Models\M_CreditCancelLog;
use App\Models\M_CreditSchedule;
use App\Models\M_Customer;
use App\Models\M_CustomerDocument;
use App\Models\M_CustomerExtra;
use App\Models\M_LocationStatus;
use App\Models\M_Payment;
use App\Models\M_PaymentDetail;
use App\Models\M_SurveyApproval;
use App\Models\M_SurveyApprovalLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class R_Credit
{
    public function findApplicationWithDetails(string $orderNumber): ?M_CrApplication
    {
        return M_CrApplication::with([
            'cr_personal',
            'cr_guarantors',
            'cr_spouse',
            'cr_oder',
            'cr_personal_extra',
            'cr_survey',
            'guarantee_vehicles',
            'guarantee_certifications',
            'getKaposByBranch.getKapos',
            'credits' => fn ($q) => $q->with(['schedules', 'collaterals']),
        ])->where('ORDER_NUMBER', $orderNumber)->first();
    }

    // public function findApplicationWithDetails(string $orderNumber): ?M_CrApplication
    // {
    //     return M_CrApplication::query()
    //         ->select([
    //             'ID',
    //             'CR_SURVEY_ID',
    //             'BRANCH',
    //             'ORDER_NUMBER',
    //             'SUBMISSION_VALUE',
    //             'INSTALLMENT',
    //             'INSTALLMENT_TYPE',
    //             'TENOR',
    //             'POKOK_PEMBAYARAN',
    //             'OPT_PERIODE',
    //         ])
    //         ->with([
    //             'cr_personal' => fn($q) => $q->select([
    //                 'ID',
    //                 'APPLICATION_ID',
    //                 'NAME',
    //                 'ID_NUMBER',
    //                 'KK',
    //                 'ADDRESS',
    //                 'RT',
    //                 'RW',
    //                 'PROVINCE',
    //                 'CITY',
    //                 'KELURAHAN',
    //                 'KECAMATAN',
    //                 'ZIP_CODE',
    //             ]),

    //             'cr_guarantors',

    //             'cr_spouse' => fn($q) => $q->select([
    //                 'ID',
    //                 'APPLICATION_ID',
    //                 'NAME',
    //                 'BIRTHPLACE',
    //                 'BIRTHDATE',
    //                 'OCCUPATION',
    //                 'ADDRESS',
    //             ]),

    //             'cr_oder',

    //             'cr_personal_extra',

    //             'cr_survey',

    //             'guarantee_vehicles',

    //             'guarantee_certifications',

    //             'getKaposByBranch' => fn($q) => $q
    //                 ->select([
    //                     'ID',
    //                     'NAME',
    //                     'ADDRESS',
    //                     'CITY',
    //                 ])
    //                 ->with([
    //                     'getKapos' => fn($q) => $q->select([
    //                         'id',
    //                         'branch_id',
    //                         'fullname',
    //                         'position',
    //                         'no_ktp',
    //                         'alamat',
    //                     ]),
    //                 ]),

    //             'credits' => fn($q) => $q
    //                 ->select([
    //                     'ID',
    //                     'ORDER_NUMBER',
    //                     'LOAN_NUMBER',
    //                     'CREATED_AT',
    //                     'INSTALLMENT_DATE',
    //                     'END_DATE',
    //                 ])
    //                 ->with([
    //                     'schedules' => fn($q) => $q->select([
    //                         'row_id',
    //                         'ID',
    //                         'LOAN_NUMBER',
    //                         'PAYMENT_DATE',
    //                         'PRINCIPAL',
    //                         'INTEREST',
    //                         'INSTALLMENT',
    //                         'PRINCIPAL_REMAINS',
    //                     ]),

    //                     'collaterals',
    //                 ]),
    //         ])
    //         ->where('ORDER_NUMBER', $orderNumber)
    //         ->first();
    // }

    public function findApplicationByOrderNumber(string $orderNumber): ?M_CrApplication
    {
        return M_CrApplication::where('ORDER_NUMBER', $orderNumber)->first();
    }

    public function hasCreditByOrderNumber(string $orderNumber): bool
    {
        return M_Credit::where('ORDER_NUMBER', $orderNumber)->exists();
    }

    public function findActiveCreditByOrderNumber(string $orderNumber): ?M_Credit
    {
        return M_Credit::where([
            'ORDER_NUMBER' => $orderNumber,
            'STATUS' => 'A',
        ])->whereNull('DELETED_BY')
            ->whereNull('DELETED_AT')
            ->first();
    }

    public function findActiveCreditByLoanNumber(string $loanNumber): ?M_Credit
    {
        return M_Credit::where('LOAN_NUMBER', $loanNumber)
            ->where('STATUS', 'A')
            ->first();
    }

    public function insertCreditSchedules(array $rows): void
    {
        if (!empty($rows)) {
            M_CreditSchedule::insert($rows);
        }
    }

    public function markSchedulesPaidByLoanNumber(string $loanNumber): void
    {
        M_CreditSchedule::where('LOAN_NUMBER', $loanNumber)
            ->update(['PAID_FLAG' => 'PAID']);
    }

    public function getKaposByBranch($branchId): ?object
    {
        return DB::table('users as a')
            ->select('a.fullname', 'a.position', 'a.no_ktp', 'a.alamat', 'b.address', 'b.name', 'b.city')
            ->leftJoin('branch as b', 'b.id', '=', 'a.branch_id')
            ->where('a.position', 'KAPOS')
            ->where('a.status', 'active')
            ->where('b.id', $branchId)
            ->first();
    }

    public function getLatestSurveyDocuments($surveyId, array $types): array
    {
        if (empty($types)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($types), '?'));
        $bindings = array_merge($types, [$surveyId]);

        return DB::select(
            "SELECT *
             FROM cr_survey_document AS csd
             WHERE (TYPE, TIMEMILISECOND) IN (
                 SELECT TYPE, MAX(TIMEMILISECOND)
                 FROM cr_survey_document
                 WHERE TYPE IN ({$placeholders})
                   AND CR_SURVEY_ID = ?
                 GROUP BY TYPE
             )
             ORDER BY TIMEMILISECOND DESC",
            $bindings
        );
    }

    public function countActiveCreditsByIdNumber($idNumber): int
    {
        return DB::table('credit as a')
            ->join('customer as b', 'b.CUST_CODE', '=', 'a.CUST_CODE')
            ->where('a.STATUS', 'A')
            ->where('b.ID_NUMBER', $idNumber)
            ->count();
    }

    public function loanNumberExists(string $loanNumber): bool
    {
        return M_Credit::where('LOAN_NUMBER', $loanNumber)->exists();
    }

    public function findBranch($branchId): ?M_Branch
    {
        return M_Branch::find($branchId);
    }

    public function findCustomerByIdNumber($idNumber, bool $latest = false): ?M_Customer
    {
        $query = M_Customer::where('ID_NUMBER', $idNumber);
        if ($latest) {
            $query->orderBy('CREATE_DATE', 'desc');
        }

        return $query->first();
    }

    public function createCredit(array $data): M_Credit
    {
        return M_Credit::create($data);
    }

    public function createCustomer(array $data): M_Customer
    {
        return M_Customer::create($data);
    }

    // public function replaceCustomerDocuments($customerId, array $attachments): void
    // {
    //     M_CustomerDocument::where('CUSTOMER_ID', $customerId)->delete();

    //     if (empty($attachments)) {
    //         return;
    //     }

    //     $nowMs = round(microtime(true) * 1000);
    //     $rows = array_map(fn ($res) => [
    //         'CUSTOMER_ID' => $customerId,
    //         'TYPE' => $res->TYPE,
    //         'COUNTER_ID' => $res->COUNTER_ID,
    //         'PATH' => $res->PATH,
    //         'TIMESTAMP' => $nowMs,
    //     ], $attachments);

    //     M_CustomerDocument::insert($rows);
    // }

    public function replaceCustomerDocuments($customerId, array $attachments): void
    {
        M_CustomerDocument::where('CUSTOMER_ID', $customerId)->delete();

        if (empty($attachments)) {
            return;
        }

        $nowMs = (int) round(microtime(true) * 1000);
        $rows = array_map(fn($res) => [
            'ID'          => Uuid::uuid7()->toString(),
            'CUSTOMER_ID' => $customerId,
            'TYPE'        => $res->TYPE,
            'COUNTER_ID'  => $res->COUNTER_ID,
            'PATH'        => $res->PATH,
            'TIMESTAMP'   => $nowMs,
        ], array_values($attachments));

        M_CustomerDocument::insert($rows);
    }

    public function findCustomerExtraByCustCode(string $custCode): ?M_CustomerExtra
    {
        return M_CustomerExtra::where('CUST_CODE', $custCode)->first();
    }

    public function createCustomerExtra(array $data): M_CustomerExtra
    {
        return M_CustomerExtra::create($data);
    }

    public function createCollateral(array $data): M_CrCollateral
    {
        return M_CrCollateral::create($data);
    }

    public function createCollateralCertification(array $data): M_CrCollateralSertification
    {
        return M_CrCollateralSertification::create($data);
    }

    public function createLocationStatus(array $data): M_LocationStatus
    {
        return M_LocationStatus::create($data);
    }

    public function insertCollateralDocuments($collateralId, array $attachments): void
    {
        if (empty($attachments)) {
            return;
        }

        $rows = array_map(fn ($res) => [
            'ID'            => Uuid::uuid7()->toString(),
            'COLLATERAL_ID' => $collateralId,
            'TYPE' => $res->TYPE,
            'COUNTER_ID' => $res->COUNTER_ID,
            'PATH' => $res->PATH,
        ], $attachments);

        M_CrCollateralDocument::insert($rows);
    }

    public function createAutoPaymentBungaMenurun(array $paymentFields, float $interestFee, float $processFee): void
    {
        DB::transaction(function () use ($paymentFields, $interestFee, $processFee) {
            M_Payment::firstOrCreate(['ID' => $paymentFields['ID']], $paymentFields);

            $details = [
                'FEE_BUNGA'    => $interestFee,
                'FEE_PROCCESS' => $processFee,
            ];

            foreach ($details as $accKey => $amount) {
                M_PaymentDetail::create([
                    'PAYMENT_ID'      => $paymentFields['ID'],
                    'ACC_KEYS'        => $accKey,
                    'ORIGINAL_AMOUNT' => $amount,
                ]);
            }
        });
    }

    public function checkCollateralExists(string $type, string $number): Collection
    {
        $table = $type === 'kendaraan' ? 'cr_collateral' : 'cr_collateral_sertification';
        $column = $type === 'kendaraan' ? 'BPKB_NUMBER' : 'NO_SERTIFIKAT';

        return DB::table('credit as a')
            ->leftJoin("{$table} as b", 'b.CR_CREDIT_ID', '=', 'a.ID')
            ->where("b.{$column}", $number)
            ->where('a.STATUS', 'A')
            ->select('a.LOAN_NUMBER')
            ->get();
    }

    public function createCancelLog(array $data): M_CreditCancelLog
    {
        return M_CreditCancelLog::create($data);
    }

    public function findCancelLogByOrderNumber(string $orderNumber): ?M_CreditCancelLog
    {
        return M_CreditCancelLog::where('CREDIT_ID', $orderNumber)->first();
    }

    public function getPendingCancelLogs(): Collection
    {
        return M_CreditCancelLog::where(function ($query) {
            $query->whereNull('ONCHARGE_PERSON')->orWhere('ONCHARGE_PERSON', '');
        })->where(function ($query) {
            $query->whereNull('ONCHARGE_TIME')->orWhere('ONCHARGE_TIME', '');
        })->get();
    }

    public function findApplicationApproval($applicationId): ?M_ApplicationApproval
    {
        return M_ApplicationApproval::where('cr_application_id', $applicationId)->first();
    }

    public function createApplicationApprovalLog(array $data): M_ApplicationApprovalLog
    {
        return M_ApplicationApprovalLog::create($data);
    }

    public function findSurveyApproval($surveyId): ?M_SurveyApproval
    {
        return M_SurveyApproval::where('CR_SURVEY_ID', $surveyId)->first();
    }

    public function createSurveyApprovalLog(array $data): M_SurveyApprovalLog
    {
        return M_SurveyApprovalLog::create($data);
    }
}
