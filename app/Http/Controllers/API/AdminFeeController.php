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
    private const MUSIMAN_LABEL_MAP = [6 => 3, 12 => 6, 18 => 12, 24 => 18];
    private const MUSIMAN_INSTALLMENT_MAP = [6 => 1, 12 => 1, 18 => 2, 24 => 3];
    private const MUSIMAN_DB_TENOR_MAP = [3 => 6, 6 => 12, 12 => 18, 18 => 24];

    public function __construct(
        protected ExceptionHandling $log,
        protected S_BungaMenurunFee $s_bungaMenurunFee,
        protected R_MsRateRanges $rateRanges
    ) {}

    public function fee_survey(Request $request)
    {
        try {
            $plafond = (float) $request->plafond;
            $angsuranType = strtolower((string) $request->jenis_angsuran);

            if ($plafond <= 0) {
                throw new Exception("Plafond wajib diisi dan harus lebih dari 0", 422);
            }

            if (!in_array($angsuranType, ['bulanan', 'musiman'], true)) {
                return response()->json($this->buildArrayBungaMenurun([
                    'returnSingle' => false,
                    'plafond' => $request->plafond,
                ]), 200);
            }

            $range = $this->rateRanges->findTotalAdmin($angsuranType, $plafond)->first();

            if (!$range) {
                throw new Exception("Data Not Found", 404);
            }

            $struktur = [];
            foreach ($range->schemes as $scheme) {
                $struktur["tenor_{$scheme->tenor}"] = $this->formatSchemeResult($scheme, $angsuranType, $plafond);
            }

            return response()->json($this->rangeHeader($range) + $struktur, 200);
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

            if ($angsuranType === 'bunga_menurun') {
                return response()->json($this->buildArrayBungaMenurun([
                    'returnSingle' => true,
                    'plafond' => $request->plafond,
                ]), 200);
            }

            if (!in_array($angsuranType, ['bulanan', 'musiman'], true)) {
                throw new Exception("Jenis angsuran tidak valid", 422);
            }

            if ($plafond <= 0) {
                throw new Exception("Plafond wajib diisi dan harus lebih dari 0", 422);
            }

            $tenorDb = $angsuranType === 'musiman'
                ? (self::MUSIMAN_DB_TENOR_MAP[$tenor] ?? $tenor)
                : $tenor;

            $range = $this->rateRanges->findTotalAdmin($angsuranType, $plafond, $tenorDb)->first();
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
        $total = (float) ($scheme->total_admin ?? 0);
        $suku = (float) $scheme->bunga;

        $hitung = $angsuranType === 'musiman'
            ? $this->hitungMusiman($tenor, $suku, $total, $plafond)
            : $this->hitungBulanan($tenor, $suku, $total, $plafond);

        return [
            'tenor' => (int) ($hitung['tenor'] ?? $tenor),
            'total_admin' => $total,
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

        return $this->hasilAkhir($tenor, $this->angsuranDariSuku($pokok, $flatRate, $tenor), $pokok, $total);
    }

    private function hitungMusiman(int $tenor, float $suku, float $total, float $plafond): array
    {
        if ($tenor <= 0 || $suku <= 0) {
            return $this->hasilKosong($suku, $total);
        }

        $label = self::MUSIMAN_LABEL_MAP[$tenor] ?? $tenor;
        $jumlah = self::MUSIMAN_INSTALLMENT_MAP[$tenor] ?? max(1, (int) floor($tenor / 6));
        $pokok = $plafond + $total;

        return ['tenor' => $label] + $this->hasilAkhir($jumlah, $this->angsuranDariSuku($pokok, $suku, $jumlah), $pokok, $total);
    }

    private function flatRateFromEff(float $effRate, int $n): float
    {
        if ($n <= 1) {
            return $effRate;
        }

        $monthlyRate = ($effRate / 100) / 12;

        return (($n * $monthlyRate / (1 - pow(1 + $monthlyRate, -$n))) - 1) * (12 / $n) * 100;
    }

    private function angsuranDariSuku(float $pokok, float $suku, int $n): float
    {
        $angsuran = $pokok * (1 / $n + $suku / 1200);

        return ceil(round($angsuran, 2) / 1000) * 1000;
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
