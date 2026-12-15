<?php

namespace App\Http\WEB;

use App\Enums\CreditStatus;
use App\Http\Controllers\Controller;
use App\Models\M_Arrears;
use App\Models\M_Credit;
use App\Models\M_Kwitansi;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CreditWebController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('q', ''));
        $status = trim((string) $request->input('status', ''));
        $creditType = trim((string) $request->input('type', ''));

        $query = M_Credit::query()
            ->with([
                'customer:CUST_CODE,NAME',
                'branch:ID,NAME',
            ])
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('LOAN_NUMBER', 'LIKE', "%{$search}%")
                        ->orWhere('ORDER_NUMBER', 'LIKE', "%{$search}%")
                        ->orWhere('CUST_CODE', 'LIKE', "%{$search}%")
                        ->orWhereHas('customer', function ($custQuery) use ($search) {
                            $custQuery->where('NAME', 'LIKE', "%{$search}%");
                        });
                });
            }, function ($q) {
                // Jika tidak ada pencarian dan tidak ada filter status manual, secara default tampilkan yang Active saja ('A')
                $q->where('STATUS', CreditStatus::STATUS_ACTIVE);
            })
            ->when($status !== '', fn($q) => $q->where('STATUS', $status))
            ->when($creditType !== '', fn($q) => $q->where('CREDIT_TYPE', $creditType))
            ->orderByDesc('CREATED_AT');

        $credits = $query->paginate(10)->withQueryString()->through(fn ($item) => [
            'id' => $item->ID,
            'loan_number' => $item->LOAN_NUMBER,
            'order_number' => $item->ORDER_NUMBER,
            'cust_code' => $item->CUST_CODE,
            'customer_name' => $item->customer->NAME ?? '-',
            'branch_name' => $item->branch->NAME ?? '-',
            'credit_type' => $item->CREDIT_TYPE,
            'period' => $item->PERIOD,
            'installment_count' => $item->INSTALLMENT_COUNT,
            'principal' => (float) ($item->PCPL_ORI ?? 0),
            'interest' => (float) ($item->INTRST_ORI ?? 0),
            'installment' => (float) ($item->INSTALLMENT ?? 0),
            'status' => $item->STATUS,
            'status_rec' => $item->STATUS_REC,
            'entry_date' => $item->ENTRY_DATE,
            'end_date' => $item->END_DATE,
            'created_at' => $item->CREATED_AT,
        ]);

        $stats = [
            'total' => M_Credit::count(),
            'active' => M_Credit::where('STATUS', CreditStatus::STATUS_ACTIVE)->count(),
            'inactive' => M_Credit::where('STATUS', '!=', CreditStatus::STATUS_ACTIVE)->count(),
        ];

        return Inertia::render('Credits/Index', [
            'credits' => $credits,
            'stats' => $stats,
            'filters' => [
                'q' => $search,
                'status' => $status,
                'type' => $creditType,
            ],
        ]);
    }

    public function show(string $id): Response
    {
        $credit = M_Credit::with([
            'customer:CUST_CODE,NAME,PHONE_PERSONAL,ADDRESS',
            'branch:ID,NAME,CODE_NUMBER',
            'schedules' => fn ($q) => $q->orderBy('INSTALLMENT_COUNT'),
        ])->findOrFail($id);

        $arrears = M_Arrears::where('LOAN_NUMBER', $credit->LOAN_NUMBER)
            ->orderBy('START_DATE')
            ->get();

        $kwitansi = M_Kwitansi::where('LOAN_NUMBER', $credit->LOAN_NUMBER)
            ->orderByDesc('TGL_TRANSAKSI')
            ->orderByDesc('CREATED_AT')
            ->get();

        return Inertia::render('Credits/Show', [
            'credit' => $credit->getAttributes(),
            'customer' => $credit->customer?->toArray(),
            'branch' => $credit->branch?->toArray(),
            'schedules' => $credit->schedules->toArray(),
            'arrears' => $arrears->toArray(),
            'kwitansi' => $kwitansi->toArray(),
        ]);
    }

    public function activate(Request $request, string $id): RedirectResponse
    {
        $credit = M_Credit::findOrFail($id);

        $credit->update([
            'STATUS' => CreditStatus::STATUS_ACTIVE,
            'STATUS_REC' => CreditStatus::REC_ACTIVE ?? 'AC',
            'MOD_DATE' => Carbon::now('Asia/Jakarta'),
            'MOD_USER' => (string) $request->session()->get('web_auth_user', 'WEB_ADMIN'),
        ]);

        return back()->with('success', "Credit {$credit->LOAN_NUMBER} berhasil diaktifkan kembali.");
    }

    public function deactivate(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate([
            'status_rec' => [
                'required',
                'string',
                Rule::in([
                    CreditStatus::REC_CLOSED,
                    CreditStatus::REC_BLACKLIST,
                    CreditStatus::REC_PAID_OFF,
                ]),
            ],
        ]);

        $credit = M_Credit::findOrFail($id);

        $credit->update([
            'STATUS_REC' => $validated['status_rec'],
            'STATUS' => CreditStatus::STATUS_DONE,
            'MOD_DATE' => Carbon::now('Asia/Jakarta'),
            'MOD_USER' => (string) $request->session()->get('web_auth_user', 'WEB_ADMIN'),
        ]);

        return back()->with('success', "Credit {$credit->LOAN_NUMBER} berhasil dinonaktifkan menjadi {$validated['status_rec']}.");
    }
}
