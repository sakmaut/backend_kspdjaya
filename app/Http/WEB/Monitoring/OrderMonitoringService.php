<?php

namespace App\Http\WEB\Monitoring;

use App\Models\M_ApplicationApproval;
use App\Models\M_ApplicationApprovalLog;
use App\Models\M_Branch;
use App\Models\M_CrApplication;
use App\Models\M_CrCollateralDocument;
use App\Models\M_Credit;
use App\Models\M_CrOrder;
use App\Models\M_CrSurveyDocument;
use App\Models\M_Customer;
use App\Models\M_CustomerDocument;
use App\Models\M_SurveyApproval;
use App\Models\M_SurveyApprovalLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderMonitoringService
{
    public function getFilterOptions(?array $allowedBranches): array
    {
        $branchScope = $allowedBranches === null ? 'all' : implode('_', $allowedBranches);

        return Cache::remember("monitoring:master:filters:v1:{$branchScope}", 1800, function () use ($allowedBranches) {
            $branches = M_Branch::query()
                ->select('ID', 'NAME')
                ->when($allowedBranches !== null, fn ($q) => $q->whereIn('ID', $allowedBranches))
                ->orderBy('NAME')
                ->get()
                ->map(fn ($b) => ['id' => $b->ID, 'name' => $b->NAME])
                ->values()
                ->all();

            $orderStatuses = M_CrOrder::query()
                ->select('ORDER_STATUS')
                ->whereNotNull('ORDER_STATUS')
                ->where('ORDER_STATUS', '!=', '')
                ->distinct()
                ->orderBy('ORDER_STATUS')
                ->pluck('ORDER_STATUS')
                ->values()
                ->all();

            $surveyStatuses = M_SurveyApproval::query()
                ->select('ONCHARGE_APPRVL')
                ->whereNotNull('ONCHARGE_APPRVL')
                ->where('ONCHARGE_APPRVL', '!=', '')
                ->distinct()
                ->orderBy('ONCHARGE_APPRVL')
                ->pluck('ONCHARGE_APPRVL')
                ->values()
                ->all();

            return [
                'branches' => $branches,
                'order_statuses' => $orderStatuses,
                'survey_statuses' => $surveyStatuses,
            ];
        });
    }

    public function listOrders(array $filters, ?array $allowedBranches, int $perPage = 15): array
    {
        $qSearch = trim((string) ($filters['q'] ?? ''));
        $searchOrder = trim((string) ($filters['search_order'] ?? ''));
        $searchName = trim((string) ($filters['search_name'] ?? ''));
        $searchNik = trim((string) ($filters['search_nik'] ?? ''));
        $orderStatus = trim((string) ($filters['order_status'] ?? ''));
        $surveyStatus = trim((string) ($filters['survey_status'] ?? ''));
        $branchId = trim((string) ($filters['branch_id'] ?? ''));
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        $dateTo = trim((string) ($filters['date_to'] ?? ''));

        $query = M_CrApplication::query()
            ->select([
                'ID',
                'CR_SURVEY_ID',
                'BRANCH',
                'ORDER_NUMBER',
                'FORM_NUMBER',
                'CUST_CODE',
                'ENTRY_DATE',
                'SUBMISSION_VALUE',
                'ACC_VALUE',
                'CREDIT_TYPE',
                'INSTALLMENT_COUNT',
                'INSTALLMENT',
                'CREATE_DATE',
                'MOD_DATE',
            ])
            ->with([
                'cr_survey:id,branch_id,visit_date,nama,ktp,plafond,created_by,created_at,updated_at',
                'cr_survey.branch:ID,NAME',
                'cr_survey.survey_approval:ID,CR_SURVEY_ID,ONCHARGE_APPRVL,ONCHARGE_TIME,APPROVAL_RESULT',
                'cr_personal:ID,APPLICATION_ID,NAME,ID_NUMBER',
                'cr_oder:ID,APPLICATION_ID,ORDER_STATUS,ORDER_TANGGAL,TITLE',
                'approval:id,cr_application_id,application_result,cr_application_kapos_time,cr_application_ho_time',
                'credit:ID,ORDER_NUMBER,LOAN_NUMBER,STATUS_REC,STATUS,CREATED_AT,MOD_DATE',
            ])
            ->when($allowedBranches !== null, fn ($q) => $q->whereIn('BRANCH', $allowedBranches))
            ->when($branchId !== '', fn ($q) => $q->where('BRANCH', $branchId))
            ->when($qSearch !== '', function ($q) use ($qSearch) {
                $q->where(function ($sub) use ($qSearch) {
                    $sub->where('ORDER_NUMBER', 'like', "%{$qSearch}%")
                        ->orWhereHas('cr_personal', fn ($p) => $p->where('NAME', 'like', "%{$qSearch}%")->orWhere('ID_NUMBER', $qSearch))
                        ->orWhereHas('cr_survey', fn ($s) => $s->where('nama', 'like', "%{$qSearch}%")->orWhere('ktp', $qSearch));
                });
            })
            ->when($searchOrder !== '', fn ($q) => $q->where('ORDER_NUMBER', 'like', "%{$searchOrder}%"))
            ->when($searchName !== '', function ($q) use ($searchName) {
                $q->where(function ($sub) use ($searchName) {
                    $sub->whereHas('cr_personal', fn ($p) => $p->where('NAME', 'like', "%{$searchName}%"))
                        ->orWhereHas('cr_survey', fn ($s) => $s->where('nama', 'like', "%{$searchName}%"));
                });
            })
            ->when($searchNik !== '', function ($q) use ($searchNik) {
                // Exact match for NIK per security & index guidelines
                $q->where(function ($sub) use ($searchNik) {
                    $sub->whereHas('cr_personal', fn ($p) => $p->where('ID_NUMBER', $searchNik))
                        ->orWhereHas('cr_survey', fn ($s) => $s->where('ktp', $searchNik));
                });
            })
            ->when($orderStatus !== '', function ($q) use ($orderStatus) {
                $q->whereHas('cr_oder', fn ($o) => $o->where('ORDER_STATUS', $orderStatus));
            })
            ->when($surveyStatus !== '', function ($q) use ($surveyStatus) {
                $q->whereHas('cr_survey.survey_approval', fn ($sa) => $sa->where('ONCHARGE_APPRVL', $surveyStatus));
            })
            ->when($dateFrom !== '', fn ($q) => $q->where('CREATE_DATE', '>=', $dateFrom . ' 00:00:00'))
            ->when($dateTo !== '', fn ($q) => $q->where('CREATE_DATE', '<=', $dateTo . ' 23:59:59'))
            ->orderByDesc('CREATE_DATE');

        $paginator = $query->paginate($perPage)->withQueryString();
        $items = collect($paginator->items());

        // Batch-load surveyor names & fallback branches to prevent N+1
        $surveyorIds = $items->pluck('cr_survey.created_by')->filter()->unique()->values()->all();
        $surveyors = !empty($surveyorIds)
            ? User::query()->whereIn('id', $surveyorIds)->pluck('fullname', 'id')->all()
            : [];

        $branchIds = $items->pluck('BRANCH')->filter()->unique()->values()->all();
        $branches = !empty($branchIds)
            ? M_Branch::query()->whereIn('ID', $branchIds)->pluck('NAME', 'ID')->all()
            : [];

        $rows = $items->map(function (M_CrApplication $app) use ($surveyors, $branches) {
            $survey = $app->cr_survey;
            $personal = $app->cr_personal;
            $order = $app->cr_oder;
            $surveyApproval = $survey?->survey_approval;
            $credit = $app->credit;

            $rawNik = (string) ($personal->ID_NUMBER ?? $survey->ktp ?? '');
            $surveyorId = $survey?->created_by;

            $orderStatusText = $this->resolveOrderStatusLabel($order?->ORDER_STATUS, $app->approval?->application_result, $credit?->STATUS_REC);
            $surveyStatusText = $surveyApproval?->ONCHARGE_APPRVL
                ?? ($surveyApproval?->APPROVAL_RESULT ?: ($survey ? 'SURVEI TERCATAT' : '-'));

            $lastUpdated = collect([
                $credit?->MOD_DATE,
                $credit?->CREATED_AT,
                $app->approval?->cr_application_ho_time,
                $app->approval?->cr_application_kapos_time,
                $surveyApproval?->ONCHARGE_TIME,
                $app->MOD_DATE,
                $survey?->updated_at,
                $app->CREATE_DATE,
            ])->filter()->sortDesc()->first();

            return [
                'id' => $app->ID,
                'order_number' => $app->ORDER_NUMBER ?: ($app->FORM_NUMBER ?: '-'),
                'submission_date' => $app->CREATE_DATE ?? $app->ENTRY_DATE ?? $survey?->created_at,
                'customer_name' => $personal->NAME ?? $survey->nama ?? '-',
                'nik_masked' => $this->maskString($rawNik, 4, 4),
                'product_type' => $app->CREDIT_TYPE ?? $order?->TITLE ?? '-',
                'submission_amount' => (float) ($app->SUBMISSION_VALUE ?? $survey?->plafond ?? 0),
                'branch_name' => $survey?->branch?->NAME ?? ($branches[$app->BRANCH] ?? '-'),
                'surveyor_name' => $surveyorId ? ($surveyors[$surveyorId] ?? $surveyorId) : '-',
                'survey_status' => strtoupper((string) $surveyStatusText),
                'order_status' => strtoupper((string) $orderStatusText),
                'last_updated' => $lastUpdated,
            ];
        })->values()->all();

        return [
            'data' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'links' => $paginator->linkCollection()->toArray(),
            ],
        ];
    }

    public function findOrderForAuth(string $orderId): ?M_CrApplication
    {
        return M_CrApplication::query()
            ->select(['ID', 'ORDER_NUMBER', 'BRANCH', 'CR_SURVEY_ID', 'CUST_CODE'])
            ->where('ID', $orderId)
            ->orWhere('ORDER_NUMBER', $orderId)
            ->first();
    }

    public function getOrderDetail(string $orderId, string $scopeKey, bool $canViewSensitive): ?array
    {
        $cacheKey = "monitoring:order:detail:v1:{$scopeKey}:{$orderId}";

        return Cache::remember($cacheKey, 90, function () use ($orderId, $canViewSensitive) {
            $app = M_CrApplication::query()
                ->with([
                    'cr_survey.branch:ID,NAME',
                    'cr_survey.survey_approval',
                    'cr_survey.cr_guarante_vehicle',
                    'cr_survey.cr_guarante_sertification',
                    'cr_survey.cr_survey_document',
                    'cr_personal',
                    'cr_personal_extra',
                    'cr_oder',
                    'cr_spouse',
                    'cr_guarantors',
                    'approval',
                    'credit.customer',
                    'credit.collaterals',
                    'guarantee_vehicles',
                    'guarantee_certifications',
                    'cr_survey_document',
                ])
                ->where('ID', $orderId)
                ->orWhere('ORDER_NUMBER', $orderId)
                ->first();

            if (!$app) {
                return null;
            }

            $survey = $app->cr_survey;
            $personal = $app->cr_personal;
            $personalExtra = $app->cr_personal_extra;
            $order = $app->cr_oder;
            $approval = $app->approval;
            $surveyApproval = $survey?->survey_approval;
            $credit = $app->credit;

            $surveyLogs = $surveyApproval
                ? M_SurveyApprovalLog::query()
                    ->where('SURVEY_APPROVAL_ID', $surveyApproval->ID)
                    ->orderByDesc('ONCHARGE_TIME')
                    ->get()
                : collect();

            // Batch-load user names referenced in survey & approvals
            $userIds = collect([
                $survey?->created_by,
                $app->CREATE_BY,
                $surveyApproval?->ONCHARGE_PERSON,
                $approval?->cr_prospect_kapos,
                $approval?->cr_application_kapos,
                $approval?->cr_application_ho,
                $credit?->CREATED_BY,
            ])->merge($surveyLogs->pluck('ONCHARGE_PERSON'))->filter()->unique()->values()->all();

            $users = !empty($userIds)
                ? User::query()->whereIn('id', $userIds)->pluck('fullname', 'id')->all()
                : [];

            $branchName = $survey?->branch?->NAME
                ?? ($app->BRANCH ? M_Branch::query()->where('ID', $app->BRANCH)->value('NAME') : null)
                ?? '-';

            $rawNik = (string) ($personal?->ID_NUMBER ?? $survey?->ktp ?? $credit?->customer?->ID_NUMBER ?? '');
            $rawKk = (string) ($personal?->KK ?? $survey?->kk ?? $credit?->customer?->KK_NUMBER ?? '');
            $rawPhone = (string) ($personal?->PHONE_PERSONAL ?? $survey?->hp ?? $credit?->customer?->PHONE_PERSONAL ?? '');

            $orderStatusLabel = $this->resolveOrderStatusLabel($order?->ORDER_STATUS, $approval?->application_result, $credit?->STATUS_REC);
            $surveyStatusLabel = strtoupper((string) ($surveyApproval?->ONCHARGE_APPRVL ?: ($surveyApproval?->APPROVAL_RESULT ?: ($survey ? 'SURVEI TERCATAT' : '-'))));

            $lastUpdated = collect([
                $credit?->MOD_DATE,
                $credit?->CREATED_AT,
                $approval?->cr_application_ho_time,
                $approval?->cr_application_kapos_time,
                $surveyApproval?->ONCHARGE_TIME,
                $app->MOD_DATE,
                $survey?->updated_at,
                $app->CREATE_DATE,
            ])->filter()->sortDesc()->first();

            // Collaterals combined from application or survey
            $vehicles = $app->guarantee_vehicles->isNotEmpty()
                ? $app->guarantee_vehicles
                : ($survey?->cr_guarante_vehicle ?? collect());

            $certifications = $app->guarantee_certifications->isNotEmpty()
                ? $app->guarantee_certifications
                : ($survey?->cr_guarante_sertification ?? collect());

            $documents = $this->buildGroupedDocuments($app, $rawNik);
            $timeline = $this->buildTimeline($app, $survey, $surveyApproval, $surveyLogs, $approval, $credit, $users);
            $activityLogs = $this->buildActivityLogs($app, $survey, $surveyApproval, $surveyLogs, $approval, $credit, $users);

            return [
                'order_id' => $app->ID,
                'has_nik' => trim($rawNik) !== '',
                'summary' => [
                    'order_number' => $app->ORDER_NUMBER ?: ($app->FORM_NUMBER ?: '-'),
                    'form_number' => $app->FORM_NUMBER ?: '-',
                    'submission_date' => $app->CREATE_DATE ?? $app->ENTRY_DATE ?? $survey?->created_at,
                    'order_status' => $orderStatusLabel,
                    'survey_status' => $surveyStatusLabel,
                    'branch_name' => $branchName,
                    'surveyor_name' => $survey?->created_by ? ($users[$survey->created_by] ?? $survey->created_by) : '-',
                    'last_updated' => $lastUpdated,
                ],
                'timeline' => $timeline,
                'customer' => [
                    'name' => $personal?->NAME ?? $survey?->nama ?? $credit?->customer?->NAME ?? '-',
                    'nik' => $canViewSensitive ? ($rawNik ?: '-') : $this->maskString($rawNik, 4, 4),
                    'nik_masked' => $this->maskString($rawNik, 4, 4),
                    'kk' => $canViewSensitive ? ($rawKk ?: '-') : $this->maskString($rawKk, 4, 4),
                    'birthplace' => $personal?->BIRTHPLACE ?? $credit?->customer?->BIRTHPLACE ?? '-',
                    'birthdate' => $personal?->BIRTHDATE ?? $survey?->tgl_lahir ?? $credit?->customer?->BIRTHDATE ?? null,
                    'gender' => $personal?->GENDER ?? $credit?->customer?->GENDER ?? '-',
                    'phone' => $canViewSensitive ? ($rawPhone ?: '-') : $this->maskString($rawPhone, 4, 3),
                    'marital_status' => $personal?->MARTIAL_STATUS ?? $credit?->customer?->MARTIAL_STATUS ?? '-',
                    'occupation' => $personal?->OCCUPATION ?? $survey?->usaha ?? $credit?->customer?->OCCUPATION ?? '-',
                    'ktp_address' => $this->formatAddress(
                        $personal?->ADDRESS ?? $survey?->alamat,
                        $personal?->RT ?? $survey?->rt,
                        $personal?->RW ?? $survey?->rw,
                        $personal?->KELURAHAN ?? $survey?->kelurahan,
                        $personal?->KECAMATAN ?? $survey?->kecamatan,
                        $personal?->CITY ?? $survey?->city,
                        $personal?->PROVINCE ?? $survey?->province
                    ),
                    'domicile_address' => $this->formatAddress(
                        $personal?->INS_ADDRESS ?? $personalExtra?->MAIL_ADDRESS,
                        $personal?->INS_RT ?? $personalExtra?->MAIL_RT,
                        $personal?->INS_RW ?? $personalExtra?->MAIL_RW,
                        $personal?->INS_KELURAHAN ?? $personalExtra?->MAIL_KELURAHAN,
                        $personal?->INS_KECAMATAN ?? $personalExtra?->MAIL_KECAMATAN,
                        $personal?->INS_CITY ?? $personalExtra?->MAIL_CITY,
                        $personal?->INS_PROVINCE ?? $personalExtra?->MAIL_PROVINCE
                    ),
                ],
                'loan' => [
                    'credit_type' => $app->CREDIT_TYPE ?? $credit?->CREDIT_TYPE ?? '-',
                    'product_name' => $order?->TITLE ?? $order?->CATEGORY ?? $app->CREDIT_TYPE ?? '-',
                    'submission_value' => (float) ($app->SUBMISSION_VALUE ?? $survey?->plafond ?? 0),
                    'approved_value' => (float) ($app->ACC_VALUE ?? $credit?->PCPL_ORI ?? 0),
                    'tenor' => $app->INSTALLMENT_COUNT ?? $app->TENOR ?? $survey?->tenor ?? '-',
                    'installment' => (float) ($app->INSTALLMENT ?? $credit?->INSTALLMENT ?? $survey?->angsuran ?? 0),
                    'purpose' => $survey?->tujuan_kredit ?? $order?->ORDER_TIPE ?? '-',
                    'disbursement_date' => $credit?->ENTRY_DATE ?? null,
                    'loan_number' => $credit?->LOAN_NUMBER ?? '-',
                    'loan_status' => $credit ? $this->mapCreditStatus($credit->STATUS_REC, $credit->STATUS) : 'BELUM DICAIRKAN',
                    'collaterals_vehicle' => $vehicles->map(fn ($v) => [
                        'brand' => $v->BRAND ?? '-',
                        'type' => $v->TYPE ?? '-',
                        'year' => $v->PRODUCTION_YEAR ?? '-',
                        'police_number' => $v->POLICE_NUMBER ?? '-',
                        'bpkb_number' => $v->BPKB_NUMBER ?? '-',
                        'value' => (float) ($v->VALUE ?? 0),
                    ])->values()->all(),
                    'collaterals_certification' => $certifications->map(fn ($c) => [
                        'no_sertifikat' => $c->NO_SERTIFIKAT ?? '-',
                        'status_kepemilikan' => $c->STATUS_KEPEMILIKAN ?? '-',
                        'luas_tanah' => $c->LUAS_TANAH ?? '-',
                        'luas_bangunan' => $c->LUAS_BANGUNAN ?? '-',
                        'atas_nama' => $c->ATAS_NAMA ?? '-',
                        'nilai' => (float) ($c->NILAI ?? 0),
                    ])->values()->all(),
                ],
                'survey' => [
                    'surveyor_name' => $survey?->created_by ? ($users[$survey->created_by] ?? $survey->created_by) : '-',
                    'assigned_at' => $survey?->created_at ?? null,
                    'visit_date' => $survey?->visit_date ?? null,
                    'executed_at' => $surveyApproval?->ONCHARGE_TIME ?? $survey?->updated_at ?? null,
                    'status' => $surveyStatusLabel,
                    'location' => $this->formatAddress(
                        $survey?->alamat,
                        $survey?->rt,
                        $survey?->rw,
                        $survey?->kelurahan,
                        $survey?->kecamatan,
                        $survey?->city,
                        $survey?->province
                    ),
                    'gps_coordinates' => '-',
                    'result' => $surveyApproval?->APPROVAL_RESULT ?? '-',
                    'notes' => $survey?->survey_note ?? $order?->SURVEY_NOTE ?? '-',
                    'recommendation' => $surveyApproval?->ONCHARGE_DESCR ?? $approval?->cr_application_kapos_note ?? '-',
                    'rejection_reason' => $this->extractRejectionReason($surveyApproval, $approval),
                ],
                'employment' => [
                    'occupation' => $personal?->OCCUPATION ?? $survey?->usaha ?? '-',
                    'company_or_business' => $survey?->usaha ?? $survey?->sector ?? '-',
                    'work_period' => $order?->WORK_PERIOD ?? $survey?->work_period ?? '-',
                    'income_personal' => (float) ($order?->INCOME_PERSONAL ?? $survey?->income_personal ?? 0),
                    'income_spouse' => (float) ($order?->INCOME_SPOUSE ?? $survey?->income_spouse ?? 0),
                    'income_other' => (float) ($order?->INCOME_OTHER ?? $survey?->income_other ?? 0),
                    'expenses' => (float) ($order?->EXPENSES ?? $survey?->expenses ?? 0),
                    'dependants' => $order?->DEPENDANTS ?? '-',
                    'npwp' => $order?->NO_NPWP ?? '-',
                ],
                'documents' => $documents,
                'activity_logs' => $activityLogs,
            ];
        });
    }

    public function resolveDocumentForOrder(string $orderId, string $documentId): ?array
    {
        $app = M_CrApplication::query()
            ->select(['ID', 'CR_SURVEY_ID', 'CUST_CODE', 'ORDER_NUMBER'])
            ->with(['cr_personal:ID,APPLICATION_ID,ID_NUMBER', 'cr_survey:id,ktp', 'credit.collaterals:ID,CR_CREDIT_ID'])
            ->where('ID', $orderId)
            ->orWhere('ORDER_NUMBER', $orderId)
            ->first();

        if (!$app) {
            return null;
        }

        // 1. Check cr_survey_document scoped to CR_SURVEY_ID
        if ($app->CR_SURVEY_ID) {
            $surveyDoc = M_CrSurveyDocument::query()
                ->where('ID', $documentId)
                ->where('CR_SURVEY_ID', $app->CR_SURVEY_ID)
                ->first();
            if ($surveyDoc) {
                return ['path' => $surveyDoc->PATH, 'type' => $surveyDoc->TYPE];
            }
        }

        // 2. Check customer_document scoped to customer IDs of this order
        $nik = trim((string) ($app->cr_personal?->ID_NUMBER ?? $app->cr_survey?->ktp ?? ''));
        $customerIds = M_Customer::query()
            ->where(function ($q) use ($app, $nik) {
                if ($app->CUST_CODE) {
                    $q->orWhere('CUST_CODE', $app->CUST_CODE);
                }
                if ($nik !== '') {
                    $q->orWhere('ID_NUMBER', $nik);
                }
            })
            ->pluck('ID')
            ->all();

        if (!empty($customerIds)) {
            $custDoc = M_CustomerDocument::query()
                ->where('ID', $documentId)
                ->whereIn('CUSTOMER_ID', $customerIds)
                ->first();
            if ($custDoc) {
                return ['path' => $custDoc->PATH, 'type' => $custDoc->TYPE];
            }
        }

        // 3. Check cr_collateral_document scoped to collaterals of this order's credit
        $collateralIds = $app->credit?->collaterals?->pluck('ID')->all() ?? [];
        if (!empty($collateralIds)) {
            $colDoc = M_CrCollateralDocument::query()
                ->where('ID', $documentId)
                ->whereIn('COLLATERAL_ID', $collateralIds)
                ->first();
            if ($colDoc) {
                return ['path' => $colDoc->PATH, 'type' => $colDoc->TYPE];
            }
        }

        return null;
    }

    private function buildGroupedDocuments(M_CrApplication $app, string $rawNik): array
    {
        $categories = [
            'Foto KTP' => [],
            'Foto Kartu Keluarga' => [],
            'Foto Selfie Customer' => [],
            'Foto Rumah' => [],
            'Foto Tempat Usaha' => [],
            'Foto Jaminan' => [],
            'Foto Hasil Survei' => [],
            'Slip Gaji' => [],
            'Dokumen Pendukung Lainnya' => [],
        ];

        $seenIds = [];

        $pushDoc = function ($id, $type, $path, $createdAt, $size = null) use (&$categories, &$seenIds, $app) {
            if (!$id || !$path || isset($seenIds[$id])) {
                return;
            }
            $seenIds[$id] = true;
            $category = $this->categorizeDocument((string) $type);
            $ext = strtolower((string) pathinfo(parse_url((string) $path, PHP_URL_PATH) ?: (string) $path, PATHINFO_EXTENSION));
            $categories[$category][] = [
                'id' => (string) $id,
                'type' => strtoupper((string) ($type ?: 'DOKUMEN')),
                'uploaded_at' => $createdAt,
                'size' => $size,
                'is_pdf' => $ext === 'pdf',
                'stream_url' => route('web.monitoring.orders.document', [
                    'order' => $app->ID,
                    'document' => (string) $id,
                ]),
            ];
        };

        foreach ($app->cr_survey_document as $doc) {
            $pushDoc($doc->ID, $doc->TYPE, $doc->PATH, $doc->CREATED_AT, $doc->SIZE);
        }
        foreach ($app->cr_survey?->cr_survey_document ?? [] as $doc) {
            $pushDoc($doc->ID, $doc->TYPE, $doc->PATH, $doc->CREATED_AT, $doc->SIZE);
        }

        if ($app->CUST_CODE || $rawNik !== '') {
            $customerIds = M_Customer::query()
                ->where(function ($q) use ($app, $rawNik) {
                    if ($app->CUST_CODE) {
                        $q->orWhere('CUST_CODE', $app->CUST_CODE);
                    }
                    if ($rawNik !== '') {
                        $q->orWhere('ID_NUMBER', $rawNik);
                    }
                })
                ->pluck('ID')
                ->all();

            if (!empty($customerIds)) {
                $custDocs = M_CustomerDocument::query()
                    ->whereIn('CUSTOMER_ID', $customerIds)
                    ->orderByDesc('TIMESTAMP')
                    ->get();
                foreach ($custDocs as $doc) {
                    $pushDoc($doc->ID, $doc->TYPE, $doc->PATH, $doc->TIMESTAMP);
                }
            }
        }

        $collateralIds = $app->credit?->collaterals?->pluck('ID')->all() ?? [];
        if (!empty($collateralIds)) {
            $colDocs = M_CrCollateralDocument::query()
                ->whereIn('COLLATERAL_ID', $collateralIds)
                ->get();
            foreach ($colDocs as $doc) {
                $pushDoc($doc->ID, $doc->TYPE, $doc->PATH, null);
            }
        }

        return collect($categories)->map(fn ($items, $label) => [
            'category' => $label,
            'items' => $items,
        ])->values()->all();
    }

    private function categorizeDocument(string $type): string
    {
        $t = strtolower(trim($type));
        if (str_contains($t, 'ktp')) {
            return 'Foto KTP';
        }
        if ($t === 'kk' || str_contains($t, 'kartu_keluarga') || str_contains($t, 'keluarga')) {
            return 'Foto Kartu Keluarga';
        }
        if (str_contains($t, 'selfie') || str_contains($t, 'nasabah') || str_contains($t, 'foto_diri')) {
            return 'Foto Selfie Customer';
        }
        if (str_contains($t, 'rumah') || str_contains($t, 'domisili')) {
            return 'Foto Rumah';
        }
        if (str_contains($t, 'usaha') || str_contains($t, 'toko') || str_contains($t, 'kantor')) {
            return 'Foto Tempat Usaha';
        }
        if (str_contains($t, 'jaminan') || str_contains($t, 'bpkb') || str_contains($t, 'stnk') || str_contains($t, 'sertifikat') || str_contains($t, 'kendaraan') || str_contains($t, 'unit') || str_contains($t, 'depan') || str_contains($t, 'belakang') || str_contains($t, 'kanan') || str_contains($t, 'kiri')) {
            return 'Foto Jaminan';
        }
        if (str_contains($t, 'survei') || str_contains($t, 'survey') || str_contains($t, 'canvasing')) {
            return 'Foto Hasil Survei';
        }
        if (str_contains($t, 'gaji') || str_contains($t, 'slip') || str_contains($t, 'rekening')) {
            return 'Slip Gaji';
        }
        return 'Dokumen Pendukung Lainnya';
    }

    private function buildTimeline(
        M_CrApplication $app,
        $survey,
        $surveyApproval,
        $surveyLogs,
        $approval,
        $credit,
        array $users
    ): array {
        $steps = [];

        // 1. Survei / Prospek
        $steps[] = [
            'stage' => 'Survei & Prospek',
            'status' => $survey ? 'completed' : 'pending',
            'timestamp' => $survey?->created_at ?? null,
            'actor' => $survey?->created_by ? ($users[$survey->created_by] ?? $survey->created_by) : '-',
            'note' => $survey?->survey_note ?? null,
            'reason' => null,
        ];

        // 2. Pengajuan Order Dibuat
        $steps[] = [
            'stage' => 'Pengajuan Order Dibuat',
            'status' => 'completed',
            'timestamp' => $app->CREATE_DATE ?? $app->ENTRY_DATE ?? null,
            'actor' => $app->CREATE_BY ? ($users[$app->CREATE_BY] ?? $app->CREATE_BY) : '-',
            'note' => $app->ORDER_NUMBER ? "No. Order: {$app->ORDER_NUMBER}" : null,
            'reason' => null,
        ];

        // 3. Verifikasi & Persetujuan Survei
        $surveyRes = strtolower((string) ($surveyApproval?->APPROVAL_RESULT ?? $surveyApproval?->ONCHARGE_APPRVL ?? ''));
        $surveyStepStatus = 'pending';
        if ($surveyApproval) {
            if (str_contains($surveyRes, 'reject') || str_contains($surveyRes, 'tolak')) {
                $surveyStepStatus = 'rejected';
            } elseif (str_contains($surveyRes, 'cancel') || str_contains($surveyRes, 'batal')) {
                $surveyStepStatus = 'cancelled';
            } elseif ($surveyApproval->ONCHARGE_TIME || str_contains($surveyRes, 'approv') || str_contains($surveyRes, 'setuju') || str_contains($surveyRes, 'yes')) {
                $surveyStepStatus = 'completed';
            } else {
                $surveyStepStatus = 'in_progress';
            }
        }
        $steps[] = [
            'stage' => 'Approval Survei',
            'status' => $surveyStepStatus,
            'timestamp' => $surveyApproval?->ONCHARGE_TIME ?? null,
            'actor' => $surveyApproval?->ONCHARGE_PERSON ? ($users[$surveyApproval->ONCHARGE_PERSON] ?? $surveyApproval->ONCHARGE_PERSON) : '-',
            'note' => $surveyApproval?->ONCHARGE_APPRVL ?? null,
            'reason' => $surveyStepStatus === 'rejected' || $surveyStepStatus === 'cancelled' ? ($surveyApproval?->ONCHARGE_DESCR ?? null) : null,
        ];

        // 4. Approval Kapos
        $kaposStatus = 'pending';
        if ($approval?->cr_application_kapos_time) {
            $kaposStatus = 'completed';
        } elseif ($surveyStepStatus === 'completed' && !$credit) {
            $kaposStatus = 'in_progress';
        }
        $steps[] = [
            'stage' => 'Approval Kapos',
            'status' => $kaposStatus,
            'timestamp' => $approval?->cr_application_kapos_time ?? null,
            'actor' => $approval?->cr_application_kapos ? ($users[$approval->cr_application_kapos] ?? $approval->cr_application_kapos) : '-',
            'note' => $approval?->cr_application_kapos_note ?? null,
            'reason' => $approval?->cr_application_kapos_desc ?? null,
        ];

        // 5. Approval HO
        $appRes = strtolower((string) ($approval?->application_result ?? ''));
        $hoStatus = 'pending';
        if ($approval?->cr_application_ho_time) {
            if (str_contains($appRes, 'reject') || str_contains($appRes, 'tolak')) {
                $hoStatus = 'rejected';
            } elseif (str_contains($appRes, 'cancel') || str_contains($appRes, 'batal')) {
                $hoStatus = 'cancelled';
            } else {
                $hoStatus = 'completed';
            }
        } elseif ($kaposStatus === 'completed' && !$credit) {
            $hoStatus = 'in_progress';
        }
        $steps[] = [
            'stage' => 'Approval HO',
            'status' => $hoStatus,
            'timestamp' => $approval?->cr_application_ho_time ?? null,
            'actor' => $approval?->cr_application_ho ? ($users[$approval->cr_application_ho] ?? $approval->cr_application_ho) : '-',
            'note' => $approval?->application_result ?: ($approval?->cr_application_ho_note ?? null),
            'reason' => ($hoStatus === 'rejected' || $hoStatus === 'cancelled') ? ($approval?->cr_application_ho_desc ?? null) : null,
        ];

        // 6. Pencairan Kredit
        $steps[] = [
            'stage' => 'Pencairan Kredit',
            'status' => $credit ? 'completed' : (($hoStatus === 'rejected' || $hoStatus === 'cancelled') ? 'cancelled' : 'pending'),
            'timestamp' => $credit?->CREATED_AT ?? $credit?->ENTRY_DATE ?? null,
            'actor' => $credit?->CREATED_BY ? ($users[$credit->CREATED_BY] ?? $credit->CREATED_BY) : '-',
            'note' => $credit ? "No. Kontrak: {$credit->LOAN_NUMBER}" : null,
            'reason' => null,
        ];

        // 7. Status Penyelesaian Kredit
        $creditClosed = $credit && in_array(strtoupper((string) $credit->STATUS_REC), ['CL', 'BL', 'PT', 'LN'], true);
        $steps[] = [
            'stage' => 'Selesai / Lunas',
            'status' => $creditClosed ? 'completed' : ($credit ? 'in_progress' : 'pending'),
            'timestamp' => $creditClosed ? ($credit->MOD_DATE ?? $credit->END_DATE ?? null) : null,
            'actor' => '-',
            'note' => $credit ? $this->mapCreditStatus($credit->STATUS_REC, $credit->STATUS) : null,
            'reason' => null,
        ];

        return $steps;
    }

    private function buildActivityLogs(
        M_CrApplication $app,
        $survey,
        $surveyApproval,
        $surveyLogs,
        $approval,
        $credit,
        array $users
    ): array {
        $logs = [];

        foreach ($surveyLogs as $log) {
            $logs[] = [
                'timestamp' => $log->ONCHARGE_TIME,
                'actor' => $log->ONCHARGE_PERSON ? ($users[$log->ONCHARGE_PERSON] ?? $log->ONCHARGE_PERSON) : '-',
                'activity' => 'Update Approval Survei',
                'previous_status' => '-',
                'new_status' => strtoupper((string) ($log->ONCHARGE_APPRVL ?: $log->APPROVAL_RESULT ?: '-')),
                'note' => $log->ONCHARGE_DESCR ?? '-',
            ];
        }

        if ($approval?->cr_application_ho_time) {
            $logs[] = [
                'timestamp' => $approval->cr_application_ho_time,
                'actor' => $approval->cr_application_ho ? ($users[$approval->cr_application_ho] ?? $approval->cr_application_ho) : '-',
                'activity' => 'Keputusan Approval HO',
                'previous_status' => 'KAPOS APPROVED',
                'new_status' => strtoupper((string) ($approval->application_result ?: 'PROCESSED')),
                'note' => $approval->cr_application_ho_desc ?: ($approval->cr_application_ho_note ?: '-'),
            ];
        }

        if ($approval?->cr_application_kapos_time) {
            $logs[] = [
                'timestamp' => $approval->cr_application_kapos_time,
                'actor' => $approval->cr_application_kapos ? ($users[$approval->cr_application_kapos] ?? $approval->cr_application_kapos) : '-',
                'activity' => 'Keputusan Approval Kapos',
                'previous_status' => 'PENGAJUAN',
                'new_status' => 'KAPOS REVIEWED',
                'note' => $approval->cr_application_kapos_desc ?: ($approval->cr_application_kapos_note ?: '-'),
            ];
        }

        if ($credit?->CREATED_AT) {
            $logs[] = [
                'timestamp' => $credit->CREATED_AT,
                'actor' => $credit->CREATED_BY ? ($users[$credit->CREATED_BY] ?? $credit->CREATED_BY) : '-',
                'activity' => 'Pencairan Kredit Dibentuk',
                'previous_status' => 'APPROVED',
                'new_status' => $this->mapCreditStatus($credit->STATUS_REC, $credit->STATUS),
                'note' => "No. Kontrak {$credit->LOAN_NUMBER}",
            ];
        }

        if ($app->CREATE_DATE) {
            $logs[] = [
                'timestamp' => $app->CREATE_DATE,
                'actor' => $app->CREATE_BY ? ($users[$app->CREATE_BY] ?? $app->CREATE_BY) : '-',
                'activity' => 'Order Pengajuan Dibuat',
                'previous_status' => '-',
                'new_status' => strtoupper((string) ($app->cr_oder?->ORDER_STATUS ?: 'CREATED')),
                'note' => "No. Order {$app->ORDER_NUMBER}",
            ];
        }

        usort($logs, fn ($a, $b) => strcmp((string) ($b['timestamp'] ?? ''), (string) ($a['timestamp'] ?? '')));

        return $logs;
    }

    private function resolveOrderStatusLabel(?string $orderStatus, ?string $approvalResult, ?string $creditStatusRec): string
    {
        if ($creditStatusRec) {
            return $this->mapCreditStatus($creditStatusRec, null);
        }
        if ($approvalResult && trim($approvalResult) !== '') {
            return strtoupper(trim($approvalResult));
        }
        if ($orderStatus && trim($orderStatus) !== '') {
            return strtoupper(trim($orderStatus));
        }
        return 'PROSES';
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

    private function extractRejectionReason($surveyApproval, $approval): string
    {
        $candidates = [
            $approval?->cr_application_ho_desc,
            $approval?->cr_application_kapos_desc,
            $surveyApproval?->ONCHARGE_DESCR,
        ];
        foreach ($candidates as $c) {
            if ($c && trim((string) $c) !== '') {
                return trim((string) $c);
            }
        }
        return '-';
    }

    private function formatAddress($addr, $rt, $rw, $kel, $kec, $city, $prov): string
    {
        $parts = array_filter([
            trim((string) ($addr ?? '')),
            ($rt || $rw) ? 'RT ' . ($rt ?: '-') . ' / RW ' . ($rw ?: '-') : '',
            trim((string) ($kel ?? '')),
            trim((string) ($kec ?? '')),
            trim((string) ($city ?? '')),
            trim((string) ($prov ?? '')),
        ], fn ($p) => $p !== '');

        return !empty($parts) ? implode(', ', $parts) : '-';
    }

    private function maskString(?string $value, int $start = 4, int $end = 4): string
    {
        $val = trim((string) ($value ?? ''));
        if ($val === '') {
            return '-';
        }
        $len = strlen($val);
        if ($len <= ($start + $end)) {
            return str_repeat('*', $len);
        }
        return substr($val, 0, $start) . str_repeat('*', $len - $start - $end) . substr($val, -$end);
    }

    public function getDowngradeOptions(string $orderId): array
    {
        $app = M_CrApplication::query()
            ->with(['approval', 'cr_survey.survey_approval', 'credit'])
            ->find($orderId);

        if (!$app) {
            return [];
        }

        // Tidak boleh turunkan status jika kontrak credit aktif sudah terbentuk
        if ($app->credit && strtoupper((string) $app->credit->STATUS) === 'A') {
            return [];
        }

        $currentCode = strtoupper((string) (
            $app->approval?->code
            ?? $app->cr_survey?->survey_approval?->CODE
            ?? ''
        ));

        $catalog = [
            'WAHO' => ['code' => 'WAHO', 'label' => 'WAHO — Menunggu Approval HO', 'result' => 'menunggu ho'],
            'REORHO' => ['code' => 'REORHO', 'label' => 'REORHO — Revisi HO', 'result' => 'ada revisi ho'],
            'WAKPS' => ['code' => 'WAKPS', 'label' => 'WAKPS — Menunggu Approval Kapos', 'result' => 'menunggu kapos'],
            'REORKPS' => ['code' => 'REORKPS', 'label' => 'REORKPS — Revisi Kapos', 'result' => 'ada revisi kapos'],
            'DROR' => ['code' => 'DROR', 'label' => 'DROR — Draft Order', 'result' => 'draft order'],
            'WADM' => ['code' => 'WADM', 'label' => 'WADM — Menunggu Admin', 'result' => 'menunggu admin'],
            'DRSVY' => ['code' => 'DRSVY', 'label' => 'DRSVY — Draft Survei', 'result' => 'draft survey'],
        ];

        $transitions = [
            'APHO' => ['WAHO', 'REORHO', 'WAKPS'],
            'CLHO' => ['WAHO', 'REORHO', 'WAKPS'],
            'WAHO' => ['WAKPS', 'REORKPS', 'WADM'],
            'APKPS' => ['WAKPS', 'REORKPS', 'WADM'],
            'CLKPS' => ['WAKPS', 'REORKPS', 'WADM'],
            'WAKPS' => ['DROR', 'WADM', 'DRSVY'],
            'REORHO' => ['WAKPS', 'DROR', 'WADM'],
            'REORKPS' => ['DROR', 'WADM', 'DRSVY'],
            'REORADM' => ['WADM', 'DRSVY'],
            'DROR' => ['WADM', 'DRSVY'],
            'WADM' => ['DRSVY'],
        ];

        $allowedCodes = $transitions[$currentCode] ?? [];

        return array_values(array_map(fn ($code) => $catalog[$code], $allowedCodes));
    }

    public function downgradeStatus(string $orderId, string $targetCode, string $reason, User $actor, string $scopeKey): array
    {
        $options = $this->getDowngradeOptions($orderId);
        $selected = collect($options)->firstWhere('code', strtoupper($targetCode));

        if (!$selected) {
            throw ValidationException::withMessages([
                'target_code' => 'Transisi penurunan status tidak diizinkan untuk kondisi order saat ini.',
            ]);
        }

        $now = Carbon::now('Asia/Jakarta');

        DB::transaction(function () use ($orderId, $selected, $reason, $actor, $now) {
            $app = M_CrApplication::query()
                ->with(['approval', 'cr_survey.survey_approval', 'cr_oder', 'credit'])
                ->lockForUpdate()
                ->findOrFail($orderId);

            if ($app->credit && strtoupper((string) $app->credit->STATUS) === 'A') {
                throw ValidationException::withMessages([
                    'target_code' => 'Order sudah menjadi Credit aktif, tidak dapat diturunkan statusnya.',
                ]);
            }

            $code = $selected['code'];
            $result = $selected['result'];
            $desc = $reason !== '' ? $reason : "Penurunan status ke {$code}";

            $approval = $app->approval ?? M_ApplicationApproval::where('cr_application_id', $app->ID)->first();
            if ($approval) {
                $approval->update([
                    'code' => $code,
                    'application_result' => $result,
                    'cr_application_ho_desc' => $desc,
                ]);

                M_ApplicationApprovalLog::create([
                    'CODE' => $code,
                    'POSITION' => $actor->position ?? 'SUPERADMIN',
                    'APPLICATION_APPROVAL_ID' => $app->ID,
                    'ONCHARGE_PERSON' => $actor->id,
                    'ONCHARGE_TIME' => $now,
                    'ONCHARGE_DESCR' => $desc,
                    'APPROVAL_RESULT' => $result,
                ]);
            }

            $surveyApproval = $app->cr_survey?->survey_approval
                ?? ($app->CR_SURVEY_ID ? M_SurveyApproval::where('CR_SURVEY_ID', $app->CR_SURVEY_ID)->first() : null);

            if ($surveyApproval) {
                $surveyApproval->update([
                    'CODE' => $code,
                    'ONCHARGE_PERSON' => $actor->id,
                    'ONCHARGE_TIME' => $now,
                    'ONCHARGE_DESCR' => $desc,
                    'APPROVAL_RESULT' => $result,
                ]);

                M_SurveyApprovalLog::create([
                    'CODE' => $code,
                    'SURVEY_APPROVAL_ID' => $app->CR_SURVEY_ID,
                    'ONCHARGE_PERSON' => $actor->id,
                    'ONCHARGE_TIME' => $now,
                    'APPROVAL_RESULT' => $result,
                ]);
            }
        });

        Cache::forget("monitoring:order:detail:v1:{$scopeKey}:{$orderId}");

        return $selected;
    }
}
