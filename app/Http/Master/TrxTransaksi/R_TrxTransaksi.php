<?php

namespace App\Http\Master\TrxTransaksi;

class R_TrxTransaksi
{
    public function __construct(
        protected M_TrxTransaksi $model
    ) {}

    protected array $columns = [
        'id',
        'branch_id',
        'branch_name',
        'no_transaksi',
        'no_kontrak',
        'nama_customer',
        'tipe_angsuran',
        'ket_dana',
        'type',
        'value',
        'balance',
        'descr',
        'created_by',
        'created_at',
    ];

    public function getAll(array $filter = [])
    {
        return $this->model->query()
            ->select($this->columns)
            ->with('user:id,fullname', 'saldo')
            ->when($filter['BranchId'] ?? null, fn($q, $v) => $q->where('branch_id', $v))
            ->when($filter['Type'] ?? null, fn($q, $v) => $q->where('type', strtoupper($v)))
            ->when($filter['StartDate'] ?? null, fn($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filter['EndDate'] ?? null, fn($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function findById(string $id)
    {
        return $this->model->query()->select($this->columns)->whereKey($id)->first();
    }

    public function store(array $data)
    {
        return $this->model->create($data);
    }
}
