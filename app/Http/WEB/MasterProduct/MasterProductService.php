<?php

namespace App\Http\WEB\MasterProduct;

use App\Http\Master\MsFeeComponents\M_MsFeeComponents;
use App\Http\Master\MsRateRanges\M_MsRateRanges;
use App\Http\Master\MsRateRanges\R_MsRateRanges;
use App\Http\Master\MsRateSchemeFees\M_MsRateSchemeFees;
use App\Http\Master\MsRateSchemes\M_MsRateSchemes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MasterProductService
{
    public const CACHE_KEY_LIST = 'master_product:list:v3';
    public const CACHE_KEY_FEE_COMPONENTS = 'master_product:fee_components:v1';

    public const PRODUCTS = ['BULANAN', 'MUSIMAN', 'BUNGA_MENURUN'];

    public function __construct(
        protected R_MsRateRanges $rateRangeRepository
    ) {}

    public function getFeeComponents(): array
    {
        return Cache::remember(self::CACHE_KEY_FEE_COMPONENTS, 1800, function () {
            return M_MsFeeComponents::query()
                ->select(['id', 'kode', 'nama'])
                ->orderBy('kode')
                ->get()
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'kode' => $c->kode,
                    'nama' => $c->nama,
                ])
                ->values()
                ->all();
        });
    }

    public function listProducts(?string $search = null, ?string $status = null): array
    {
        $all = Cache::remember(self::CACHE_KEY_LIST, 1800, function () {
            $ranges = M_MsRateRanges::query()
                ->select(['id', 'kategori', 'min_nominal', 'max_nominal', 'is_active', 'created_at', 'updated_at'])
                ->with([
                    'schemes' => fn ($q) => $q
                        ->select(['id', 'ms_rate_range_id', 'tenor', 'period', 'bunga', 'is_active'])
                        ->orderBy('period')
                        ->orderBy('tenor'),
                    'schemes.fees:id,ms_rate_scheme_id,fee_component_id,nominal',
                    'schemes.fees.component:id,kode,nama',
                ])
                ->orderBy('kategori')
                ->orderBy('min_nominal')
                ->get();

            $grouped = $ranges->groupBy(fn ($r) => strtoupper(trim((string) $r->kategori)));
            $allKategories = collect(self::PRODUCTS)
                ->merge($grouped->keys())
                ->unique()
                ->values();

            return $allKategories
                ->map(function ($kategori) use ($grouped) {
                    $group = $grouped->get($kategori, collect());
                    $mappedRanges = $group->map(function (M_MsRateRanges $range) use ($kategori) {
                        $schemes = $range->schemes->map(function (M_MsRateSchemes $s) use ($kategori) {
                            $tenorDb = (int) $s->tenor;
                            $period = (int) ($s->period ?? 0);

                            if ($kategori === 'MUSIMAN') {
                                $effectivePeriod = max(1, $period);
                                $tenorInput = $tenorDb * $effectivePeriod;
                            } elseif ($kategori === 'BUNGA_MENURUN') {
                                $effectivePeriod = 0;
                                $tenorInput = $tenorDb + 1;
                            } else {
                                $effectivePeriod = 0;
                                $tenorInput = $tenorDb;
                            }

                            $fees = $s->fees->map(fn ($f) => [
                                'fee_component_id' => $f->fee_component_id,
                                'kode' => $f->component?->kode ?? '-',
                                'nama' => $f->component?->nama ?? '-',
                                'nominal' => (float) $f->nominal,
                            ])->values()->all();

                            return [
                                'id' => $s->id,
                                'period' => $effectivePeriod,
                                'tenor_input' => $tenorInput,
                                'tenor_db' => $tenorDb,
                                'bunga' => (float) $s->bunga,
                                'is_active' => (bool) $s->is_active,
                                'fees' => $fees,
                                'total_admin' => (float) collect($fees)->sum('nominal'),
                            ];
                        })->values()->all();

                        return [
                            'id' => $range->id,
                            'min_nominal' => (float) $range->min_nominal,
                            'max_nominal' => $range->max_nominal !== null ? (float) $range->max_nominal : null,
                            'is_active' => (bool) $range->is_active,
                            'schemes' => $schemes,
                        ];
                    })->values()->all();

                    $totalTenors = collect($mappedRanges)->sum(fn ($r) => count($r['schemes']));
                    $hasActive = collect($mappedRanges)->contains(fn ($r) => $r['is_active']);

                    return [
                        'kategori' => $kategori,
                        'ranges_count' => count($mappedRanges),
                        'tenors_count' => $totalTenors,
                        'is_active' => $hasActive,
                        'ranges' => $mappedRanges,
                    ];
                })
                ->values()
                ->all();
        });

        $q = strtoupper(trim((string) ($search ?? '')));
        $st = trim((string) ($status ?? ''));

        return collect($all)
            ->when($q !== '', fn ($c) => $c->filter(fn ($p) => str_contains($p['kategori'], $q)))
            ->when($st === 'active', fn ($c) => $c->filter(fn ($p) => $p['is_active']))
            ->when($st === 'inactive', fn ($c) => $c->filter(fn ($p) => !$p['is_active']))
            ->values()
            ->all();
    }

    public function saveProduct(array $payload, string $userId, ?string $originalKategori = null): void
    {
        $kategori = strtoupper(trim((string) $payload['nama_product']));
        $isActive = (bool) ($payload['is_active'] ?? true);
        $ranges = $payload['ranges'] ?? [];

        $this->validateRangesBusinessRules($kategori, $ranges, $originalKategori);

        DB::transaction(function () use ($kategori, $isActive, $ranges, $userId, $originalKategori) {
            $now = Carbon::now('Asia/Jakarta');

            $targetForCleanup = $originalKategori !== null && $originalKategori !== ''
                ? strtoupper(trim($originalKategori))
                : null;

            if ($targetForCleanup !== null) {
                $existingRangeIds = M_MsRateRanges::query()
                    ->whereRaw('UPPER(kategori) = ?', [$targetForCleanup])
                    ->pluck('id')
                    ->all();

                if (!empty($existingRangeIds)) {
                    $existingSchemeIds = M_MsRateSchemes::query()
                        ->whereIn('ms_rate_range_id', $existingRangeIds)
                        ->pluck('id')
                        ->all();

                    if (!empty($existingSchemeIds)) {
                        M_MsRateSchemeFees::query()->whereIn('ms_rate_scheme_id', $existingSchemeIds)->delete();
                        M_MsRateSchemes::query()->whereIn('id', $existingSchemeIds)->delete();
                    }
                    M_MsRateRanges::query()->whereIn('id', $existingRangeIds)->delete();
                }
            }

            $rangeInserts = [];
            $schemeInserts = [];
            $feeInserts = [];

            foreach ($ranges as $r) {
                $rangeId = Str::uuid()->toString();
                $rangeInserts[] = [
                    'id' => $rangeId,
                    'kategori' => $kategori,
                    'min_nominal' => (float) $r['min_nominal'],
                    'max_nominal' => (float) $r['max_nominal'],
                    'is_active' => $isActive ? 1 : 0,
                    'created_by' => $userId,
                    'created_at' => $now,
                    'updated_by' => $userId,
                    'updated_at' => $now,
                ];

                foreach ($r['schemes'] as $s) {
                    $tenorInput = (int) $s['tenor_input'];

                    if ($kategori === 'MUSIMAN') {
                        $period = (int) $s['period'];
                        $tenorDb = intdiv($tenorInput, $period);
                    } elseif ($kategori === 'BUNGA_MENURUN') {
                        $period = 0;
                        $tenorDb = $tenorInput - 1;
                    } else {
                        $period = 0;
                        $tenorDb = $tenorInput;
                    }

                    $schemeId = Str::uuid()->toString();
                    $schemeInserts[] = [
                        'id' => $schemeId,
                        'ms_rate_range_id' => $rangeId,
                        'tenor' => $tenorDb,
                        'period' => $period,
                        'bunga' => round((float) $s['bunga'], 6),
                        'is_active' => $isActive ? 1 : 0,
                    ];

                    foreach ($s['fees'] ?? [] as $fee) {
                        $feeInserts[] = [
                            'id' => Str::uuid()->toString(),
                            'ms_rate_scheme_id' => $schemeId,
                            'fee_component_id' => (string) $fee['fee_component_id'],
                            'nominal' => (float) ($fee['nominal'] ?? 0),
                        ];
                    }
                }
            }

            if (!empty($rangeInserts)) {
                M_MsRateRanges::insert($rangeInserts);
            }
            if (!empty($schemeInserts)) {
                M_MsRateSchemes::insert($schemeInserts);
            }
            if (!empty($feeInserts)) {
                M_MsRateSchemeFees::insert($feeInserts);
            }
        });

        $this->invalidateCache();
    }

    public function deleteProduct(string $kategori): void
    {
        $target = strtoupper(trim($kategori));

        DB::transaction(function () use ($target) {
            $ranges = M_MsRateRanges::query()
                ->whereRaw('UPPER(kategori) = ?', [$target])
                ->get();

            if ($ranges->isEmpty()) {
                throw ValidationException::withMessages([
                    'nama_product' => "Product {$target} tidak ditemukan.",
                ]);
            }

            foreach ($ranges as $range) {
                $this->rateRangeRepository->delete($range);
            }
        });

        $this->invalidateCache();
    }

    public function invalidateCache(): void
    {
        Cache::forget(self::CACHE_KEY_LIST);
    }

    private function validateRangesBusinessRules(string $kategori, array $ranges, ?string $originalKategori = null): void
    {
        if (!in_array($kategori, self::PRODUCTS, true)) {
            throw ValidationException::withMessages([
                'nama_product' => 'Nama product tidak valid.',
            ]);
        }

        if (empty($ranges)) {
            throw ValidationException::withMessages([
                'ranges' => 'Minimal harus terdapat satu range harga.',
            ]);
        }

        $isSameProduct = $originalKategori !== null && strtoupper(trim($originalKategori)) === $kategori;
        if (!$isSameProduct) {
            $exists = M_MsRateRanges::query()
                ->whereRaw('UPPER(kategori) = ?', [$kategori])
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages([
                    'nama_product' => "Product '{$kategori}' sudah terdaftar. Gunakan menu Edit untuk mengubahnya.",
                ]);
            }
        }

        $normalized = [];

        foreach ($ranges as $rIdx => $r) {
            $min = (float) ($r['min_nominal'] ?? 0);
            $max = (float) ($r['max_nominal'] ?? 0);

            if ($min < 0 || $max <= $min) {
                throw ValidationException::withMessages([
                    "ranges.{$rIdx}.max_nominal" => 'Minimum harga harus lebih kecil dari maximum harga.',
                ]);
            }

            foreach ($normalized as $prevIdx => $prev) {
                if ($min <= $prev['max'] && $prev['min'] <= $max) {
                    throw ValidationException::withMessages([
                        "ranges.{$rIdx}.min_nominal" => 'Range harga #' . ($rIdx + 1) . ' overlap dengan Range harga #' . ($prevIdx + 1) . '.',
                    ]);
                }
            }
            $normalized[] = ['min' => $min, 'max' => $max];

            $schemes = $r['schemes'] ?? [];
            if (empty($schemes)) {
                throw ValidationException::withMessages([
                    "ranges.{$rIdx}.schemes" => 'Setiap range harga minimal memiliki satu konfigurasi tenor.',
                ]);
            }

            $seenCombos = [];
            foreach ($schemes as $sIdx => $s) {
                $tenorInput = (int) ($s['tenor_input'] ?? 0);
                if ($tenorInput <= 0) {
                    throw ValidationException::withMessages([
                        "ranges.{$rIdx}.schemes.{$sIdx}.tenor_input" => 'Tenor harus lebih dari 0.',
                    ]);
                }

                if ($kategori === 'MUSIMAN') {
                    $period = (int) ($s['period'] ?? 0);
                    if ($period <= 0) {
                        throw ValidationException::withMessages([
                            "ranges.{$rIdx}.schemes.{$sIdx}.period" => 'Periode tidak boleh 0 untuk product Musiman.',
                        ]);
                    }
                    if ($tenorInput % $period !== 0) {
                        throw ValidationException::withMessages([
                            "ranges.{$rIdx}.schemes.{$sIdx}.tenor_input" => "Tenor {$tenorInput} bulan harus habis dibagi periode {$period} bulan.",
                        ]);
                    }
                    $comboKey = "{$period}:{$tenorInput}";
                } elseif ($kategori === 'BUNGA_MENURUN') {
                    if ($tenorInput - 1 <= 0) {
                        throw ValidationException::withMessages([
                            "ranges.{$rIdx}.schemes.{$sIdx}.tenor_input" => 'Tenor minimal 2 bulan untuk Bunga Menurun (agar hasil pengurangan -1 > 0).',
                        ]);
                    }
                    $comboKey = "0:{$tenorInput}";
                } else {
                    $comboKey = "0:{$tenorInput}";
                }

                if (isset($seenCombos[$comboKey])) {
                    throw ValidationException::withMessages([
                        "ranges.{$rIdx}.schemes.{$sIdx}.tenor_input" => 'Duplikasi konfigurasi tenor pada Range #' . ($rIdx + 1) . '.',
                    ]);
                }
                $seenCombos[$comboKey] = true;

                // Validate no duplicate fee component in the same scheme
                $seenFees = [];
                foreach ($s['fees'] ?? [] as $fIdx => $fee) {
                    $compId = (string) ($fee['fee_component_id'] ?? '');
                    if ($compId !== '' && isset($seenFees[$compId])) {
                        throw ValidationException::withMessages([
                            "ranges.{$rIdx}.schemes.{$sIdx}.fees.{$fIdx}.fee_component_id" => 'Komponen biaya duplikat pada baris tenor ke-' . ($sIdx + 1) . '.',
                        ]);
                    }
                    $seenFees[$compId] = true;
                }
            }
        }
    }
}
