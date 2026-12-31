<?php

namespace App\Http\Master\TrxSaldo;

class R_TrxSaldo
{
    public function __construct(
        protected M_TrxSaldo $model
    ) {}

    protected array $columns = [
        'id',
        'branch_id',
        'branch_name',
        'balance',
        'updated_by',
        'updated_at',
    ];

    public function getAll()
    {
        return $this->model->query()
            ->select($this->columns)
            ->orderBy('branch_name')
            ->get();
    }

    public function findById(string $id)
    {
        return $this->model->query()->select($this->columns)->whereKey($id)->first();
    }

    public function sumBalance(): float
    {
        return (float) $this->model->query()->sum('balance');
    }

    public function findByBranchId(string $branchId, bool $lock = false)
    {
        $query = $this->model->query()
            ->select($this->columns)
            ->where('branch_id', $branchId);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function create(array $data)
    {
        return $this->model->create($data);
    }

    public function update(M_TrxSaldo $saldo, array $data)
    {
        $saldo->update($data);

        return $saldo;
    }
}
