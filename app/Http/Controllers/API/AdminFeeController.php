<?php

namespace App\Http\Controllers\API;

use App\Helpers\FinanceHelper;
use App\Http\Controllers\Component\ExceptionHandling;
use App\Http\Controllers\Controller;
use App\Http\Credit\BungaMenurunFee\Service\S_BungaMenurunFee;
use App\Http\Master\MsRateRanges\R_MsRateRanges;
use Exception;
use Illuminate\Http\Request;

class AdminFeeController extends Controller
{
    public function __construct(
        protected ExceptionHandling $log,
        protected S_BungaMenurunFee $s_bungaMenurunFee,
        protected R_MsRateRanges $rateRanges
    ) {}

    public function GetProductByPlafond(Request $request)
    {
        try {
            $plafond = (float) $request->plafond;
            $angsuranType = strtolower((string) $request->jenis_angsuran);

            if ($plafond <= 0) {
                throw new Exception("Plafond wajib diisi dan harus lebih dari 0", 422);
            }

            if (!in_array($angsuranType, ['bulanan', 'musiman'], true)) {
                $angsuranType = 'bunga_menurun';
            }

            $ranges = $this->rateRanges->findTotalAdmin($angsuranType, $plafond);

            if ($ranges->isEmpty()) {
                return response()->json([], 200);
            }

            $products = $ranges
                ->flatMap(fn($range) => $range->schemes->map(
                    fn($scheme) => ['range_id' => $range->id]
                        + $this->formatSchemeResult($scheme, $angsuranType, $plafond)
                ))
                ->sortBy(fn($product) => (int) $product['tenor'])
                ->values();

            return response()->json($this->rangeHeader($ranges->first()) + ['products' => $products], 200);
        } catch (\Exception $e) {
            return $this->log->logError($e, $request);
        }
    }

    public function GetSchemaAngsuran(Request $request)
    {
        try {
            $step = 100000;
            $keyAngsuran = 'angsuran';
            $data = $this->rateRanges
                ->getActiveForSchema()
                ->groupBy(fn($range) => strtolower($range->kategori))
                ->map(function ($ranges, $jenis) use ($step, $keyAngsuran) {
                    $min = (float) $ranges->min('min_nominal');
                    $max = (float) ($ranges->max('max_nominal') ?? $ranges->max('min_nominal'));
                    $start = (int) max($step, ceil($min / $step) * $step);

                    $tenors = $ranges
                        ->flatMap(fn($range) => $range->schemes->pluck('tenor'))
                        ->map(fn($tenor) => (int) $tenor)
                        ->unique()
                        ->sort()
                        ->values();

                    $rows = [];
                    $gagal = [];

                    for ($plafond = $start; $plafond <= $max; $plafond += $step) {
                        $row = ['plafond' => $plafond];

                        foreach ($tenors as $tenor) {
                            $row[$tenor] = 0;
                        }

                        $matched = $ranges->filter(
                            fn($range) => $plafond >= $range->min_nominal
                                && ($range->max_nominal === null || $plafond <= $range->max_nominal)
                        );

                        foreach ($matched as $range) {
                            foreach ($range->schemes as $scheme) {
                                try {
                                    $result = $this->formatSchemeResult($scheme, $jenis, (float) $plafond);
                                    $row[(int) $scheme->tenor] = $result[$keyAngsuran];
                                } catch (\DivisionByZeroError $e) {
                                    $gagal[$scheme->id] = [
                                        'scheme_id' => $scheme->id,
                                        'tenor'     => $scheme->tenor,
                                        'bunga'     => $scheme->bunga,
                                    ];
                                }
                            }
                        }

                        $rows[] = $row;
                    }

                    return [
                        'jenis_angsuran' => $jenis,
                        'rows'           => $rows
                    ];
                })
                ->values();

            return response()->json($data, 200);
        } catch (\Exception $e) {
            return $this->log->logError($e, $request);
        }
    }

    public function fee(Request $request)
    {
        try {
            $plafond = (float) $request->plafond;
            $angsuranType = strtolower((string) $request->jenis_angsuran);
            $tenor = (int) $request->tenor;

            if ($tenor === 0) {
                return response()->json([], 200);
            }


            if (!in_array($angsuranType, ['bulanan', 'musiman', 'bunga_menurun'], true)) {
                throw new Exception("Jenis angsuran tidak valid", 422);
            }   

            if ($plafond <= 0) {
                throw new Exception("Plafond wajib diisi dan harus lebih dari 0", 422);
            }

            $range = $this->rateRanges->findTotalAdmin($angsuranType, $plafond, $tenor)->first();
            $scheme = $range?->schemes->first();

            if (!$range || !$scheme) {
                throw new Exception("Data Not Found", 404);
            }

            $show = $this->rangeHeader($range) + $this->formatSchemeResult($scheme, $angsuranType, $plafond);

            return response()->json($show, 200);
        } catch (\Exception $e) {
            return $this->log->logError($e, $request);
        }
    }

    public function buildArrayBungaMenurun(array $options = [])
    {
        $plafond = $options['plafond'] ?? null;
        $returnSingle = $options['returnSingle'] ?? false;

        $fee = $this->s_bungaMenurunFee->getFeeByLoanAmount($plafond);

        if (!$fee) {
            return [];
        }

        $data = [
            'tenor'       => 5,
            'angsuran'    => (float) $fee->INSTALLMENT,
            'admin_fee'   => (float) $fee->ADMIN_FEE,
            'bunga_fee'   => (float) $fee->INTEREST_FEE,
            'proses_fee'  => (float) $fee->PROCCESS_FEE,
            'suku_bunga'  => (float) $fee->INTEREST_PERCENTAGE,
            'total_bunga' => 0,
            'flat_rate'   => 0,
            'total'       => 0,
        ];

        if ($returnSingle) {
            return $data;
        }

        return [
            'id'          => $fee->ID,
            'tipe'        => 'bunga_menurun',
            'range_start' => 1,
            'range_end'   => 999,
            'tenor_6'     => $data,
        ];
    }

