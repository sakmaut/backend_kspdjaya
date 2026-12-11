<?php

namespace App\Http\Master\MsRateSchemes;

class R_MsRateSchemes
{
    public function __construct(
        protected M_MsRateSchemes $model
    ) {}

    protected array $withRelations = [
        'range',
        'fees.component',
    ];

    protected array $columns = [
        'id',
        'ms_rate_range_id',
        'tenor',
        'bunga',
        'period',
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
            ->get()
            ->sortBy([
                ['range.kategori', 'asc'],
                ['range.min_nominal', 'asc'],
                ['tenor', 'asc'],
            ])
            ->values();
    }

    public function findById(string $id)
    {
        return $this->baseQuery()->whereKey($id)->first();
    }

    public function findByRangeId(string $rangeId)
    {
        return $this->baseQuery()
            ->where('ms_rate_range_id', $rangeId)
            ->orderBy('tenor')
            ->get();
    }

    public function existsDuplicate(string $kategori, $min, $max, int $tenor): bool
    {
        return $this->model->query()
            ->where('tenor', $tenor)
            ->whereHas('range', fn($q) => $q
                ->where('kategori', $kategori)
                ->where('min_nominal', $min)
                ->where('max_nominal', $max))
            ->exists();
    }

    public function store(array $data)
    {
        return $this->model->create($data);
    }

    public function update(M_MsRateSchemes $scheme, array $data)
    {
        $scheme->update($data);

        return $this->findById($scheme->getKey());
    }

    public function delete(M_MsRateSchemes $scheme)
    {
        $scheme->fees()->delete();

        return $scheme->delete();
    }

    public function existsInOtherRange(string $rangeId, string $kategori, $min, $max, array $tenors): bool
    {
        return $this->model->query()
            ->where('ms_rate_range_id', '!=', $rangeId)
            ->whereIn('tenor', $tenors)
            ->whereHas('range', fn($q) => $q
                ->where('kategori', $kategori)
                ->where('min_nominal', $min)
                ->where('max_nominal', $max))
            ->exists();
    }
}
