<?php

namespace App\Http\Master\MsRateSchemeFees;

class R_MsRateSchemeFees
{
    public function __construct(
        protected M_MsRateSchemeFees $model
    ) {}

    protected array $withRelations = [
        'component',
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

    public function update(M_MsRateSchemeFees $schemeFee, array $data)
    {
        $schemeFee->update($data);

        return $this->findById($schemeFee->getKey());
    }

    public function delete(M_MsRateSchemeFees $schemeFee)
    {
        return $schemeFee->delete();
    }

    public function deleteBySchemeId(string $schemeId)
    {
        return $this->model->query()
            ->where('ms_rate_scheme_id', $schemeId)
            ->delete();
    }
}
