<?php

namespace App\Http\WEB;

use App\Enums\CreditStatus;
use App\Http\Controllers\Controller;
use App\Models\M_Branch;
use App\Models\M_Credit;
use App\Models\M_Customer;
use App\Models\M_Kwitansi;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardWebController extends Controller
{
    private const CACHE_KEY = 'web_dashboard_summary_v1';
    private const CACHE_MINUTES = 10;

    public function index(Request $request): Response
    {
        if ($request->boolean('refresh')) {
            Cache::forget(self::CACHE_KEY);
        }

        $data = Cache::remember(self::CACHE_KEY, now()->addMinutes(self::CACHE_MINUTES), function () {
            return $this->buildDashboardData();
        });

        return Inertia::render('Dashboard/Index', $data);
    }

    protected function buildDashboardData(): array
    {
        $now = Carbon::now('Asia/Jakarta');
        $monthStart = $now->copy()->startOfMonth()->format('Y-m-d 00:00:00');
        $monthEnd = $now->copy()->endOfMonth()->format('Y-m-d 23:59:59');
        $sevenDaysAgo = $now->copy()->subDays(6)->format('Y-m-d 00:00:00');

        $totalCustomers = (int) M_Customer::count();

        $creditStats = M_Credit::selectRaw("
            COUNT(*) AS total_credits,
            SUM(CASE WHEN STATUS = ? THEN 1 ELSE 0 END) AS active_credits,
            SUM(CASE WHEN STATUS = ? THEN COALESCE(PCPL_ORI, 0) ELSE 0 END) AS active_plafond,
            SUM(CASE WHEN STATUS = ? THEN COALESCE(PAID_PRINCIPAL, 0) ELSE 0 END) AS active_paid_principal
        ", [
            CreditStatus::STATUS_ACTIVE,
            CreditStatus::STATUS_ACTIVE,
            CreditStatus::STATUS_ACTIVE,
        ])->first();

        $monthlyPayments = M_Kwitansi::where('STTS_PAYMENT', 'PAID')
            ->whereBetween('CREATED_AT', [$monthStart, $monthEnd])
            ->selectRaw('COUNT(*) AS total_trx, COALESCE(SUM(COALESCE(TOTAL_BAYAR, 0)), 0) AS total_amount')
            ->first();

        $pendingApprovals = (int) M_Kwitansi::whereIn('STTS_PAYMENT', ['PENDING', 'WAITING CANCEL'])->count();

        // 7-day daily payment trend
        $dailyRaw = M_Kwitansi::where('STTS_PAYMENT', 'PAID')
            ->where('CREATED_AT', '>=', $sevenDaysAgo)
            ->selectRaw('DATE(CREATED_AT) AS pay_date, COUNT(*) AS trx_count, COALESCE(SUM(COALESCE(TOTAL_BAYAR, 0)), 0) AS total_amount')
            ->groupBy(DB::raw('DATE(CREATED_AT)'))
            ->get()
            ->keyBy('pay_date');

        $dailyTrend = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $now->copy()->subDays($i);
            $key = $d->format('Y-m-d');
            $row = $dailyRaw->get($key);
            $dailyTrend[] = [
                'date' => $d->format('d M'),
                'count' => (int) ($row->trx_count ?? 0),
                'amount' => (float) ($row->total_amount ?? 0),
            ];
        }

        // Active credit breakdown by type
        $typeBreakdown = M_Credit::where('STATUS', CreditStatus::STATUS_ACTIVE)
            ->selectRaw('COALESCE(CREDIT_TYPE, "lainnya") AS credit_type, COUNT(*) AS total_count, COALESCE(SUM(PCPL_ORI), 0) AS total_plafond')
            ->groupBy('CREDIT_TYPE')
            ->orderByDesc('total_count')
            ->get()
            ->map(fn ($r) => [
                'type' => (string) $r->credit_type,
                'count' => (int) $r->total_count,
                'plafond' => (float) $r->total_plafond,
            ])
            ->values()
            ->all();

        // Top 5 branches by active credit count
        $branches = M_Branch::pluck('NAME', 'ID')->all();
        $topBranches = M_Credit::where('STATUS', CreditStatus::STATUS_ACTIVE)
            ->selectRaw('BRANCH, COUNT(*) AS total_count, COALESCE(SUM(PCPL_ORI), 0) AS total_plafond')
            ->groupBy('BRANCH')
            ->orderByDesc('total_count')
            ->limit(5)
            ->get()
            ->map(fn ($r) => [
                'branch_name' => $branches[$r->BRANCH] ?? ($r->BRANCH ?: '-'),
                'count' => (int) $r->total_count,
                'plafond' => (float) $r->total_plafond,
            ])
            ->values()
            ->all();

        $recentKwitansi = M_Kwitansi::select([
            'ID',
            'NO_TRANSAKSI',
            'LOAN_NUMBER',
            'NAMA',
            'PAYMENT_TYPE',
            'METODE_PEMBAYARAN',
            'TOTAL_BAYAR',
            'STTS_PAYMENT',
            'CREATED_AT',
        ])
            ->orderByDesc('CREATED_AT')
            ->limit(6)
            ->get()
            ->toArray();

        return [
            'kpis' => [
                'total_customers' => $totalCustomers,
                'total_credits' => (int) ($creditStats->total_credits ?? 0),
                'active_credits' => (int) ($creditStats->active_credits ?? 0),
                'active_plafond' => (float) ($creditStats->active_plafond ?? 0),
                'active_paid_principal' => (float) ($creditStats->active_paid_principal ?? 0),
                'monthly_payment_count' => (int) ($monthlyPayments->total_trx ?? 0),
                'monthly_payment_amount' => (float) ($monthlyPayments->total_amount ?? 0),
                'pending_approvals' => $pendingApprovals,
            ],
            'dailyTrend' => $dailyTrend,
            'typeBreakdown' => $typeBreakdown,
            'topBranches' => $topBranches,
            'recentKwitansi' => $recentKwitansi,
            'cachedAt' => $now->format('d M Y H:i:s'),
        ];
    }
}
