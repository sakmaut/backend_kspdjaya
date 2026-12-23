<?php

namespace App\Http\Master\MsRateRanges;

class R_MsRateRanges
{
    public function __construct(
        protected M_MsRateRanges $model
    ) {}

    protected array $columns = [
        'id',
        'kategori',
        'min_nominal',
        'max_nominal',
        'is_active',
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
    ];

    protected function relations(bool $onlyActive = false): array
    {
        return [
            'schemes' => fn($q) => $q
                ->select('id', 'ms_rate_range_id', 'tenor', 'bunga', 'is_active')
                ->when($onlyActive, fn($q) => $q->where('is_active', true))
                ->orderBy('tenor'),
            'schemes.fees:id,ms_rate_scheme_id,fee_component_id,nominal',
            'schemes.fees.component:id,kode',
        ];
    }

    protected function baseQuery(bool $onlyActive = false)
    {
        return $this->model->query()
            ->select($this->columns)
            ->with($this->relations($onlyActive));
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

    public function deleteScheme(string $schemeId)
    {
        $scheme = $this->model->schemes()->getRelated()->newQuery()->findOrFail($schemeId);

        $scheme->fees()->delete();

        return $scheme->delete();
    }

    public function findByNominal(string $kategori, float $nominal)
    {
        return $this->baseQuery(true)
            ->where('is_active', true)
            ->where('kategori', $kategori)
            ->where('min_nominal', '<=', $nominal)
            ->where(fn($q) => $q
                ->whereNull('max_nominal')
                ->orWhere('max_nominal', '>=', $nominal))
            ->whereHas('schemes', fn($q) => $q->where('is_active', true))
            ->orderBy('min_nominal')
            ->get();
    }

    public function findTotalAdmin(string $kategori, float $nominal, ?int $tenor = null)
    {
        return $this->model->query()
            ->select($this->columns)
            ->where('is_active', true)
            ->where('kategori', $kategori)
            ->where('min_nominal', '<=', $nominal)
            ->where(fn($q) => $q
                ->whereNull('max_nominal')
                ->orWhere('max_nominal', '>=', $nominal))
            ->whereHas('schemes', fn($q) => $q
                ->where('is_active', true)
                ->when($tenor, fn($q) => $q->where('tenor', $tenor)))
            ->with([
                'schemes' => fn($q) => $q
                    ->select('id', 'ms_rate_range_id', 'tenor', 'period', 'bunga', 'is_active')
                    ->where('is_active', true)
                    ->when($tenor, fn($q) => $q->where('tenor', $tenor))
                    ->withSum('fees as total_admin', 'nominal')
                    ->with([
                        'fees:id,ms_rate_scheme_id,fee_component_id,nominal',
                        'fees.component:id,kode,nama',
                    ])
                    ->orderBy('tenor')
            ])
            ->orderBy('min_nominal')
            ->get();
    }

    public function findFeeByKode(string $kategori, float $nominal, int $tenor, string|array $kode)
    {
        $kodes = (array) $kode;

        return $this->model->query()
            ->select($this->columns)
            ->where('is_active', true)
            ->where('kategori', $kategori)
            ->where('min_nominal', '<=', $nominal)
            ->where(fn($q) => $q
                ->whereNull('max_nominal')
                ->orWhere('max_nominal', '>=', $nominal))
            ->whereHas('schemes', fn($q) => $q
                ->where('is_active', true)
                ->where('tenor', $tenor)
                ->whereHas('fees.component', fn($q) => $q->whereIn('kode', $kodes)))
            ->with([
                'schemes' => fn($q) => $q
                    ->select('id', 'ms_rate_range_id', 'tenor', 'period', 'bunga', 'is_active')
                    ->where('is_active', true)
                    ->where('tenor', $tenor)
                    ->with([
                        'fees' => fn($q) => $q
                            ->select('id', 'ms_rate_scheme_id', 'fee_component_id', 'nominal')
                            ->whereHas('component', fn($q) => $q->whereIn('kode', $kodes))
                            ->with('component:id,kode,nama'),
                    ]),
            ])
            ->orderBy('min_nominal')
            ->get();
    }

    public function getActiveForSchema()
    {
        return $this->model->query()
            ->select($this->columns)
            ->where('is_active', true)
            ->whereHas('schemes', fn($q) => $q->where('is_active', true))
            ->with([
                'schemes' => fn($q) => $q
                    ->select('id', 'ms_rate_range_id', 'tenor', 'period', 'bunga', 'is_active')
                    ->where('is_active', true)
                    ->withSum('fees as total_admin', 'nominal')
                    ->with([
                        'fees:id,ms_rate_scheme_id,fee_component_id,nominal',
                        'fees.component:id,kode,nama',
                    ])
                    ->orderBy('tenor'),
            ])
            ->orderBy('kategori')
            ->orderBy('min_nominal')
            ->get();
    }

    // public function findFeeNominals(string $kategori, float $nominal, int $tenor, array $kodes): array
    // {
    //     $scheme = $this->findFeeByKode($kategori, $nominal, $tenor, $kodes)->first()?->schemes->first();

    //     if (!$scheme) {
    //         return [];
    //     }

    //     return $scheme->fees
    //         ->filter(fn($fee) => $fee->component !== null)
    //         ->mapWithKeys(fn($fee) => [$fee->component->kode => (float) $fee->nominal])
    //         ->all();
    // }

    public function firstOrCreate(array $attributes, array $values = [])
    {
        return $this->model->query()->firstOrCreate($attributes, $values);
    }

    public function store(array $data)
    {
        $range = $this->model->create($data);

        return $this->findById($range->getKey());
    }

    public function update(M_MsRateRanges $range, array $data)
    {
        $range->update($data);

        return $this->findById($range->getKey());
    }

    public function delete(M_MsRateRanges $range)
    {
        $range->schemes()->get()->each(function ($scheme) {
            $scheme->fees()->delete();   
            $scheme->delete();   
        });

        return true;
    }
}
