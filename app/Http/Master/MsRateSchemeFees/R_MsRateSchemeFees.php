<?php

namespace App\Http\Master\MsRateSchemeFees;

use App\Http\Master\MsRateSchemeFees\M_MsRateSchemeFees;

class R_MsRateSchemeFees
{
    public function __construct(
        protected M_MsRateSchemeFees $model
    ) {}

    protected array $withRelations = [
        'rateScheme',
        'feeComponent'
    ];

    protected array $columns = [
        'id',
        'ms_rate_scheme_id',
        'fee_component_id',
        'nominal',
    ];

    protected function baseQuery()
    {
        return $this->model->query()
            ->with($this->withRelations)
            ->select($this->columns);
    }

    public function getAll()
    {
        return $this->baseQuery()->get();
    }

    public function findById(string $id)
    {
        return $this->baseQuery()->whereKey($id)->first();
    }

    public function findBySchemeId(string $schemeId)
    {
        return $this->baseQuery()
            ->where('ms_rate_scheme_id', $schemeId)
            ->get();
    }

    public function store(array $data)
    {
        return $this->model->create($data);
    }

    public function update($schemeFee, array $data)
    {
        $schemeFee->update($data);
        return $schemeFee->fresh();
    }

    public function delete($schemeFee)
    {
        return $schemeFee->delete();
    }
}
