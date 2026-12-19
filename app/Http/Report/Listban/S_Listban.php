<?php

namespace App\Http\Report\Listban;

use App\Http\Controllers\Config\CycleConfig;
use Carbon\Carbon;
use Illuminate\Http\Request;

class S_Listban
{
    public function __construct(
        protected R_Listban $repository
    ) {}

    public function getListban(Request $request): array
    {
        $user = $request->user();
        $periode = (string) ($request->dari ?: Carbon::now('Asia/Jakarta')->format('mY'));
        $isHO = strtolower((string) ($user->position ?? '')) === 'ho';
        $branchId = $isHO ? $request->cabang_id : $user->branch_id;
        $filterArrCount = (string) $user->branch_id !== '8593fd4e-b54e-11ef-97d5-bc24112eb731';
        $allowedCycles = CycleConfig::getAllowedListbanCycles();

        if (!$this->repository->hasSnapshot($periode)) {
            $this->repository->rebuildPeriod($periode);
        }

        return $this->repository->getFromSnapshot(
            $periode,
            $branchId,
            $isHO,
            $filterArrCount,
            $allowedCycles
        );
    }

    public function sync(Request $request): array
    {
        $periode = (string) ($request->dari ?: Carbon::now('Asia/Jakarta')->format('mY'));
        $loanNumber = $request->loan_number ? (string) $request->loan_number : null;

        $count = $this->repository->rebuildPeriod($periode, $loanNumber);

        return [
            'periode' => $periode,
            'loan_number' => $loanNumber,
            'synced_rows' => $count,
        ];
    }
}
