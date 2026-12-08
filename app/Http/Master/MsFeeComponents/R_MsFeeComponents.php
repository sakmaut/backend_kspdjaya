<?php

namespace App\Http\Master\MsFeeComponents;

class R_MsFeeComponents
{
    public function __construct(
        protected M_MsFeeComponents $model
    ) {}

    protected array $columns = [
        'id',
        'kode',
        'nama',
    ];

    protected function baseQuery()
    {
        return $this->model->query()
            ->select($this->columns);
    }

    public function getAll()
    {
        return $this->baseQuery()
            ->orderBy('nama')
            ->get();
    }

    public function findById(string $id)
    {
        return $this->baseQuery()->whereKey($id)->first();
    }

    public function firstOrCreateByKode(string $kode)
    {
        return $this->model->query()->firstOrCreate(
            ['kode' => $kode],
            ['nama' => ucwords(strtolower(str_replace('_', ' ', $kode)))]
        );
    }

    public function store(array $data)
    {
        return $this->model->create($data);
    }

    public function update(M_MsFeeComponents $component, array $data)
    {
        $component->update($data);

        return $component->fresh();
    }

    public function delete(M_MsFeeComponents $component)
    {
        return $component->delete();
    }
}
