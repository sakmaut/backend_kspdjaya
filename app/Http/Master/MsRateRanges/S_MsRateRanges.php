<?php

namespace App\Http\Master\MsRateRanges;

use App\Http\Master\MsRateRanges\R_MsRateRanges;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class S_MsRateRanges
{
    public function __construct(
        protected R_MsRateRanges $repository
    ) {
        $this->repository = $repository;
    }

    public function getAll()
    {
        return $this->repository->getAll();
    }

    public function findById(string $id)
    {
        $range = $this->repository->findById($id);
        if (!$range) {
            throw new \Exception('Data rate range tidak ditemukan', 404);
        }
        return $range;
    }

    public function create($request)
    {
        $user = $request->user();

        return DB::transaction(function () use ($request, $user) {
            return $this->repository->store([
                'kategori'      => $request->Kategori,
                'label_rentang' => $request->LabelRentang,
                'min_nominal'   => $request->MinNominal,
                'max_nominal'   => $request->MaxNominal,
                'is_active'     => $request->IsActive ?? true,
                'created_by'    => $user->id ?? 'SYSTEM'
            ]);
        });
    }

    public function update($request, string $id)
    {
        $user = $request->user();

        return DB::transaction(function () use ($request, $id, $user) {
            $range = $this->findById($id);

            return $this->repository->update($range, [
                'kategori'      => $request->Kategori ?? $range->kategori,
                'label_rentang' => $request->LabelRentang ?? $range->label_rentang,
                'min_nominal'   => $request->MinNominal ?? $range->min_nominal,
                'max_nominal'   => $request->MaxNominal ?? $range->max_nominal,
                'is_active'     => $request->IsActive ?? $range->is_active,
                'updated_by'    => $user->id ?? 'SYSTEM',
                'updated_at'    => Carbon::now('Asia/Jakarta'),
            ]);
        });
    }

    public function delete(string $id)
    {
        return DB::transaction(function () use ($id) {
            $range = $this->findById($id);
            return $this->repository->delete($range);
        });
    }
}
