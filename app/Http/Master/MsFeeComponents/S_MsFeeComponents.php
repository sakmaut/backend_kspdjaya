<?php

namespace App\Http\Master\MsFeeComponents;

use App\Http\Master\MsFeeComponents\R_MsFeeComponents;
use Illuminate\Support\Facades\DB;

class S_MsFeeComponents
{
    public function __construct(
        protected R_MsFeeComponents $repository
    ) {
        $this->repository = $repository;
    }

    public function getAll()
    {
        return $this->repository->getAll();
    }

    public function findById(string $id)
    {
        $component = $this->repository->findById($id);
        if (!$component) {
            throw new \Exception('Data fee component tidak ditemukan', 404);
        }
        return $component;
    }

    public function create($request)
    {
        return DB::transaction(function () use ($request) {
            return $this->repository->store([
                'kode' => $request->Kode,
                'nama' => $request->Nama,
            ]);
        });
    }

    public function update($request, string $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $component = $this->findById($id);

            return $this->repository->update($component, [
                'kode' => $request->Kode ?? $component->kode,
                'nama' => $request->Nama ?? $component->nama,
            ]);
        });
    }

    public function delete(string $id)
    {
        return DB::transaction(function () use ($id) {
            $component = $this->findById($id);
            return $this->repository->delete($component);
        });
    }
}
