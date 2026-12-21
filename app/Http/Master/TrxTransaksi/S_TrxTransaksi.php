<?php

namespace App\Http\Master\TrxTransaksi;

use App\Http\Master\TrxSaldo\R_TrxSaldo;
use App\Http\Master\TrxSaldo\Rs_TrxSaldo;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class S_TrxTransaksi
{
    public function __construct(
        protected R_TrxTransaksi $repository,
        protected R_TrxSaldo $saldoRepository
    ) {}

    public function getAll(array $filter = [])
    {
        $branchId = $filter['BranchId'] ?? null;
        $saldo    = $branchId ? $this->saldoRepository->findByBranchId($branchId) : null;

        return [
            'Saldo'     => $saldo ? new Rs_TrxSaldo($saldo) : null,
            'Transaksi' => Rs_TrxTransaksi::collection($this->repository->getAll($filter)),
        ];
    }

    public function findById(string $id)
    {
        $trx = $this->repository->findById($id);

        if (!$trx) {
            throw new \Exception('Data transaksi tidak ditemukan', 404);
        }

        return $trx;
    }

    public function create($request)
    {
        $data = $request->validated();
        $user = $request->user();

        if (!$user || !$user->branch_id) {
            throw ValidationException::withMessages([
                'BranchId' => 'User tidak memiliki cabang.',
            ]);
        }

        $userId     = $user->id;
        $branchId   = $user->branch?->ID ?? $user->branch_id;
        $branchName =  $user->branch?->NAME?? null;

        return DB::transaction(function () use ($data, $userId, $branchId, $branchName) {
            $now   = Carbon::now('Asia/Jakarta');
            $value = (string) $data['Value'];
            $type  = $data['Type'];

            $saldo = $this->saldoRepository->findByBranchId($branchId, true);

            if (!$saldo) {
                $saldo = $this->saldoRepository->create([
                    'branch_id'   => $branchId,
                    'branch_name' => $branchName,
                    'balance'     => 0,
                    'updated_by'  => $userId,
                    'updated_at'  => $now,
                ]);
            }

            $current = (string) $saldo->balance;

            $newBalance = $type === 'IN'
                ? bcadd($current, $value, 2)
                : bcsub($current, $value, 2);

            $saldo = $this->saldoRepository->update($saldo, [
                'balance'     => $newBalance,
                'branch_name' => $branchName ?? $saldo->branch_name,
                'updated_by'  => $userId,
                'updated_at'  => $now,
            ]);

            $trx = $this->repository->store([
                'branch_id'    => $branchId,
                'branch_name'  => $branchName,
                'no_transaksi' => $this->generateNo($now),
                'type'         => $type,
                'value'        => $value,
                'descr'        => $data['Descr'] ?? null,
                'created_by'   => $userId,
                'created_at'   => $now,
            ]);

            return [
                'Saldo'     => new Rs_TrxSaldo($saldo),
                'Transaksi' => new Rs_TrxTransaksi($trx),
            ];
        });
    }

    private function generateNo(Carbon $now): string
    {
        return 'TRX-' . $now->format('Ymd') . '-' . strtoupper(Str::random(4));
    }
}
