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

        if ($branchId) {
            $saldo = $this->saldoRepository->findByBranchId($branchId);
            $saldo = $saldo ? new Rs_TrxSaldo($saldo) : null;
        } else {
            $saldo = ['Balance' => $this->saldoRepository->sumBalance()];
        }

        return [
            'Saldo'     => $saldo,
            'Transaksi' => Rs_TrxTransaksi::collection($this->repository->getAll($filter)),
        ];
    }

    public function getAllBranch(array $filter = [])
    {
        $transaksi = $this->repository->getAll($filter);

        $saldo = $transaksi
            ->unique('branch_id')
            ->map(fn($t) => [
                'BranchName' => $t->branch_name,
                'Balance'    => (float) ($t->saldo?->balance ?? 0),
                'CreatedBy'  => strtoupper($t->user?->fullname ?? $t->created_by),
                'UpdatedAt'  => $t->saldo?->updated_at,
            ])
            ->values();

        $rows = $transaksi
            ->groupBy(fn($t) => $t->no_kontrak
                ? "{$t->no_kontrak}|{$t->type}|{$t->created_at}"
                : $t->id)
            ->values();

        return [
            'Saldo'     => $saldo,
            'Transaksi' => Rs_TrxTransaksiBranch::collection($rows),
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

        return $this->post(
            (string) ($user->branch?->ID ?? $user->branch_id),
            $user->branch?->NAME ?? null,
            $data['Type'],
            $data['Value'],
            $data['Descr'] ?? null,
            $user->id,
            [
                'no_kontrak'    => $data['NoKontrak'] ?? null,
                'nama_customer' => $data['NamaCustomer'] ?? null,
                'tipe_angsuran' => $data['TipeAngsuran'] ?? null,
                'ket_dana'      => $data['KetDana'] ?? null,
            ]
        );
    }

    public function post(
        string $branchId,
        ?string $branchName,
        string $type,
        string|float|int $value,
        ?string $descr,
        string|int $userId,
        array $detail = []
    ): array {
        return DB::transaction(function () use ($branchId, $branchName, $type, $value, $descr, $userId, $detail) {
            $now   = Carbon::now('Asia/Jakarta');
            $value = (string) $value;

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
                'branch_id'     => $branchId,
                'branch_name'   => $branchName ?? $saldo->branch_name,
                'no_transaksi'  => $this->generateNo($now),
                'no_kontrak'    => $detail['no_kontrak'] ?? null,
                'nama_customer' => $detail['nama_customer'] ?? null,
                'tipe_angsuran' => $detail['tipe_angsuran'] ?? null,
                'ket_dana'      => $detail['ket_dana'] ?? null,
                'type'          => $type,
                'value'         => $value,
                'balance'       => $newBalance,
                'descr'         => $descr,
                'created_by'    => $userId,
                'created_at'    => $now,
            ]);

            return [
                'Saldo'     => new Rs_TrxSaldo($saldo),
                'Transaksi' => new Rs_TrxTransaksi($trx),
            ];
        });
    }

    private function generateNo(Carbon $now): string
    {
        return 'TRX-' . $now->format('YmdHis') . '-' . strtoupper(Str::random(4));
    }
}
