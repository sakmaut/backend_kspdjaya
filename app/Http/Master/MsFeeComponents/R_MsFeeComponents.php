<?php

namespace App\Http\Master\MsFeeComponents;

use App\Http\Master\MsFeeComponents\M_MsFeeComponents;

class R_MsFeeComponents
{
    public function __construct(
        protected M_MsFeeComponents $model
    ) {}

    protected array $withRelations = [];

    protected array $columns = [
        'id',
        'kode',
        'nama',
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
            ->orderBy('nama', 'asc')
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

    public function update($component, array $data)
    {
        $component->update($data);
        return $component->fresh();
    }

    public function delete($component)
    {
        return $component->delete();
    }
}
