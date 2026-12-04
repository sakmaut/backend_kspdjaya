<?php

namespace App\Http\Master\MsRateRanges;

use App\Http\Master\MsRateRanges\M_MsRateRanges;

class R_MsRateRanges
{
    public function __construct(
        protected M_MsRateRanges $model
    ) {}

    protected array $withRelations = [
        'schemes'
    ];

    protected array $columns = [
        'id',
        'kategori',
        'label_rentang',
        'min_nominal',
        'max_nominal',
        'is_active',
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
    ];

    protected function baseQuery()
    {
        return $this->model->query()
            ->with($this->withRelations)
            ->select($this->columns);
    }

    public function getAll()
    {
        return $this->baseQuery()
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function findById(string $id)
    {
        return $this->baseQuery()->whereKey($id)->first();
    }

    public function store(array $data)
    {
        return $this->model->create($data);
    }

    public function update($range, array $data)
    {
        $range->update($data);
        return $range->fresh();
    }

    public function delete($range)
    {
        return $range->delete();
    }
}
