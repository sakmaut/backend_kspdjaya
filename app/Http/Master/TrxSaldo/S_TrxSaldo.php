<?php

namespace App\Http\Master\TrxSaldo;

class S_TrxSaldo
{
    public function __construct(
        protected R_TrxSaldo $repository
    ) {}

    public function getAll()
    {
        return $this->repository->getAll();
    }

    public function findById(string $id)
    {
        $saldo = $this->repository->findById($id);

        if (!$saldo) {
            throw new \Exception('Data saldo tidak ditemukan', 404);
        }

        return $saldo;
    }
}
