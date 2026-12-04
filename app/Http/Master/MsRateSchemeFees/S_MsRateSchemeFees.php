<?php

namespace App\Http\Master\MsRateSchemeFees;

use App\Http\Master\MsRateSchemeFees\R_MsRateSchemeFees;
use Illuminate\Support\Facades\DB;

class S_MsRateSchemeFees
{
    public function __construct(
        protected R_MsRateSchemeFees $repository
    ) {
        $this->repository = $repository;
    }

    public function getAll()
    {
        return $this->repository->getAll();
    }

    public function findById(string $id)
    {
        $schemeFee = $this->repository->findById($id);
        if (!$schemeFee) {
            throw new \Exception('Data rate scheme fee tidak ditemukan', 404);
        }
        return $schemeFee;
    }

    public function findBySchemeId(string $schemeId)
    {
        return $this->repository->findBySchemeId($schemeId);
    }

    public function create($request)
    {
        return DB::transaction(function () use ($request) {
            return $this->repository->store([
                'ms_rate_scheme_id' => $request->MsRateSchemeId,
                'fee_component_id'  => $request->FeeComponentId,
                'nominal'           => $request->Nominal ?? 0,
            ]);
        });
    }

    public function update($request, string $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $schemeFee = $this->findById($id);

            return $this->repository->update($schemeFee, [
                'ms_rate_scheme_id' => $request->MsRateSchemeId ?? $schemeFee->ms_rate_scheme_id,
                'fee_component_id'  => $request->FeeComponentId ?? $schemeFee->fee_component_id,
                'nominal'           => $request->Nominal ?? $schemeFee->nominal,
            ]);
        });
    }

    public function delete(string $id)
    {
        return DB::transaction(function () use ($id) {
            $schemeFee = $this->findById($id);
            return $this->repository->delete($schemeFee);
        });
    }
}
