<?php

namespace App\Http\Master\MsRateSchemes;

use App\Http\Master\MsRateSchemes\R_MsRateSchemes;
use Illuminate\Support\Facades\DB;

class S_MsRateSchemes
{
    public function __construct(
        protected R_MsRateSchemes $repository
    ) {
        $this->repository = $repository;
    }

    public function getAll()
    {
        return $this->repository->getAll();
    }

    public function findById(string $id)
    {
        $scheme = $this->repository->findById($id);
        if (!$scheme) {
            throw new \Exception('Data rate scheme tidak ditemukan', 404);
        }
        return $scheme;
    }

    public function findByRangeId(string $rangeId)
    {
        return $this->repository->findByRangeId($rangeId);
    }

    public function create($request)
    {
        return DB::transaction(function () use ($request) {
            return $this->repository->store([
                'ms_rate_range_id' => $request->MsRateRangeId,
                'tenor'            => $request->Tenor,
                'bunga'            => $request->Bunga ?? 0,
                'is_active'        => $request->IsActive ?? true,
            ]);
        });
    }

    public function update($request, string $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $scheme = $this->findById($id);

            return $this->repository->update($scheme, [
                'ms_rate_range_id' => $request->MsRateRangeId ?? $scheme->ms_rate_range_id,
                'tenor'            => $request->Tenor ?? $scheme->tenor,
                'bunga'            => $request->Bunga ?? $scheme->bunga,
                'is_active'        => $request->IsActive ?? $scheme->is_active,
            ]);
        });
    }

    public function delete(string $id)
    {
        return DB::transaction(function () use ($id) {
            $scheme = $this->findById($id);
            return $this->repository->delete($scheme);
        });
    }
}
