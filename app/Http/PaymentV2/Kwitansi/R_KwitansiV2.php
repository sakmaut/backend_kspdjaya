<?php

namespace App\Http\PaymentV2\Kwitansi;

use App\Models\M_Kwitansi;
use Carbon\Carbon;
use Illuminate\Http\Request;

class R_KwitansiV2
{
    public function getPaymentList(Request $request)
    {
        $user = $request->user();
        $isHO = strtoupper((string) ($user->position ?? '')) === 'HO';

        $dari = $this->cleanParam($request->query('dari'));
        $sampai = $this->cleanParam($request->query('sampai'));
        $notrx = $this->cleanParam($request->query('notrx'));
        $nama = $this->cleanParam($request->query('nama'));
        $noKontrak = $this->cleanParam($request->query('no_kontrak'));
        $cabang = $this->cleanParam($request->query('cabang'));
        $paymentType = $this->mapPaymentType($this->cleanParam($request->query('tipe')));

        $query = M_Kwitansi::with([
            'branch:ID,NAME',
            'users:id,fullname,username,position',
            'attachment:payment_id,file_attach',
            'print_log:ID,COUNT',
            'kwitansi_structur_detail',
            'kwitansi_pelunasan_detail',
        ])->orderByRaw("CAST(SUBSTRING_INDEX(NO_TRANSAKSI, '-', -1) AS UNSIGNED) DESC");

        if ($paymentType !== null) {
            $query->where('PAYMENT_TYPE', $paymentType);
        }

        // Branch scoping: HO sees all branches (unless filtered); non-HO sees only own branch
        if ($isHO) {
            if ($cabang !== null) {
                $query->where('BRANCH_CODE', $cabang);
            }
        } else {
            $query->where('BRANCH_CODE', $user->branch_id);
        }

        // Date filter: default to today if `dari` is null/empty
        if ($dari !== null && $sampai !== null) {
            $query->whereDate('CREATED_AT', '>=', Carbon::parse($dari)->toDateString())
                ->whereDate('CREATED_AT', '<=', Carbon::parse($sampai)->toDateString());
        } elseif ($dari !== null) {
            $query->whereDate('CREATED_AT', Carbon::parse($dari)->toDateString());
        } else {
            $query->whereDate('CREATED_AT', Carbon::today('Asia/Jakarta')->toDateString());
        }

        if ($notrx !== null) {
            $query->where('NO_TRANSAKSI', 'like', "%{$notrx}%");
        }
        if ($noKontrak !== null) {
            $query->where('LOAN_NUMBER', 'like', "%{$noKontrak}%");
        }
        if ($nama !== null) {
            $query->where('NAMA', 'like', "%{$nama}%");
        }

        return Rs_KwitansiV2::collection($query->get());
    }

    public function getPendingPaymentList(Request $request)
    {
        $user = $request->user();
        $isHO = strtoupper((string) ($user->position ?? '')) === 'HO';

        if (!$isHO) {
            return Rs_KwitansiPendingPayment::collection(collect());
        }

        $today = Carbon::today('Asia/Jakarta');
        $startDate = $today->copy()->subDays(6);

        $query = M_Kwitansi::with([
            'branch:ID,NAME',
            'users:id,fullname,username,position',
            'attachment:payment_id,file_attach',
        ])
            ->whereIn('STTS_PAYMENT', ['PENDING', 'WAITING CANCEL'])
            ->whereDate('CREATED_AT', '>=', $startDate->toDateString())
            ->whereDate('CREATED_AT', '<=', $today->toDateString())
            ->orderByRaw(
                "CAST(SUBSTRING_INDEX(NO_TRANSAKSI, '-', -1) AS UNSIGNED) DESC"
            );

        return Rs_KwitansiPendingPayment::collection($query->get());
    }

    protected function cleanParam(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '' || in_array(strtolower($trimmed), ['null', 'undefined', 'semua cabang'], true)) {
            return null;
        }

        return $trimmed;
    }

    protected function mapPaymentType(?string $tipe): ?string
    {
        return match ($tipe) {
            'pelunasan' => 'pelunasan',
            'pelunasan_pokok_sebagian', 'pokok_sebagian' => 'pokok_sebagian',
            'pembayaran', 'angsuran' => 'angsuran',
            default => null,
        };
    }

    public function getCancelList(Request $request)
    {
        $status = $request->query('status');
        $statuses = !empty($status) ? [$status] : ['WAITING CANCEL'];

        $query = M_Kwitansi::with('users')
            ->whereIn('STTS_PAYMENT', $statuses)
            ->orderBy('CREATED_AT', 'desc');

        if (!empty($request->query('notrx'))) {
            $query->where('NO_TRANSAKSI', 'like', '%' . $request->query('notrx') . '%');
        }
        if (!empty($request->query('no_kontrak'))) {
            $query->where('LOAN_NUMBER', 'like', '%' . $request->query('no_kontrak') . '%');
        }
        if (!empty($request->query('nama'))) {
            $query->where('NAMA', 'like', '%' . $request->query('nama') . '%');
        }

        $limit = (int) ($request->query('limit', 50));

        return Rs_KwitansiV2::collection($query->limit($limit)->get());
    }

    public function findByInvoice(string $noInvoice, bool $lockForUpdate = false): ?M_Kwitansi
    {
        $query = M_Kwitansi::where('NO_TRANSAKSI', $noInvoice);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }
        return $query->first();
    }
}
