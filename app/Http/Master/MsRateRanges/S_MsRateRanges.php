<?php

namespace App\Http\Master\MsRateRanges;

use App\Http\Master\MsFeeComponents\R_MsFeeComponents;
use App\Http\Master\MsRateRanges\R_MsRateRanges;
use App\Http\Master\MsRateSchemeFees\R_MsRateSchemeFees;
use App\Http\Master\MsRateSchemes\R_MsRateSchemes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class S_MsRateRanges
{
    public function __construct(
        protected R_MsRateRanges $repository,
        protected R_MsRateSchemes $schemeRepository,
        protected R_MsRateSchemeFees $schemeFeeRepository,
        protected R_MsFeeComponents $feeComponentRepository
    ) {}

    private const COMPONENTS = [
        'ADMIN_MURNI',
        'CADANGAN_RESIKO',
        'PROMO_FEE',
        'DANA_PROGRAM',
        'SUPPORT_DIVISI',
        'MS_01',
        'MS_02',
        'MS_03',
        'INPUT_ADMIN_SYSTEM',
        'ADMIN_PROSES',
    ];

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

    // public function create($request)
    // {
    //     $data   = $request->validated();
    //     $userId = $request->user()->id ?? 'SYSTEM';

    //     return DB::transaction(function () use ($data, $userId) {
    //         $min      = $data['MinNominal'];
    //         $max      = $data['MaxNominal'] ?? null;
    //         $kategori = strtolower($data['Kategori']);
    //         $tenor = $kategori === 'bunga_menurun'
    //             ? (($data['Tenor'] ?? 0) - 1)
    //             : ($data['Tenor'] ?? 0);

    //         if ($this->schemeRepository->existsDuplicate($kategori, $min, $max, $tenor)) {
    //             $this->reject("Data {$kategori} dengan rentang dan tenor {$tenor} sudah ada");
    //         }

    //         $range = $this->repository->firstOrCreate(
    //             [
    //                 'kategori'    => $kategori,
    //                 'min_nominal' => $min,
    //                 'max_nominal' => $max,
    //             ],
    //             [
    //                 'is_active'  => true,
    //                 'created_by' => $userId,
    //             ]
    //         );

    //         $scheme = $this->schemeRepository->store([
    //             'ms_rate_range_id' => $range->id,
    //             'tenor'            => $tenor,
    //             'bunga'            => $data['Bunga'] ?? $data['FlatRate'] ?? 0,
    //             'period'           => $data['Periode'] ?? 0,
    //             'is_active'        => true,
    //         ]);

    //         $this->storeFees($scheme->id, $data['Parameter']);

    //         return $this->findById($range->id);
    //     });
    // }

    public function create($request)
    {
        $data   = $request->validated();
        $userId = $request->user()->id ?? 'SYSTEM';

        return DB::transaction(function () use ($data, $userId) {
            $kategori = strtolower($data['Kategori']);
            $tenor    = $kategori === 'bunga_menurun'
                ? (($data['Tenor'] ?? 0) - 1)
                : ($data['Tenor'] ?? 0);

            $range = $this->repository->store([
                'kategori'    => $kategori,
                'min_nominal' => $data['MinNominal'],
                'max_nominal' => $data['MaxNominal'] ?? null,
                'is_active'   => true,
                'created_by'  => $userId,
            ]);

            $scheme = $this->schemeRepository->store([
                'ms_rate_range_id' => $range->id,
                'tenor'            => $tenor,
                'bunga'            => $data['Bunga'] ?? $data['FlatRate'] ?? 0,
                'period'           => $data['Periode'] ?? 0,
                'is_active'        => true,
            ]);

            $this->storeFees($scheme->id, $data['Parameter']);

            return $this->findById($range->id);
        });
    }

    // public function update($request, string $id)
    // {
    //     $data   = $request->validated();
    //     $userId = $request->user()->id ?? 'SYSTEM';

    //     return DB::transaction(function () use ($data, $id, $userId) {
    //         $range   = $this->findById($id);
    //         $schemes = $this->schemeRepository->findByRangeId($id);

    //         $scheme = !empty($data['SchemeId'])
    //             ? $schemes->firstWhere('id', $data['SchemeId'])
    //             : $schemes->firstWhere('tenor', $data['Tenor']);

    //         if (!empty($data['SchemeId']) && !$scheme) {
    //             $this->reject('Scheme tidak ditemukan pada rentang ini');
    //         }

    //         $kategori = strtolower($data['Kategori']);
    //         $min      = $data['MinNominal'];
    //         $max      = array_key_exists('MaxNominal', $data) ? $data['MaxNominal'] : $range->max_nominal;

    //         $otherSchemes = $schemes->reject(fn($item) => $scheme && $item->id === $scheme->id);

    //         if ($otherSchemes->contains('tenor', $data['Tenor'])) {
    //             $this->reject("Tenor {$data['Tenor']} sudah ada untuk rentang ini");
    //         }

    //         $tenors = $otherSchemes->pluck('tenor')->push($data['Tenor'])->all();

    //         if ($this->schemeRepository->existsInOtherRange($id, $kategori, $min, $max, $tenors)) {
    //             $this->reject("Data {$kategori} dengan rentang dan tenor tersebut sudah ada");
    //         }

    //         $this->repository->update($range, [
    //             'kategori'    => $kategori,
    //             'min_nominal' => $min,
    //             'max_nominal' => $max,
    //             'is_active'   => $data['IsActive'] ?? $range->is_active,
    //             'updated_by'  => $userId,
    //             'updated_at'  => Carbon::now('Asia/Jakarta'),
    //         ]);

    //         $schemeData = [
    //             'tenor'     => $data['Tenor'],
    //             'bunga'     => $data['FlatRate'] ?? $scheme->bunga ?? 0,
    //             'period'    => $data['Periode'] ?? $scheme->period ?? 0,
    //             'is_active' => $data['IsActive'] ?? $scheme->is_active ?? true,
    //         ];

    //         if ($scheme) {
    //             $this->schemeRepository->update($scheme, $schemeData);
    //         } else {
    //             $scheme = $this->schemeRepository->store($schemeData + ['ms_rate_range_id' => $id]);
    //         }

    //         $this->schemeFeeRepository->deleteBySchemeId($scheme->id);
    //         $this->storeFees($scheme->id, $data['Parameter']);

    //         return $this->findById($id);
    //     });
    // }

    public function update($request, string $id)
    {
        $data   = $request->validated();
        $userId = $request->user()->id ?? 'SYSTEM';

        return DB::transaction(function () use ($data, $id, $userId) {
            $range   = $this->findById($id);
            $schemes = $this->schemeRepository->findByRangeId($id);

            // pakai SchemeId; kalau tidak dikirim, hanya boleh jika scheme-nya cuma satu
            if (!empty($data['SchemeId'])) {
                $scheme = $schemes->firstWhere('id', $data['SchemeId']);
            } else {
                $scheme = $schemes->count() === 1 ? $schemes->first() : null;
            }

            if (!$scheme) {
                $this->reject('Scheme tidak ditemukan pada rentang ini, kirim SchemeId yang benar');
            }

            $this->repository->update($range, [
                'kategori'    => strtolower($data['Kategori']),
                'min_nominal' => $data['MinNominal'],
                'max_nominal' => array_key_exists('MaxNominal', $data) ? $data['MaxNominal'] : $range->max_nominal,
                'is_active'   => $data['IsActive'] ?? $range->is_active,
                'updated_by'  => $userId,
                'updated_at'  => Carbon::now('Asia/Jakarta'),
            ]);

            $this->schemeRepository->update($scheme, [
                'tenor'     => $data['Tenor'],
                'bunga'     => $data['Bunga'] ?? $data['FlatRate'] ?? $scheme->bunga ?? 0,
                'period'    => $data['Periode'] ?? $scheme->period ?? 0,
                'is_active' => $data['IsActive'] ?? $scheme->is_active ?? true,
            ]);

            $this->schemeFeeRepository->deleteBySchemeId($scheme->id);
            $this->storeFees($scheme->id, $data['Parameter']);

            return $this->findById($id);
        });
    }

    public function delete(string $id)
    {
        return DB::transaction(
            fn() => $this->repository->delete($this->findById($id))
        );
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

    // public function import($request)
    // {
    //     $rows = $request->input('data') ?? array_values($request->all());

    //     $rows = array_map(fn($row) => array_merge($row, [
    //         'jenis' => strtolower(trim($row['jenis'] ?? '')),
    //     ]), $rows);

    //     $rules = [
    //         'data'              => 'required|array|min:1',
    //         'data.*.jenis'      => 'required|string',
    //         'data.*.min'        => 'required|numeric|min:0',
    //         'data.*.max'        => 'required|numeric|gte:data.*.min',
    //         'data.*.tenor'      => 'required|integer|min:1',
    //         'data.*.periode'    => 'nullable|integer|min:1',
    //         'data.*.flate_rate' => 'required_unless:data.*.jenis,bunga_menurun|nullable|numeric|min:0',
    //         'data.*.bunga'      => 'required_if:data.*.jenis,bunga_menurun|nullable|numeric|min:0',
    //     ];

    //     foreach (self::COMPONENTS as $kode) {
    //         $rules["data.*.{$kode}"] = 'nullable|numeric|min:0';
    //     }

    //     Validator::make(['data' => $rows], $rules)->validate();

    //     $userId = $request->user()->id ?? 'SYSTEM';

    //     return DB::transaction(function () use ($rows, $userId) {
    //         $ranges  = [];
    //         $created = 0;
    //         $updated = 0;

    //         foreach ($rows as $i => $row) {
    //             $this->checkTotalAdmin($row, $i);

    //             $kategori = $row['jenis'];
    //             $period   = (int) (($row['periode'] ?? null) ?: 1);
    //             $key      = "{$kategori}|{$row['min']}|{$row['max']}";

    //             $rate = $kategori === 'bunga_menurun'
    //                 ? $row['bunga']
    //                 : $row['flate_rate'];

    //             $ranges[$key] ??= $this->repository->firstOrCreate(
    //                 [
    //                     'kategori'    => $kategori,
    //                     'min_nominal' => $row['min'],
    //                     'max_nominal' => $row['max'],
    //                 ],
    //                 [
    //                     'is_active'  => true,
    //                     'created_by' => $userId,
    //                 ]
    //             );

    //             $rangeId = $ranges[$key]->id;

    //             // musiman dibedakan per tenor + periode, selain itu per tenor saja
    //             $scheme = $this->schemeRepository->findByRangeId($rangeId)->first(
    //                 fn($item) => $item->tenor == $row['tenor']
    //                     && ($kategori !== 'musiman' || $item->period == $period)
    //             );

    //             $schemeData = [
    //                 'tenor'     => $row['tenor'],
    //                 'bunga'     => round((float) $rate * 100, 7),
    //                 'period'    => $period,
    //                 'is_active' => true,
    //             ];

    //             if ($scheme) {
    //                 $this->schemeRepository->update($scheme, $schemeData);
    //                 $this->schemeFeeRepository->deleteBySchemeId($scheme->id);
    //                 $updated++;
    //             } else {
    //                 $scheme = $this->schemeRepository->store($schemeData + ['ms_rate_range_id' => $rangeId]);
    //                 $created++;
    //             }

    //             $this->storeFees($scheme->id, array_map(
    //                 fn($kode) => ['key' => $kode, 'value' => $row[$kode] ?? 0],
    //                 self::COMPONENTS
    //             ));
    //         }

    //         return [
    //             'total_baris'     => count($rows),
    //             'total_range'     => count($ranges),
    //             'scheme_baru'     => $created,
    //             'scheme_diupdate' => $updated,
    //         ];
    //     });
    // }

    // public function import($request)
    // {
    //     $rows = $request->input('data') ?? array_values($request->all());

    //     $clean = fn($key) => strtolower(str_replace(['_', ' '], '', $key));

    //     $known = [];
    //     foreach (['jenis', 'min', 'max', 'tenor', 'periode', 'flate_rate', 'bunga', ...self::COMPONENTS] as $key) {
    //         $known[$clean($key)] = $key;
    //     }

    //     $aliases = [
    //         'kategori'   => 'jenis',
    //         'minnominal' => 'min',
    //         'maxnominal' => 'max',
    //         'flatrate'   => 'flate_rate',
    //     ];

    //     $rows = array_map(function ($row) use ($clean, $known, $aliases) {
    //         $result = [];

    //         foreach ($row as $key => $value) {
    //             $name = $clean($key);

    //             if (is_string($value)) {
    //                 $value = trim($value);
    //                 $value = $value === '' ? null : $value;
    //             }

    //             // FlatRate sudah persen (25.38), sedangkan di bawah dikali 100
    //             if ($name === 'flatrate' && is_numeric($value)) {
    //                 $value = $value / 100;
    //             }

    //             $result[$aliases[$name] ?? $known[$name] ?? $key] = $value;
    //         }

    //         $result['jenis'] = strtolower($result['jenis'] ?? '');

    //         // Periode 0 akan ditolak rule min:1
    //         if (empty($result['periode'])) {
    //             $result['periode'] = null;
    //         }

    //         if ($result['jenis'] === 'bunga_menurun') {
    //             $result['bunga'] ??= $result['flate_rate'] ?? null;
    //         }

    //         return $result;
    //     }, $rows);

    //     $rules = [
    //         'data'              => 'required|array|min:1',
    //         'data.*.jenis'      => 'required|string',
    //         'data.*.min'        => 'required|numeric|min:0',
    //         'data.*.max'        => 'required|numeric|gte:data.*.min',
    //         'data.*.tenor'      => 'required|integer|min:1',
    //         'data.*.periode'    => 'nullable|integer|min:1',
    //         'data.*.flate_rate' => 'required_unless:data.*.jenis,bunga_menurun|nullable|numeric|min:0',
    //         'data.*.bunga'      => 'required_if:data.*.jenis,bunga_menurun|nullable|numeric|min:0',
    //     ];

    //     foreach (self::COMPONENTS as $kode) {
    //         $rules["data.*.{$kode}"] = 'nullable|numeric|min:0';
    //     }

    //     Validator::make(['data' => $rows], $rules)->validate();

    //     $userId = $request->user()->id ?? 'SYSTEM';

    //     return DB::transaction(function () use ($rows, $userId) {
    //         $rangeKey = fn($kategori, $min, $max) => strtolower($kategori) . '|' . (float) $min . '|' . (float) $max;

    //         // 1. kosongkan semua data rate (anak dulu, baru induk)
    //         $rangeDihapus = DB::table('ms_rate_ranges')->count();

    //         DB::table('ms_rate_scheme_fees')->delete();
    //         DB::table('ms_rate_schemes')->delete();
    //         DB::table('ms_rate_ranges')->delete();

    //         // baris dobel (tenor sama, musiman: tenor + periode sama) pakai yang terakhir
    //         $uniqueRows = collect($rows)->reverse()->unique(fn($row) => implode('|', [
    //             $rangeKey($row['jenis'], $row['min'], $row['max']),
    //             (int) $row['tenor'],
    //             $row['jenis'] === 'musiman' ? (int) ($row['periode'] ?: 1) : '',
    //         ]))->reverse();

    //         // 2. insert ulang
    //         $ranges  = [];
    //         $created = 0;

    //         foreach ($uniqueRows as $i => $row) {
    //             $this->checkTotalAdmin($row, $i);

    //             $kategori = $row['jenis'];
    //             $key      = $rangeKey($kategori, $row['min'], $row['max']);

    //             $rate = $kategori === 'bunga_menurun'
    //                 ? $row['bunga']
    //                 : $row['flate_rate'];

    //             $ranges[$key] ??= $this->repository->firstOrCreate(
    //                 [
    //                     'kategori'    => $kategori,
    //                     'min_nominal' => $row['min'],
    //                     'max_nominal' => $row['max'],
    //                 ],
    //                 [
    //                     'is_active'  => true,
    //                     'created_by' => $userId,
    //                 ]
    //             );

    //             $scheme = $this->schemeRepository->store([
    //                 'ms_rate_range_id' => $ranges[$key]->id,
    //                 'tenor'            => $row['tenor'],
    //                 'bunga'            => round((float) $rate * 100, 7),
    //                 'period'           => (int) ($row['periode'] ?: 1),
    //                 'is_active'        => true,
    //             ]);

    //             $created++;

    //             $this->storeFees($scheme->id, array_map(
    //                 fn($kode) => ['key' => $kode, 'value' => $row[$kode] ?? 0],
    //                 self::COMPONENTS
    //             ));
    //         }

    //         return [
    //             'total_baris'   => count($rows),
    //             'total_range'   => count($ranges),
    //             'range_dihapus' => $rangeDihapus,
    //             'scheme_baru'   => $created,
    //         ];
    //     });
    // }

    public function import($request)
    {
        $rows = $request->input('data') ?? array_values($request->all());

        $clean = fn($key) => strtolower(str_replace(['_', ' '], '', $key));

        $known = [];
        foreach (['jenis', 'min', 'max', 'tenor', 'periode', 'flate_rate', 'bunga', ...self::COMPONENTS] as $key) {
            $known[$clean($key)] = $key;
        }

        $aliases = [
            'kategori'   => 'jenis',
            'minnominal' => 'min',
            'maxnominal' => 'max',
            'flatrate'   => 'flate_rate',
        ];

        $rows = array_map(function ($row) use ($clean, $known, $aliases) {
            $result = [];

            foreach ($row as $key => $value) {
                $name = $clean($key);

                if (is_string($value)) {
                    $value = trim($value);
                    $value = $value === '' ? null : $value;
                }

                // FlatRate sudah persen (25.38), sedangkan di bawah dikali 100
                if ($name === 'flatrate' && is_numeric($value)) {
                    $value = $value / 100;
                }

                $result[$aliases[$name] ?? $known[$name] ?? $key] = $value;
            }

            $result['jenis'] = strtolower($result['jenis'] ?? '');

            // Periode 0 akan ditolak rule min:1
            if (empty($result['periode'])) {
                $result['periode'] = null;
            }

            if ($result['jenis'] === 'bunga_menurun') {
                $result['bunga'] ??= $result['flate_rate'] ?? null;
            }

            return $result;
        }, $rows);

        $rules = [
            'data'              => 'required|array|min:1',
            'data.*.jenis'      => 'required|string',
            'data.*.min'        => 'required|numeric|min:0',
            'data.*.max'        => 'required|numeric|gte:data.*.min',
            'data.*.tenor'      => 'required|integer|min:1',
            'data.*.periode'    => 'nullable|integer|min:1',
            'data.*.flate_rate' => 'required_unless:data.*.jenis,bunga_menurun|nullable|numeric|min:0',
            'data.*.bunga'      => 'required_if:data.*.jenis,bunga_menurun|nullable|numeric|min:0',
        ];

        foreach (self::COMPONENTS as $kode) {
            $rules["data.*.{$kode}"] = 'nullable|numeric|min:0';
        }

        Validator::make(['data' => $rows], $rules)->validate();

        $userId = $request->user()->id ?? 'SYSTEM';

        return DB::transaction(function () use ($rows, $userId) {
            // 1. kosongkan semua data rate (anak dulu, baru induk)
            $rangeDihapus = DB::table('ms_rate_ranges')->count();

            DB::table('ms_rate_scheme_fees')->delete();
            DB::table('ms_rate_schemes')->delete();
            DB::table('ms_rate_ranges')->delete();

            // 2. insert ulang, satu baris = satu range baru
            $created = 0;

            foreach ($rows as $i => $row) {
                $this->checkTotalAdmin($row, $i);

                $kategori = $row['jenis'];
                $rate     = $kategori === 'bunga_menurun'
                    ? $row['bunga']
                    : $row['flate_rate'];

                $range = $this->repository->store([
                    'kategori'    => $kategori,
                    'min_nominal' => $row['min'],
                    'max_nominal' => $row['max'],
                    'is_active'   => true,
                    'created_by'  => $userId,
                    'created_at'  => Carbon::now('Asia/Jakarta'),
                ]);

                $scheme = $this->schemeRepository->store([
                    'ms_rate_range_id' => $range->id,
                    'tenor'            => $row['tenor'],
                    'bunga'            => round((float) $rate * 100, 7),
                    'period'           => (int) ($row['periode'] ?: 1),
                    'is_active'        => true,
                ]);

                $created++;

                $this->storeFees($scheme->id, array_map(
                    fn($kode) => ['key' => $kode, 'value' => $row[$kode] ?? 0],
                    self::COMPONENTS
                ));
            }

            return [
                'total_baris'   => count($rows),
                'total_range'   => $created,
                'range_dihapus' => $rangeDihapus,
                'scheme_baru'   => $created,
            ];
        });
    }
    
    private function checkTotalAdmin(array $row, int $index): void
    {
        if (!isset($row['TOTAL_ADMIN'])) {
            return;
        }

        $sum = array_sum(array_map(fn($kode) => (float) ($row[$kode] ?? 0), self::COMPONENTS));

        if (abs($sum - (float) $row['TOTAL_ADMIN']) > 0.01) {
            $baris = $index + 1;

            throw ValidationException::withMessages([
                "data.{$index}.TOTAL_ADMIN" => "Baris {$baris}: total komponen {$sum} tidak sama dengan TOTAL_ADMIN {$row['TOTAL_ADMIN']}",
            ]);
        }
    }
}
