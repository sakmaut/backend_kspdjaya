<?php

namespace App\Http\WEB;

use App\Enums\CreditStatus;
use App\Http\Controllers\Controller;
use App\Models\M_Arrears;
use App\Models\M_CrCollateral;
use App\Models\M_CrCollateralDocument;
use App\Models\M_Credit;
use App\Models\M_CrSurveyDocument;
use App\Models\M_Customer;
use App\Models\M_CustomerDocument;
use App\Models\M_Kwitansi;
use App\Models\M_Payment;
use App\Models\M_PaymentAttachment;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CreditWebController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('q', ''));
        $hasStatusParam = $request->has('status');
        $status = $hasStatusParam
            ? trim((string) $request->input('status', ''))
            : ($search === '' ? CreditStatus::STATUS_ACTIVE : 'all');
        $creditType = trim((string) $request->input('type', ''));

        $query = M_Credit::query()
            ->select([
                'ID',
                'LOAN_NUMBER',
                'ORDER_NUMBER',
                'CUST_CODE',
                'BRANCH',
                'CREDIT_TYPE',
                'PERIOD',
                'INSTALLMENT_COUNT',
                'PCPL_ORI',
                'INTRST_ORI',
                'INSTALLMENT',
                'STATUS',
                'STATUS_REC',
                'ENTRY_DATE',
                'END_DATE',
                'CREATED_AT',
            ])
            ->with([
                'customer:CUST_CODE,NAME',
                'branch:ID,NAME',
            ])
            ->when($search !== '', fn($q) => $q->where('LOAN_NUMBER', $search))
            ->when($status !== '' && strtolower($status) !== 'all', fn($q) => $q->where('STATUS', $status))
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

        $stats = Cache::remember('web:credits:stats:v1', 60, function () {
            $row = DB::table('credit')
                ->selectRaw('COUNT(*) as total, SUM(CASE WHEN STATUS = ? THEN 1 ELSE 0 END) as active', [CreditStatus::STATUS_ACTIVE])
                ->first();

            $total = (int) ($row->total ?? 0);
            $active = (int) ($row->active ?? 0);

            return [
                'total' => $total,
                'active' => $active,
                'inactive' => max(0, $total - $active),
            ];
        });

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
            'branch:ID,NAME,CODE_NUMBER',
            'cr_application:ID,ORDER_NUMBER,CR_SURVEY_ID',
            'schedules' => fn ($q) => $q->orderBy('INSTALLMENT_COUNT'),
        ])->findOrFail($id);

        $customer = !empty($credit->CUST_CODE)
            ? M_Customer::where('CUST_CODE', $credit->CUST_CODE)->first()
            : null;

        $collaterals = M_CrCollateral::where('CR_CREDIT_ID', $credit->ID)
            ->whereNull('DELETED_AT')
            ->get();

        $arrears = M_Arrears::where('LOAN_NUMBER', $credit->LOAN_NUMBER)
            ->orderBy('START_DATE')
            ->get();

        $kwitansi = M_Kwitansi::with('attachment:payment_id,file_attach')
            ->where('LOAN_NUMBER', $credit->LOAN_NUMBER)
            ->orderByDesc('TGL_TRANSAKSI')
            ->orderByDesc('CREATED_AT')
            ->get();

        $payments = M_Payment::with('details')
            ->where('LOAN_NUM', $credit->LOAN_NUMBER)
            ->orderByDesc('ENTRY_DATE')
            ->orderByDesc('START_DATE')
            ->get();

        $documents = $this->collectCreditDocuments($credit, $customer, $collaterals, $kwitansi);

        $kwitansiRows = $kwitansi->map(function ($item) {
            $attrs = $item->getAttributes();
            $attrs['attachment_url'] = $this->normalizeDocUrl($item->attachment->file_attach ?? null);
            return $attrs;
        })->values()->all();

        return Inertia::render('Credits/Show', [
            'credit' => $credit->getAttributes(),
            'customer' => $customer?->getAttributes(),
            'branch' => $credit->branch?->toArray(),
            'collaterals' => $collaterals->map(fn ($c) => $c->getAttributes())->values()->all(),
            'documents' => $documents,
            'schedules' => $credit->schedules->toArray(),
            'arrears' => $arrears->toArray(),
            'kwitansi' => $kwitansiRows,
            'payments' => $payments->toArray(),
        ]);
    }

    protected function collectCreditDocuments(
        M_Credit $credit,
        ?M_Customer $customer,
        $collaterals,
        $kwitansi
    ): array {
        $docs = [];

        if ($customer) {
            $custDocs = M_CustomerDocument::where('CUSTOMER_ID', $customer->ID)->get();
            foreach ($custDocs as $d) {
                $docs[] = [
                    'id' => $d->ID,
                    'category' => 'Customer',
                    'type' => strtoupper((string) ($d->TYPE ?? 'DOKUMEN')),
                    'url' => $this->normalizeDocUrl($d->PATH),
                    'created_at' => $d->TIMESTAMP ?? null,
                ];
            }
        }

        $collateralIds = $collaterals->pluck('ID')->filter()->values()->all();
        if (!empty($collateralIds)) {
            $colDocs = M_CrCollateralDocument::whereIn('COLLATERAL_ID', $collateralIds)->get();
            foreach ($colDocs as $d) {
                $docs[] = [
                    'id' => $d->ID,
                    'category' => 'Jaminan',
                    'type' => strtoupper((string) ($d->TYPE ?? 'JAMINAN')),
                    'url' => $this->normalizeDocUrl($d->PATH),
                    'created_at' => null,
                ];
            }
        }

        $surveyId = $credit->cr_application->CR_SURVEY_ID ?? null;
        if (!empty($surveyId)) {
            $surveyDocs = M_CrSurveyDocument::where('CR_SURVEY_ID', $surveyId)
                ->orderByDesc('CREATED_AT')
                ->get();
            foreach ($surveyDocs as $d) {
                $typeUpper = strtoupper((string) ($d->TYPE ?? 'SURVEY'));
                $category = $this->classifySurveyDocCategory($typeUpper);

                $docs[] = [
                    'id' => $d->ID,
                    'category' => $category,
                    'type' => $typeUpper,
                    'url' => $this->normalizeDocUrl($d->PATH),
                    'created_at' => $d->CREATED_AT ?? null,
                ];
            }
        }

        $paymentIds = $kwitansi->pluck('PAYMENT_ID')->filter()->unique()->values()->all();
        if (!empty($paymentIds)) {
            $payDocs = M_PaymentAttachment::whereIn('payment_id', $paymentIds)->get();
            foreach ($payDocs as $d) {
                $docs[] = [
                    'id' => $d->id,
                    'category' => 'Pembayaran',
                    'type' => 'BUKTI BAYAR',
                    'url' => $this->normalizeDocUrl($d->file_attach),
                    'created_at' => $d->create_date ?? null,
                ];
            }
        }

        return array_values(array_filter($docs, fn ($d) => !empty($d['url'])));
    }

    protected function classifySurveyDocCategory(string $typeUpper): string
    {
        foreach (['KTP', 'KK', 'NASABAH', 'DEBITUR', 'CUSTOMER', 'SELFIE', 'PASANGAN', 'PENJAMIN'] as $kw) {
            if (str_contains($typeUpper, $kw)) {
                return 'Customer';
            }
        }

        foreach (['JAMINAN', 'DEPAN', 'BELAKANG', 'KANAN', 'KIRI', 'STNK', 'BPKB', 'MESIN', 'RANGKA', 'UNIT', 'KENDARAAN', 'NO_POL', 'NOPOL'] as $kw) {
            if (str_contains($typeUpper, $kw)) {
                return 'Jaminan';
            }
        }

        return 'Survey';
    }

    protected function normalizeDocUrl(?string $path): ?string
    {
        $trimmed = trim((string) ($path ?? ''));
        if ($trimmed === '') {
            return null;
        }
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }
        if (str_starts_with($trimmed, '/')) {
            return url($trimmed);
        }
        if (str_starts_with($trimmed, 'storage/')) {
            return url('/' . $trimmed);
        }

        return url('/storage/' . $trimmed);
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
