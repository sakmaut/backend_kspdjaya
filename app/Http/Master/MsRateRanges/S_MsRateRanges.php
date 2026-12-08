<?php

namespace App\Http\Master\MsRateRanges;

use App\Http\Master\MsFeeComponents\R_MsFeeComponents;
use App\Http\Master\MsRateRanges\R_MsRateRanges;
use App\Http\Master\MsRateSchemeFees\R_MsRateSchemeFees;
use App\Http\Master\MsRateSchemes\R_MsRateSchemes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class S_MsRateRanges
{
    public function __construct(
        protected R_MsRateRanges $repository,
        protected R_MsRateSchemes $schemeRepository,
        protected R_MsRateSchemeFees $schemeFeeRepository,
        protected R_MsFeeComponents $feeComponentRepository
    ) {}

    // public function getAll()
    // {
    //     return $this->repository->getAll();
    // }

    public function getAll()
    {
        return $this->schemeRepository->getAll();
    }

    public function getSchemes(string $id)
    {
        $this->findById($id);

        return $this->schemeRepository->findByRangeId($id);
    }

    public function findById(string $id)
    {
        $range = $this->repository->findById($id);

        if (!$range) {
            throw new \Exception('Data rate range tidak ditemukan', 404);
        }

        return $range;
    }

    public function create($request)
    {
        $data   = $request->validated();
        $userId = $request->user()->id ?? 'SYSTEM';

        return DB::transaction(function () use ($data, $userId) {
            $min = $data['MinNominal'];
            $max = $data['MaxNominal'] ?? null;
            $kategori = strtolower($data['Kategori']);

            if ($this->schemeRepository->existsDuplicate($kategori, $min, $max, $data['Tenor'])) {
                $this->reject("Data {$kategori} dengan rentang dan tenor {$data['Tenor']} sudah ada");
            }

            $range = $this->repository->firstOrCreate(
                [
                    'kategori'    => $kategori,
                    'min_nominal' => $min,
                    'max_nominal' => $max,
                ],
                [
                    'is_active'     => true,
                    'created_by'    => $userId,
                ]
            );

            $scheme = $this->schemeRepository->store([
                'ms_rate_range_id' => $range->id,
                'tenor'            => $data['Tenor'],
                'bunga'            => $data['Bunga'] ?? 0,
                'is_active'        => true,
            ]);

            $this->storeFees($scheme->id, $data['Parameter']);

            return $this->findById($range->id);
        });
    }

    public function update($request, string $id)
    {
        $data   = $request->validated();
        $userId = $request->user()->id ?? 'SYSTEM';

        return DB::transaction(function () use ($data, $id, $userId) {
            $range   = $this->findById($id);
            $schemes = $this->schemeRepository->findByRangeId($id);

            $scheme = !empty($data['SchemeId'])
                ? $schemes->firstWhere('id', $data['SchemeId'])
                : $schemes->firstWhere('tenor', $data['Tenor']);

            if (!empty($data['SchemeId']) && !$scheme) {
                $this->reject('Scheme tidak ditemukan pada rentang ini');
            }

            $kategori = $data['Kategori'];
            $min      = $data['MinNominal'];
            $max      = array_key_exists('MaxNominal', $data) ? $data['MaxNominal'] : $range->max_nominal;

            // tenor tidak boleh bentrok dengan scheme lain di range ini
            $otherSchemes = $schemes->reject(fn($item) => $scheme && $item->id === $scheme->id);

            if ($otherSchemes->contains('tenor', $data['Tenor'])) {
                $this->reject("Tenor {$data['Tenor']} sudah ada untuk rentang ini");
            }

            // semua tenor milik range ini tidak boleh bentrok dengan range lain
            $tenors = $otherSchemes->pluck('tenor')->push($data['Tenor'])->all();

            if ($this->schemeRepository->existsInOtherRange($id, $kategori, $min, $max, $tenors)) {
                $this->reject("Data {$kategori} dengan rentang dan tenor tersebut sudah ada");
            }

            $rangeChanged = (float) $min !== (float) $range->min_nominal
                || $max != $range->max_nominal;

            $this->repository->update($range, [
                'kategori'      => $kategori ?? "",
                'min_nominal'   => $min,
                'max_nominal'   => $max,
                'is_active'     => $data['IsActive'] ?? $range->is_active,
                'updated_by'    => $userId,
                'updated_at'    => Carbon::now('Asia/Jakarta'),
            ]);

            $schemeData = [
                'tenor'     => $data['Tenor'],
                'bunga'     => $data['Bunga'] ?? $scheme->bunga ?? 0,
                'is_active' => $data['IsActive'] ?? $scheme->is_active ?? true,
            ];

            if ($scheme) {
                $this->schemeRepository->update($scheme, $schemeData);
            } else {
                $scheme = $this->schemeRepository->store($schemeData + ['ms_rate_range_id' => $id]);
            }

            $this->schemeFeeRepository->deleteBySchemeId($scheme->id);
            $this->storeFees($scheme->id, $data['Parameter']);

            return $this->findById($id);
        });
    }

    public function delete(string $id)
    {
        return DB::transaction(function () use ($id) {
            $range = $this->findById($id);

            return $this->repository->delete($range);
        });
    }

    private function storeFees(string $schemeId, array $parameters): void
    {
        foreach ($parameters as $param) {
            $component = $this->feeComponentRepository->firstOrCreateByKode($param['key']);

            $this->schemeFeeRepository->store([
                'ms_rate_scheme_id' => $schemeId,
                'fee_component_id'  => $component->id,
                'nominal'           => $param['value'],
            ]);
        }
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages([
            'Tenor' => $message,
        ]);
    }
}
