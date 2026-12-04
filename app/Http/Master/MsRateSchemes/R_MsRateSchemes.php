<?php

namespace App\Http\Master\MsRateSchemes;

use App\Http\Master\MsRateSchemes\M_MsRateSchemes;

class R_MsRateSchemes
{
    public function __construct(
        protected M_MsRateSchemes $model
    ) {}

    protected array $withRelations = [
        'rateRange',
        'schemeFees.feeComponent'
    ];

    protected array $columns = [
        'id',
        'ms_rate_range_id',
        'tenor',
        'bunga',
        'is_active',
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
            ->orderBy('tenor', 'asc')
            ->get();
    }

    public function findById(string $id)
    {
        return $this->baseQuery()->whereKey($id)->first();
    }

    public function findByRangeId(string $rangeId)
    {
        return $this->baseQuery()
            ->where('ms_rate_range_id', $rangeId)
            ->orderBy('tenor', 'asc')
            ->get();
    }

    public function store(array $data)
    {
        return $this->model->create($data);
    }

    public function update($scheme, array $data)
    {
        $scheme->update($data);
        return $scheme->fresh();
    }

    public function delete($scheme)
    {
        return $scheme->delete();
    }
}