    private function formatSchemeResult(object $scheme, string $angsuranType, float $plafond): array
    {
        $tenor = (int) $scheme->tenor;
        $period = max(1, (int) ($scheme->period ?? 1));
        $total = (float) ($scheme->total_admin ?? 0);
        $bunga = (float) $scheme->bunga;

        $hitung = match ($angsuranType) {
            'musiman'       => $this->hitungMusiman($tenor, $period, $bunga, $total, $plafond),
            'bunga_menurun' => $this->hitungBungaMenurun($tenor, $bunga, $total, $plafond),
            default         => $this->hitungBulanan($tenor, $bunga, $total, $plafond),
        };

        return [
            'tenor' => (string) ($hitung['tenor'] ?? $tenor),
            'total_admin' => $total,
            'detail_admin' => $scheme->fees->map(fn($fee) => [
                'fee_component_id' => $fee->fee_component_id,
                'kode'             => $fee->component?->kode,
                'nama'             => $fee->component?->nama,
                'nominal'          => (float) $fee->nominal,
            ])->values()->all(),
        ] + $hitung;
    }

    private function rangeHeader(object $range): array
    {
        return [
            'id' => $range->id,
            'tipe' => $range->kategori,
            'range_start' => (float) $range->min_nominal,
            'range_end' => $range->max_nominal !== null ? (float) $range->max_nominal : null,
        ];
    }
    
    private function hitungBulanan(int $tenor, float $suku, float $total, float $plafond): array
    {
        if ($tenor <= 0 || $suku <= 0) {
            return $this->hasilKosong($suku, $total);
        }

        $pokok = $plafond + $total;
        $angsuranMentah = $pokok * (1 / $tenor + $suku / 1200);
        $effAcuan = round(FinanceHelper::rate($tenor, -$angsuranMentah, $pokok) * 100 * 12, 1);
        $flatRate = $this->flatRateFromEff($effAcuan, $tenor);
        $angsuran = ceil(round($pokok * (1 / $tenor + $flatRate / 1200), 2) / 1000) * 1000;

        return ['label' => "{$tenor} Bulan"] + $this->hasilAkhir($tenor, $angsuran, $pokok, $total);
    }

    private function hitungMusiman(int $tenor, int $period, float $dbBunga, float $total, float $plafond): array
    {
        if ($tenor <= 0 || $period <= 0 || $dbBunga <= 0) {
            return $this->hasilKosong($dbBunga, $total);
        }

        $flatPure = max(0.0, $dbBunga - 10);
        $pmtUnit  = (1 + ($flatPure / 100) * ($tenor / 12)) / $tenor;
        $effRate  = round(FinanceHelper::rate($tenor, -$pmtUnit, 1) * 100 * 12, 1);

        $pokok          = $plafond + $total;
        $bungaTenor     = $effRate * ($tenor / 12);
        $jumlahAngsuran = intdiv($tenor, $period);

        $angsuran = ceil(round($pokok * (1 + $bungaTenor / 100) / $jumlahAngsuran, 2) / 1000) * 1000;

        return [
            'tenor'  => $tenor,
            'period' => $period,
            'label'  => "{$jumlahAngsuran} X {$period} Bulan",
        ] + $this->hasilAkhir($jumlahAngsuran, $angsuran, $pokok, $total);
    }

    private function hitungBungaMenurun(int $tenor, float $bunga, float $total, float $plafond): array
    {
        if ($tenor <= 0 || $bunga <= 0) {
            return $this->hasilKosong($bunga, $total);
        }

        $angsuran = ceil(round($plafond * $bunga / 100, 2) / 1000) * 1000;

        return [
            'label'       => "{$tenor} Bulan",
            'angsuran'    => $angsuran,
            'suku_bunga'  => $bunga,
            'total'       => $total,
        ];
    }

    private function flatRateFromEff(float $effRate, int $n): float
    {
        if ($n <= 1) {
            return $effRate;
        }

        $monthlyRate = ($effRate / 100) / 12;

        return (($n * $monthlyRate / (1 - pow(1 + $monthlyRate, -$n))) - 1) * (12 / $n) * 100;
    }

    private function hasilAkhir(int $n, float $angsuran, float $pokok, float $total): array
    {
        $number = FinanceHelper::rate($n, -$angsuran, $pokok) * 100;
        $sukuBunga = ((12 * ($angsuran - ($pokok / $n))) / $pokok) * 100;

        return [
            'eff_rate' => round($number * 12, 8),
            'angsuran' => $angsuran,
            'suku_bunga' => $sukuBunga,
            'total_bunga' => round(($pokok * ($sukuBunga / 100) / 12) * $n, 2),
            'flat_rate' => round($number, 10),
            'total' => $total,
        ];
    }

    private function hasilKosong(float $suku, float $total): array
    {
        return [
            'eff_rate' => 0,
            'angsuran' => 0,
            'suku_bunga' => $suku,
            'total_bunga' => 0,
            'flat_rate' => 0,
            'total' => $total,
        ];
    }
}
