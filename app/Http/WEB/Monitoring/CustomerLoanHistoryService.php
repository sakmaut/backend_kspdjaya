<?php

namespace App\Http\WEB\Monitoring;

use App\Http\Credit\Blacklist\BlacklistEntity;
use App\Models\M_CrApplication;
use App\Models\M_CrBlacklist;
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
        int $perPage = 10,
        ?string $kk = null
    ): array {
        $normalizedNik = trim((string) ($nik ?? ''));
        $normalizedKk = trim((string) ($kk ?? ''));

        if ($normalizedNik === '' || strlen($normalizedNik) < 6) {
            return $this->emptyPayload($page, $perPage);
        }

        $nikHash = hash_hmac('sha256', $normalizedNik, (string) config('app.key'));
        $allowedFilter = in_array($statusFilter, ['all', 'active', 'paid', 'overdue', 'rejected', 'cancelled'], true)
            ? $statusFilter
            : 'all';

        $cacheKey = "monitoring:slik_history:v3:{$scopeKey}:{$nikHash}:{$allowedFilter}:p{$page}:pp{$perPage}";

        return Cache::remember($cacheKey, 180, function () use (
            $normalizedNik,
            $normalizedKk,
            $currentOrderNumber,
            $allowedBranches,
            $allowedFilter,
            $page,
            $perPage,
            $scopeKey,
            $nikHash
        ) {
            $custCodes = M_Customer::query()
                ->where('ID_NUMBER', $normalizedNik)
                ->pluck('CUST_CODE')
                ->filter()
                ->unique()
                ->values()
                ->all();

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

            $allLoanNumbers = M_Credit::query()
                ->where(function ($q) use ($custCodes, $matchingOrderNumbers) {
                    if (!empty($custCodes)) {
                        $q->orWhereIn('CUST_CODE', $custCodes);
                    }
                    if (!empty($matchingOrderNumbers)) {
                        $q->orWhereIn('ORDER_NUMBER', $matchingOrderNumbers);
                    }
                })
                ->when($allowedBranches !== null, fn ($q) => $q->whereIn('BRANCH', $allowedBranches))
                ->pluck('LOAN_NUMBER')
                ->filter()
                ->unique()
                ->values()
                ->all();

            $blacklist = $this->checkMasterBlacklist($normalizedNik, $normalizedKk, $allLoanNumbers);
            $dpdMap = $this->getOverdueDaysByLoanNumbers($allLoanNumbers);
            $summary = $this->getSummary($scopeKey, $nikHash, $custCodes, $matchingOrderNumbers, $allowedBranches, $dpdMap);
            $assessment = $this->evaluateEligibility($summary, $blacklist);

            if (empty($custCodes) && empty($matchingOrderNumbers)) {
                return [
                    'summary' => $summary,
                    'blacklist' => $blacklist,
                    'assessment' => $assessment,
                    'items' => [],
                    'pagination' => [
                        'current_page' => $page,
                        'last_page' => 1,
                        'per_page' => $perPage,
                        'total' => 0,
                    ],
                ];
            }

            if (in_array($allowedFilter, ['rejected', 'cancelled'], true)) {
                return $this->queryApplicationsOnly(
                    $matchingOrderNumbers,
                    $currentOrderNumber,
                    $allowedBranches,
                    $allowedFilter,
                    $summary,
                    $blacklist,
                    $assessment,
                    $page,
                    $perPage
                );
            }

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
                    'FIRST_ARR_DATE',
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

            $credits = $creditQuery->orderByDesc('ENTRY_DATE')->orderByDesc('CREATED_AT')->paginate($perPage, ['*'], 'page', $page);

            $rows = collect($credits->items())->map(function (M_Credit $c) use ($currentOrderNumber, $dpdMap) {
                $pcplOri = (float) ($c->PCPL_ORI ?? 0);
                $paidPrincipal = (float) ($c->PAID_PRINCIPAL ?? 0);
                $outstanding = $c->STATUS_REC === 'AC' ? max(0, $pcplOri - $paidPrincipal) : 0.0;
                $arrears = $c->STATUS_REC === 'AC'
                    ? (float) ($c->DUE_PRINCIPAL ?? 0) + (float) ($c->DUE_INTEREST ?? 0) + (float) ($c->DUE_PENALTY ?? 0)
                    : 0.0;

                $dpd = (int) ($dpdMap[$c->LOAN_NUMBER] ?? 0);
                if ($c->STATUS_REC !== 'AC') {
                    $dpd = 0;
                }
                [$kolCode, $kolLabel] = $this->resolveKol($c->STATUS_REC, $dpd, $arrears);

                return [
                    'credit_id' => $c->ID,
                    'order_id' => $c->cr_application->ID ?? null,
                    'order_number' => $c->ORDER_NUMBER ?? '-',
                    'loan_number' => $c->LOAN_NUMBER ?? '-',
                    'submission_date' => $c->cr_application->CREATE_DATE ?? $c->cr_application->ENTRY_DATE ?? $c->CREATED_AT,
                    'disbursement_date' => $c->ENTRY_DATE,
                    'maturity_date' => $c->END_DATE,
                    'product_type' => $c->CREDIT_TYPE ?? ($c->cr_application->CREDIT_TYPE ?? '-'),
                    'loan_amount' => $pcplOri,
                    'tenor' => $c->INSTALLMENT_COUNT ?? ($c->cr_application->INSTALLMENT_COUNT ?? 0),
                    'installment' => (float) ($c->INSTALLMENT ?? 0),
                    'outstanding' => $outstanding,
                    'arrears' => $arrears,
                    'dpd_days' => $dpd,
                    'kol_code' => $kolCode,
                    'collectibility_status' => $kolLabel,
                    'loan_status' => $this->mapCreditStatus($c->STATUS_REC, $c->STATUS),
                    'status_code' => $c->STATUS_REC,
                    'branch_name' => $c->branch->NAME ?? '-',
                    'is_current_order' => $c->ORDER_NUMBER !== null && $c->ORDER_NUMBER === $currentOrderNumber,
                ];
            })->values()->all();

            return [
                'summary' => $summary,
                'blacklist' => $blacklist,
                'assessment' => $assessment,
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

    private function checkMasterBlacklist(string $nik, string $kk, array $loanNumbers): array
    {
        $matches = [];

        $crBlacklistRows = M_CrBlacklist::query()
            ->select(['ID', 'LOAN_NUMBER', 'KTP', 'KK', 'STATUS', 'PERSON', 'DATE_ADD', 'NOTE'])
            ->where(function ($q) use ($nik, $kk, $loanNumbers) {
                $q->where('KTP', $nik);
                if ($kk !== '') {
                    $q->orWhere('KK', $kk);
                }
                if (!empty($loanNumbers)) {
                    $q->orWhereIn('LOAN_NUMBER', $loanNumbers);
                }
            })
            ->get();

        foreach ($crBlacklistRows as $row) {
            $matches[] = [
                'source' => 'Master Blacklist (cr_blacklist)',
                'loan_number' => $row->LOAN_NUMBER ?: '-',
                'name' => $row->PERSON ?: ($row->KTP ?: '-'),
                'status' => strtoupper((string) ($row->STATUS ?: 'BLACKLIST')),
                'date_added' => $row->DATE_ADD,
                'note' => $row->NOTE ?: 'Terdaftar pada master blacklist kredit',
            ];
        }

        $caseRows = BlacklistEntity::query()
            ->select(['id', 'category', 'value', 'status', 'reason', 'created_at'])
            ->where(function ($q) use ($nik, $kk, $loanNumbers) {
                $q->where('value', $nik);
                if ($kk !== '') {
                    $q->orWhere('value', $kk);
                }
                if (!empty($loanNumbers)) {
                    $q->orWhereIn('value', $loanNumbers);
                }
            })
            ->where(function ($q) {
                $q->whereNull('status')->orWhereNotIn(DB::raw('UPPER(status)'), ['INACTIVE', 'NONAKTIF', 'DELETED']);
            })
            ->get();

        foreach ($caseRows as $row) {
            $matches[] = [
                'source' => 'Blacklist Case (cr_blacklist_case)',
                'loan_number' => '-',
                'name' => $row->category ?: 'NIK/KK',
                'status' => strtoupper((string) ($row->status ?: 'ACTIVE')),
                'date_added' => $row->created_at,
                'note' => $row->reason ?: 'Teridentifikasi pada daftar blacklist case',
            ];
        }

        return [
            'is_blacklisted' => count($matches) > 0,
            'total_matches' => count($matches),
            'matches' => $matches,
        ];
    }

    private function getOverdueDaysByLoanNumbers(array $loanNumbers): array
    {
        if (empty($loanNumbers)) {
            return [];
        }

        $rows = DB::table('credit_schedule')
            ->selectRaw("LOAN_NUMBER, GREATEST(0, DATEDIFF(CURDATE(), MIN(PAYMENT_DATE))) AS max_dpd")
            ->whereIn('LOAN_NUMBER', $loanNumbers)
            ->where(function ($q) {
                $q->whereNull('PAID_FLAG')->orWhere('PAID_FLAG', '!=', 'PAID');
            })
            ->where('PAYMENT_DATE', '<', DB::raw('CURDATE()'))
            ->groupBy('LOAN_NUMBER')
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $map[(string) $r->LOAN_NUMBER] = (int) $r->max_dpd;
        }
        return $map;
    }

    private function resolveKol(?string $statusRec, int $dpd, float $arrears): array
    {
        $rec = strtoupper((string) $statusRec);
        if ($rec === 'BL') {
            return [5, 'Kol 5 - Macet (BL)'];
        }
        if ($rec !== 'AC') {
            return [1, 'Kol 1 - Lunas'];
        }
        if ($dpd > 180) {
            return [5, 'Kol 5 - Macet'];
        }
        if ($dpd > 120) {
            return [4, 'Kol 4 - Diragukan'];
        }
        if ($dpd > 90) {
            return [3, 'Kol 3 - Kurang Lancar'];
        }
        if ($dpd > 0 || $arrears > 0) {
            return [2, 'Kol 2 - DPK'];
        }
        return [1, 'Kol 1 - Lancar'];
    }

    private function evaluateEligibility(array $summary, array $blacklist): array
    {
        $score = 0;
        $parameters = [];
        $hardRejectReasons = [];
        $warningReasons = [];

        // 1. Parameter Master Blacklist (Bobot 30)
        $hasBlacklist = $blacklist['is_blacklisted'] || ($summary['total_blacklist_loans'] ?? 0) > 0;
        if ($hasBlacklist) {
            $parameters[] = [
                'name' => 'Cek Master Blacklist',
                'actual' => $blacklist['is_blacklisted']
                    ? "{$blacklist['total_matches']} catatan di Master Blacklist"
                    : "{$summary['total_blacklist_loans']} kontrak berstatus BL",
                'standard' => 'Bersih (0 catatan)',
                'status' => 'FAIL',
                'score' => 0,
                'max_score' => 30,
                'note' => 'Terdaftar di Master Blacklist / pernah pelunasan diskon pokok (BL).',
            ];
            $hardRejectReasons[] = 'Teridentifikasi pada Master Blacklist / kontrak BL';
        } else {
            $score += 30;
            $parameters[] = [
                'name' => 'Cek Master Blacklist',
                'actual' => 'Bersih (0 catatan)',
                'standard' => 'Bersih (0 catatan)',
                'status' => 'PASS',
                'score' => 30,
                'max_score' => 30,
                'note' => 'Tidak ditemukan pada cr_blacklist maupun cr_blacklist_case.',
            ];
        }

        // 2. Parameter Kolektibilitas Terburuk SLIK (Bobot 25)
        $worstKol = (int) ($summary['worst_kol'] ?? 1);
        $maxDpd = (int) ($summary['max_dpd'] ?? 0);
        if ($worstKol >= 3) {
            $parameters[] = [
                'name' => 'Kolektibilitas Terburuk (SLIK)',
                'actual' => "Kol {$worstKol} (DPD {$maxDpd} hari)",
                'standard' => 'Kol 1 (Lancar)',
                'status' => 'FAIL',
                'score' => 0,
                'max_score' => 25,
                'note' => 'Keterlambatan melebihi 90 hari (Kurang Lancar / Diragukan / Macet).',
            ];
            $hardRejectReasons[] = "Kolektibilitas terburuk Kol {$worstKol} (DPD {$maxDpd} hari)";
        } elseif ($worstKol === 2) {
            $score += 10;
            $parameters[] = [
                'name' => 'Kolektibilitas Terburuk (SLIK)',
                'actual' => "Kol 2 - DPK (DPD {$maxDpd} hari)",
                'standard' => 'Kol 1 (Lancar)',
                'status' => 'WARN',
                'score' => 10,
                'max_score' => 25,
                'note' => 'Dalam Perhatian Khusus (tunggakan 1–90 hari).',
            ];
            $warningReasons[] = "Kolektibilitas Kol 2 (DPD {$maxDpd} hari)";
        } else {
            $score += 25;
            $parameters[] = [
                'name' => 'Kolektibilitas Terburuk (SLIK)',
                'actual' => 'Kol 1 - Lancar',
                'standard' => 'Kol 1 (Lancar)',
                'status' => 'PASS',
                'score' => 25,
                'max_score' => 25,
                'note' => 'Tidak ada keterlambatan pembayaran.',
            ];
        }

        // 3. Parameter Tunggakan Berjalan (Bobot 20)
        $arrears = (float) ($summary['total_arrears'] ?? 0);
        if ($arrears > 0 && $maxDpd > 30) {
            $parameters[] = [
                'name' => 'Tunggakan Berjalan',
                'actual' => 'Rp ' . number_format($arrears, 0, ',', '.'),
                'standard' => 'Rp 0',
                'status' => 'FAIL',
                'score' => 0,
                'max_score' => 20,
                'note' => 'Terdapat tunggakan aktif dengan DPD > 30 hari.',
            ];
            $hardRejectReasons[] = 'Masih memiliki tunggakan aktif > 30 hari';
        } elseif ($arrears > 0) {
            $score += 8;
            $parameters[] = [
                'name' => 'Tunggakan Berjalan',
                'actual' => 'Rp ' . number_format($arrears, 0, ',', '.'),
                'standard' => 'Rp 0',
                'status' => 'WARN',
                'score' => 8,
                'max_score' => 20,
                'note' => 'Terdapat tunggakan ringan (≤ 30 hari), perlu konfirmasi pelunasan.',
            ];
            $warningReasons[] = 'Terdapat tunggakan berjalan';
        } else {
            $score += 20;
            $parameters[] = [
                'name' => 'Tunggakan Berjalan',
                'actual' => 'Rp 0',
                'standard' => 'Rp 0',
                'status' => 'PASS',
                'score' => 20,
                'max_score' => 20,
                'note' => 'Bebas tunggakan aktif.',
            ];
        }

        // 4. Parameter Beban Fasilitas Aktif (Bobot 15)
        $activeCount = (int) ($summary['total_active'] ?? 0);
        if ($activeCount >= 3) {
            $score += 2;
            $parameters[] = [
                'name' => 'Beban Fasilitas Aktif',
                'actual' => "{$activeCount} fasilitas aktif",
                'standard' => '≤ 1 fasilitas aktif',
                'status' => 'WARN',
                'score' => 2,
                'max_score' => 15,
                'note' => 'Eksposur pinjaman aktif tinggi (≥ 3 kontrak bersamaan).',
            ];
            $warningReasons[] = "Memiliki {$activeCount} pinjaman aktif";
        } elseif ($activeCount === 2) {
            $score += 8;
            $parameters[] = [
                'name' => 'Beban Fasilitas Aktif',
                'actual' => '2 fasilitas aktif',
                'standard' => '≤ 1 fasilitas aktif',
                'status' => 'WARN',
                'score' => 8,
                'max_score' => 15,
                'note' => 'Memiliki 2 kontrak aktif, evaluasi kapasitas bayar.',
            ];
            $warningReasons[] = 'Memiliki 2 pinjaman aktif';
        } else {
            $score += 15;
            $parameters[] = [
                'name' => 'Beban Fasilitas Aktif',
                'actual' => "{$activeCount} fasilitas aktif",
                'standard' => '≤ 1 fasilitas aktif',
                'status' => 'PASS',
                'score' => 15,
                'max_score' => 15,
                'note' => 'Beban fasilitas aktif dalam batas aman.',
            ];
        }

        // 5. Parameter Track Record Pengajuan & Pelunasan (Bobot 10)
        $rejected = (int) ($summary['total_rejected'] ?? 0);
        $paid = (int) ($summary['total_paid'] ?? 0);
        $disbursed = (int) ($summary['total_disbursed'] ?? 0);
        if ($rejected > 0) {
            $score += 3;
            $parameters[] = [
                'name' => 'Riwayat Penolakan & Pelunasan',
                'actual' => "{$rejected} ditolak, {$paid} lunas",
                'standard' => '0 ditolak',
                'status' => 'WARN',
                'score' => 3,
                'max_score' => 10,
                'note' => 'Pernah memiliki riwayat pengajuan ditolak sebelumnya.',
            ];
            $warningReasons[] = "Pernah ditolak {$rejected}x";
        } elseif ($disbursed === 0) {
            $score += 7;
            $parameters[] = [
                'name' => 'Riwayat Penolakan & Pelunasan',
                'actual' => 'Nasabah Baru (0 pencairan)',
                'standard' => '0 ditolak',
                'status' => 'PASS',
                'score' => 7,
                'max_score' => 10,
                'note' => 'Belum ada riwayat pencairan sebelumnya (New CIF).',
            ];
        } else {
            $score += 10;
            $parameters[] = [
                'name' => 'Riwayat Penolakan & Pelunasan',
                'actual' => "{$paid} lunas, 0 ditolak",
                'standard' => '0 ditolak',
                'status' => 'PASS',
                'score' => 10,
                'max_score' => 10,
                'note' => 'Memiliki riwayat kredit bersih tanpa penolakan.',
            ];
        }

        if (!empty($hardRejectReasons) || $score < 50) {
            $decision = 'TIDAK LAYAK';
            $reason = !empty($hardRejectReasons)
                ? implode('; ', $hardRejectReasons) . '.'
                : "Skor kelayakan rendah ({$score}/100).";
        } elseif (!empty($warningReasons) || $score < 75) {
            $decision = 'DIPERTIMBANGKAN';
            $reason = !empty($warningReasons)
                ? 'Perlu review analis/komite: ' . implode('; ', $warningReasons) . '.'
                : "Skor kelayakan menengah ({$score}/100).";
        } else {
            $decision = 'LAYAK';
            $reason = 'Memenuhi seluruh parameter kelayakan: bebas blacklist, kolektibilitas lancar (Kol 1), dan bebas tunggakan.';
        }

        return [
            'decision' => $decision,
            'score' => $score,
            'max_score' => 100,
            'summary_reason' => $reason,
            'parameters' => $parameters,
        ];
    }

    private function queryApplicationsOnly(
        array $matchingOrderNumbers,
        string $currentOrderNumber,
        ?array $allowedBranches,
        string $filter,
        array $summary,
        array $blacklist,
        array $assessment,
        int $page,
        int $perPage
    ): array {
        if (empty($matchingOrderNumbers)) {
            return [
                'summary' => $summary,
                'blacklist' => $blacklist,
                'assessment' => $assessment,
                'items' => [],
                'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0],
            ];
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
            'credit_id' => null,
            'order_id' => $a->ID,
            'order_number' => $a->ORDER_NUMBER ?? '-',
            'loan_number' => '-',
            'submission_date' => $a->CREATE_DATE ?? $a->ENTRY_DATE,
            'disbursement_date' => null,
            'maturity_date' => null,
            'product_type' => $a->CREDIT_TYPE ?? '-',
            'loan_amount' => (float) ($a->SUBMISSION_VALUE ?? 0),
            'tenor' => $a->INSTALLMENT_COUNT ?? 0,
            'installment' => (float) ($a->INSTALLMENT ?? 0),
            'outstanding' => 0.0,
            'arrears' => 0.0,
            'dpd_days' => 0,
            'kol_code' => 1,
            'collectibility_status' => '-',
            'loan_status' => strtoupper((string) ($a->approval->application_result ?? $a->cr_oder->ORDER_STATUS ?? strtoupper($filter))),
            'status_code' => strtoupper($filter),
            'branch_name' => $a->cr_survey->branch->NAME ?? '-',
            'is_current_order' => $a->ORDER_NUMBER === $currentOrderNumber,
        ])->values()->all();

        return [
            'summary' => $summary,
            'blacklist' => $blacklist,
            'assessment' => $assessment,
            'items' => $rows,
            'pagination' => [
                'current_page' => $apps->currentPage(),
                'last_page' => $apps->lastPage(),
                'per_page' => $apps->perPage(),
                'total' => $apps->total(),
            ],
        ];
    }

    private function getSummary(string $scopeKey, string $nikHash, array $custCodes, array $matchingOrderNumbers, ?array $allowedBranches, array $dpdMap): array
    {
        return Cache::remember("monitoring:slik_summary:v2:{$scopeKey}:{$nikHash}", 240, function () use ($custCodes, $matchingOrderNumbers, $allowedBranches, $dpdMap) {
            $creditRows = M_Credit::query()
                ->select(['LOAN_NUMBER', 'STATUS_REC', 'PCPL_ORI', 'PAID_PRINCIPAL', 'DUE_PRINCIPAL', 'DUE_INTEREST', 'DUE_PENALTY', 'ENTRY_DATE'])
                ->where(function ($q) use ($custCodes, $matchingOrderNumbers) {
                    if (!empty($custCodes)) {
                        $q->orWhereIn('CUST_CODE', $custCodes);
                    }
                    if (!empty($matchingOrderNumbers)) {
                        $q->orWhereIn('ORDER_NUMBER', $matchingOrderNumbers);
                    }
                })
                ->when($allowedBranches !== null, fn ($q) => $q->whereIn('BRANCH', $allowedBranches))
                ->get();

            $worstKol = 1;
            $maxDpd = 0;
            $totalDisbursed = 0;
            $totalActive = 0;
            $totalPaid = 0;
            $totalBlacklistLoans = 0;
            $totalDisbursedAmount = 0.0;
            $totalOutstanding = 0.0;
            $totalArrears = 0.0;
            $lastLoanDate = null;

            foreach ($creditRows as $c) {
                $totalDisbursed++;
                $rec = strtoupper((string) $c->STATUS_REC);
                $pcpl = (float) ($c->PCPL_ORI ?? 0);
                $paid = (float) ($c->PAID_PRINCIPAL ?? 0);
                $arr = (float) ($c->DUE_PRINCIPAL ?? 0) + (float) ($c->DUE_INTEREST ?? 0) + (float) ($c->DUE_PENALTY ?? 0);

                $totalDisbursedAmount += $pcpl;

                if ($rec === 'AC') {
                    $totalActive++;
                    $totalOutstanding += max(0, $pcpl - $paid);
                    $totalArrears += $arr;
                    $dpd = (int) ($dpdMap[$c->LOAN_NUMBER] ?? 0);
                    $maxDpd = max($maxDpd, $dpd);
                    [$kolCode] = $this->resolveKol($rec, $dpd, $arr);
                    $worstKol = max($worstKol, $kolCode);
                } elseif (in_array($rec, ['CL', 'BL', 'PT', 'LN'], true)) {
                    $totalPaid++;
                    if ($rec === 'BL') {
                        $totalBlacklistLoans++;
                        $worstKol = max($worstKol, 5);
                    }
                }

                if ($c->ENTRY_DATE && (!$lastLoanDate || $c->ENTRY_DATE > $lastLoanDate)) {
                    $lastLoanDate = $c->ENTRY_DATE;
                }
            }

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

            [, $worstKolLabel] = $this->resolveKol($totalBlacklistLoans > 0 ? 'BL' : 'AC', $maxDpd, $totalArrears);
            if ($totalDisbursed === 0) {
                $worstKolLabel = 'Kol 1 - Belum Ada Fasilitas';
            }

            return [
                'total_submissions' => count($matchingOrderNumbers),
                'total_disbursed' => $totalDisbursed,
                'total_active' => $totalActive,
                'total_paid' => $totalPaid,
                'total_blacklist_loans' => $totalBlacklistLoans,
                'total_rejected' => $rejectedCount,
                'total_disbursed_amount' => $totalDisbursedAmount,
                'total_outstanding' => $totalOutstanding,
                'total_arrears' => $totalArrears,
                'worst_kol' => $worstKol,
                'worst_kol_label' => $worstKolLabel,
                'max_dpd' => $maxDpd,
                'last_loan_date' => $lastLoanDate,
            ];
        });
    }

    private function emptyPayload(int $page, int $perPage): array
    {
        $summary = [
            'total_submissions' => 0,
            'total_disbursed' => 0,
            'total_active' => 0,
            'total_paid' => 0,
            'total_blacklist_loans' => 0,
            'total_rejected' => 0,
            'total_disbursed_amount' => 0.0,
            'total_outstanding' => 0.0,
            'total_arrears' => 0.0,
            'worst_kol' => 1,
            'worst_kol_label' => 'Kol 1 - Belum Ada Fasilitas',
            'max_dpd' => 0,
            'last_loan_date' => null,
        ];
        $blacklist = ['is_blacklisted' => false, 'total_matches' => 0, 'matches' => []];

        return [
            'summary' => $summary,
            'blacklist' => $blacklist,
            'assessment' => $this->evaluateEligibility($summary, $blacklist),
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
