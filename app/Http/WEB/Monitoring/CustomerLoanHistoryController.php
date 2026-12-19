<?php

namespace App\Http\WEB\Monitoring;

use App\Http\Controllers\Controller;
use App\Models\M_CrApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerLoanHistoryController extends Controller
{
    public function __construct(
        private readonly CustomerLoanHistoryService $service,
        private readonly OrderMonitoringPolicy $policy
    ) {
    }

    public function index(Request $request, string $order): JsonResponse
    {
        $app = M_CrApplication::query()
            ->select(['ID', 'ORDER_NUMBER', 'BRANCH', 'CR_SURVEY_ID', 'CUST_CODE'])
            ->with([
                'cr_personal:ID,APPLICATION_ID,ID_NUMBER,KK',
                'cr_survey:id,ktp,kk',
                'credit:ID,ORDER_NUMBER,CUST_CODE',
                'credit.customer:ID,CUST_CODE,ID_NUMBER,KK_NUMBER',
            ])
            ->where('ID', $order)
            ->orWhere('ORDER_NUMBER', $order)
            ->first();

        abort_if(!$app, 404, 'Order tidak ditemukan.');
        abort_unless($this->policy->view($request, $app->BRANCH), 403);

        $validated = $request->validate([
            'status' => ['nullable', 'in:all,active,paid,overdue,rejected,cancelled'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
        ]);

        // Extract NIK & KK strictly on the server from the authorized order
        $nik = $app->cr_personal?->ID_NUMBER
            ?? $app->cr_survey?->ktp
            ?? $app->credit?->customer?->ID_NUMBER
            ?? null;

        $kk = $app->cr_personal?->KK
            ?? $app->cr_survey?->kk
            ?? $app->credit?->customer?->KK_NUMBER
            ?? null;

        $result = $this->service->getHistoryByNik(
            $nik,
            (string) ($app->ORDER_NUMBER ?? ''),
            $this->policy->cacheScopeKey($request),
            $this->policy->allowedBranchIds($request),
            (string) ($validated['status'] ?? 'all'),
            (int) ($validated['page'] ?? 1),
            (int) ($validated['per_page'] ?? 10),
            $kk
        );

        return response()->json($result);
    }
}
