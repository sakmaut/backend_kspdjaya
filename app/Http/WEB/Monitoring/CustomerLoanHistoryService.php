<?php

namespace App\Http\WEB\Monitoring;

use App\Models\M_CrApplication;
use App\Models\M_Credit;
use App\Models\M_Customer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CustomerLoanHistoryService
{
    public function getHistoryByNik(
        ?string $nik,
        string $currentOrderNumber,
        string $scopeKey,
        ?array $allowedBranches,
        string $statusFilter = 'all',
        int $page = 1,
        int $perPage = 10
    ): array {
        $normalizedNik = trim((string) ($nik ?? ''));
        if ($normalizedNik === '' || strlen($normalizedNik) < 6) {
            return $this->emptyPayload($page, $perPage);
        }

        $nikHash = hash_hmac('sha256', $normalizedNik, (string) config('app.key'));
        $allowedFilter = in_array($statusFilter, ['all', 'active', 'paid', 'overdue', 'rejected', 'cancelled'], true)
            ? $statusFilter
            : 'all';

        $cacheKey = "monitoring:loan_history:v1:{$scopeKey}:{$nikHash}:{$allowedFilter}:p{$page}:pp{$perPage}";

        return Cache::remember($cacheKey, 180, function () use (
            $normalizedNik,
            $currentOrderNumber,
            $allowedBranches,
            $allowedFilter,
            $page,
            $perPage,
            $scopeKey,
            $nikHash
        ) {
            // Collect all customer codes sharing this exact NIK
            $custCodes = M_Customer::query()
                ->where('ID_NUMBER', $normalizedNik)
                ->pluck('CUST_CODE')
                ->filter()
                ->unique()
                ->values()
                ->all();

            // Collect all application IDs / order numbers matching this exact NIK via cr_personal or cr_survey
            $appIdsFromPersonal = DB::table('cr_personal')
                ->where('ID_NUMBER', $normalizedNik)
                ->pluck('APPLICATION_ID')
                ->filter()
                ->all();

            $surveyIds = DB::table('cr_survey')
                ->where('ktp', $normalizedNik)
                ->pluck('id')
                ->filter()
                ->all();

            $matchingOrderNumbers = M_CrApplication::query()
                ->select('ORDER_NUMBER')
                ->where(function ($q) use ($custCodes, $appIdsFromPersonal, $surveyIds) {
                    if (!empty($custCodes)) {
                        $q->orWhereIn('CUST_CODE', $custCodes);
                    }
                    if (!empty($appIdsFromPersonal)) {
                        $q->orWhereIn('ID', $appIdsFromPersonal);
                    }
                    if (!empty($surveyIds)) {
                        $q->orWhereIn('CR_SURVEY_ID', $surveyIds);
                    }
                })
                ->when($allowedBranches !== null, fn ($q) => $q->whereIn('BRANCH', $allowedBranches))
                ->whereNotNull('ORDER_NUMBER')
                ->pluck('ORDER_NUMBER')
                ->unique()
                ->values()
                ->all();

            if (empty($custCodes) && empty($matchingOrderNumbers)) {
                return $this->emptyPayload($page, $perPage);
            }

            $summary = $this->getSummary($scopeKey, $nikHash, $custCodes, $matchingOrderNumbers, $allowedBranches);

            // Query credit records (disbursed loans)
            $creditQuery = M_Credit::query()
                ->select([
                    'ID',
                    'LOAN_NUMBER',
                    'ORDER_NUMBER',
                    'CUST_CODE',
                    'BRANCH',
                    'STATUS_REC',
                    'STATUS',
                    'CREDIT_TYPE',
                    'ENTRY_DATE',
                    'END_DATE',
                    'PCPL_ORI',
                    'PAID_PRINCIPAL',
                    'DUE_PRINCIPAL',
                    'DUE_INTEREST',
                    'DUE_PENALTY',
                    'INSTALLMENT_COUNT',
                    'INSTALLMENT',
                    'CREATED_AT',
                ])
                ->with([
                    'branch:ID,NAME',
                    'cr_application:ID,ORDER_NUMBER,ENTRY_DATE,CREATE_DATE,SUBMISSION_VALUE,ACC_VALUE,INSTALLMENT_COUNT,INSTALLMENT,CREDIT_TYPE',
                ])
                ->where(function ($q) use ($custCodes, $matchingOrderNumbers) {
                    if (!empty($custCodes)) {
                        $q->orWhereIn('CUST_CODE', $custCodes);
                    }
                    if (!empty($matchingOrderNumbers)) {
                        $q->orWhereIn('ORDER_NUMBER', $matchingOrderNumbers);
                    }
                })
                ->when($allowedBranches !== null, fn ($q) => $q->whereIn('BRANCH', $allowedBranches));

            if ($allowedFilter === 'active') {
                $creditQuery->where('STATUS_REC', 'AC');
            } elseif ($allowedFilter === 'paid') {
                $creditQuery->whereIn('STATUS_REC', ['CL', 'BL', 'PT', 'LN']);
            } elseif ($allowedFilter === 'overdue') {
                $creditQuery->where('STATUS_REC', 'AC')
                    ->whereRaw('(COALESCE(DUE_PRINCIPAL,0) + COALESCE(DUE_INTEREST,0) + COALESCE(DUE_PENALTY,0)) > 0');
            }

            if (in_array($allowedFilter, ['rejected', 'cancelled'], true)) {
                return $this->queryApplicationsOnly($matchingOrderNumbers, $currentOrderNumber, $allowedBranches, $allowedFilter, $summary, $page, $perPage);
            }

            $credits = $creditQuery->orderByDesc('ENTRY_DATE')->orderByDesc('CREATED_AT')->paginate($perPage, ['*'], 'page', $page);

            // If filter is 'all' and page 1 has room or we also want non-disbursed applications, include non-credit applications only when no credit rows exist or append on 'all'
            $rows = collect($credits->items())->map(function (M_Credit $c) use ($currentOrderNumber) {
                $pcplOri = (float) ($c->PCPL_ORI ?? 0);
                $paidPrincipal = (float) ($c->PAID_PRINCIPAL ?? 0);
                $outstanding = $c->STATUS_REC === 'AC' ? max(0, $pcplOri - $paidPrincipal) : 0.0;
                $arrears = $c->STATUS_REC === 'AC'
                    ? (float) ($c->DUE_PRINCIPAL ?? 0) + (float) ($c->DUE_INTEREST ?? 0) + (float) ($c->DUE_PENALTY ?? 0)
                    : 0.0;

                return [
                    'order_id' => $c->cr_application->ID ?? null,
                    'order_number' => $c->ORDER_NUMBER ?? '-',
                    'loan_number' => $c->LOAN_NUMBER ?? '-',
                    'submission_date' => $c->cr_application->CREATE_DATE ?? $c->cr_application->ENTRY_DATE ?? $c->CREATED_AT,
                    'disbursement_date' => $c->ENTRY_DATE,
                    'product_type' => $c->CREDIT_TYPE ?? ($c->cr_application->CREDIT_TYPE ?? '-'),
                    'loan_amount' => $pcplOri,
                    'tenor' => $c->INSTALLMENT_COUNT ?? ($c->cr_application->INSTALLMENT_COUNT ?? 0),
                    'installment' => (float) ($c->INSTALLMENT ?? 0),
                    'outstanding' => $outstanding,
                    'arrears' => $arrears,
                    'collectibility_status' => $arrears > 0 ? 'MENUNGGAK' : ($c->STATUS_REC === 'AC' ? 'LANCAR' : 'LUNAS'),
                    'loan_status' => $this->mapCreditStatus($c->STATUS_REC, $c->STATUS),
                    'status_code' => $c->STATUS_REC,
                    'branch_name' => $c->branch->NAME ?? '-',
                    'is_current_order' => $c->ORDER_NUMBER !== null && $c->ORDER_NUMBER === $currentOrderNumber,
                ];
            })->values()->all();

            return [
                'summary' => $summary,
                'items' => $rows,
                'pagination' => [
                    'current_page' => $credits->currentPage(),
                    'last_page' => $credits->lastPage(),
                    'per_page' => $credits->perPage(),
                    'total' => $credits->total(),
                ],
            ];
        });
    }

    private function queryApplicationsOnly(
        array $matchingOrderNumbers,
        string $currentOrderNumber,
        ?array $allowedBranches,
        string $filter,
        array $summary,
        int $page,
        int $perPage
    ): array {
        if (empty($matchingOrderNumbers)) {
            return ['summary' => $summary, 'items' => [], 'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0]];
        }

        $query = M_CrApplication::query()
            ->select(['ID', 'ORDER_NUMBER', 'BRANCH', 'CREATE_DATE', 'ENTRY_DATE', 'CREDIT_TYPE', 'SUBMISSION_VALUE', 'INSTALLMENT_COUNT', 'INSTALLMENT'])
            ->with([
                'cr_survey.branch:ID,NAME',
                'cr_oder:ID,APPLICATION_ID,ORDER_STATUS',
                'approval:id,cr_application_id,application_result',
            ])
            ->whereIn('ORDER_NUMBER', $matchingOrderNumbers)
            ->when($allowedBranches !== null, fn ($q) => $q->whereIn('BRANCH', $allowedBranches));

        if ($filter === 'rejected') {
            $query->where(function ($q) {
                $q->whereHas('approval', fn ($a) => $a->where('application_result', 'like', '%reject%')->orWhere('application_result', 'like', '%tolak%'))
                    ->orWhereHas('cr_oder', fn ($o) => $o->where('ORDER_STATUS', 'like', '%reject%')->orWhere('ORDER_STATUS', 'like', '%tolak%'));
            });
        } else {
            $query->whereHas('cr_oder', fn ($o) => $o->where('ORDER_STATUS', 'like', '%cancel%')->orWhere('ORDER_STATUS', 'like', '%batal%'));
        }

        $apps = $query->orderByDesc('CREATE_DATE')->paginate($perPage, ['*'], 'page', $page);

        $rows = collect($apps->items())->map(fn (M_CrApplication $a) => [
            'order_id' => $a->ID,
            'order_number' => $a->ORDER_NUMBER ?? '-',
            'loan_number' => '-',
            'submission_date' => $a->CREATE_DATE ?? $a->ENTRY_DATE,
            'disbursement_date' => null,
            'product_type' => $a->CREDIT_TYPE ?? '-',
            'loan_amount' => (float) ($a->SUBMISSION_VALUE ?? 0),
            'tenor' => $a->INSTALLMENT_COUNT ?? 0,
            'installment' => (float) ($a->INSTALLMENT ?? 0),
            'outstanding' => 0.0,
            'arrears' => 0.0,
            'collectibility_status' => '-',
            'loan_status' => strtoupper((string) ($a->approval->application_result ?? $a->cr_oder->ORDER_STATUS ?? strtoupper($filter))),
            'status_code' => strtoupper($filter),
            'branch_name' => $a->cr_survey->branch->NAME ?? '-',
            'is_current_order' => $a->ORDER_NUMBER === $currentOrderNumber,
        ])->values()->all();

        return [
            'summary' => $summary,
            'items' => $rows,
            'pagination' => [
                'current_page' => $apps->currentPage(),
                'last_page' => $apps->lastPage(),
                'per_page' => $apps->perPage(),
                'total' => $apps->total(),
            ],
        ];
    }

    private function getSummary(string $scopeKey, string $nikHash, array $custCodes, array $matchingOrderNumbers, ?array $allowedBranches): array
    {
        return Cache::remember("monitoring:loan_summary:v1:{$scopeKey}:{$nikHash}", 240, function () use ($custCodes, $matchingOrderNumbers, $allowedBranches) {
            $creditAgg = M_Credit::query()
                ->where(function ($q) use ($custCodes, $matchingOrderNumbers) {
                    if (!empty($custCodes)) {
                        $q->orWhereIn('CUST_CODE', $custCodes);
                    }
                    if (!empty($matchingOrderNumbers)) {
                        $q->orWhereIn('ORDER_NUMBER', $matchingOrderNumbers);
                    }
                })
                ->when($allowedBranches !== null, fn ($q) => $q->whereIn('BRANCH', $allowedBranches))
                ->selectRaw("
                    COUNT(DISTINCT LOAN_NUMBER) AS total_disbursed,
                    SUM(CASE WHEN STATUS_REC = 'AC' THEN 1 ELSE 0 END) AS total_active,
                    SUM(CASE WHEN STATUS_REC IN ('CL', 'BL', 'PT', 'LN') THEN 1 ELSE 0 END) AS total_paid,
                    COALESCE(SUM(PCPL_ORI), 0) AS total_disbursed_amount,
                    COALESCE(SUM(CASE WHEN STATUS_REC = 'AC' THEN GREATEST(0, COALESCE(PCPL_ORI,0) - COALESCE(PAID_PRINCIPAL,0)) ELSE 0 END), 0) AS total_outstanding,
                    COALESCE(SUM(CASE WHEN STATUS_REC = 'AC' THEN COALESCE(DUE_PRINCIPAL,0) + COALESCE(DUE_INTEREST,0) + COALESCE(DUE_PENALTY,0) ELSE 0 END), 0) AS total_arrears,
                    MAX(ENTRY_DATE) AS last_loan_date
                ")
                ->first();

            $rejectedCount = 0;
            if (!empty($matchingOrderNumbers)) {
                $rejectedCount = M_CrApplication::query()
                    ->whereIn('ORDER_NUMBER', $matchingOrderNumbers)
                    ->where(function ($q) {
                        $q->whereHas('approval', fn ($a) => $a->where('application_result', 'like', '%reject%')->orWhere('application_result', 'like', '%tolak%'))
                            ->orWhereHas('cr_oder', fn ($o) => $o->where('ORDER_STATUS', 'like', '%reject%')->orWhere('ORDER_STATUS', 'like', '%tolak%'));
                    })
                    ->count();
            }

            return [
                'total_submissions' => count($matchingOrderNumbers),
                'total_disbursed' => (int) ($creditAgg->total_disbursed ?? 0),
                'total_active' => (int) ($creditAgg->total_active ?? 0),
                'total_paid' => (int) ($creditAgg->total_paid ?? 0),
                'total_rejected' => $rejectedCount,
                'total_disbursed_amount' => (float) ($creditAgg->total_disbursed_amount ?? 0),
                'total_outstanding' => (float) ($creditAgg->total_outstanding ?? 0),
                'total_arrears' => (float) ($creditAgg->total_arrears ?? 0),
                'last_loan_date' => $creditAgg->last_loan_date ?? null,
            ];
        });
    }

    private function emptyPayload(int $page, int $perPage): array
    {
        return [
            'summary' => [
                'total_submissions' => 0,
                'total_disbursed' => 0,
                'total_active' => 0,
                'total_paid' => 0,
                'total_rejected' => 0,
                'total_disbursed_amount' => 0.0,
                'total_outstanding' => 0.0,
                'total_arrears' => 0.0,
                'last_loan_date' => null,
            ],
            'items' => [],
            'pagination' => [
                'current_page' => $page,
                'last_page' => 1,
                'per_page' => $perPage,
                'total' => 0,
            ],
        ];
    }

    private function mapCreditStatus(?string $statusRec, ?string $status): string
    {
        return match (strtoupper((string) $statusRec)) {
            'AC' => 'AKTIF',
            'CL' => 'LUNAS',
            'BL' => 'LUNAS DIMUKA (BL)',
            'PT' => 'LUNAS POKOK SEBAGIAN (PT)',
            'LN' => 'LUNAS (LN)',
            default => strtoupper((string) ($statusRec ?: $status ?: '-')),
        };
    }
}
