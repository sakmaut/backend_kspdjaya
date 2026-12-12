<?php

namespace App\Http\PaymentV2\Kwitansi;

use App\Http\Resources\R_Kwitansi;
use App\Models\M_Kwitansi;
use Illuminate\Http\Request;

class R_KwitansiV2
{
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

        return R_Kwitansi::collection($query->limit($limit)->get());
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
