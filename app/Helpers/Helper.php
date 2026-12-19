<?php

use App\Models\M_Branch;
use App\Models\M_CustomerDocument;
use App\Models\M_DeuteronomyTransactionLog;
use App\Models\M_TransactionLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

if (!function_exists('checkDateIfNull')) {
    function checkDateIfNull($param)
    {
        return $param == null ? null : date('Y-m-d', strtotime($param));
    }
}

if (!function_exists('compareData')) {
    function compareData($modelName, $id, $newData, $request)
    {
        $dataOLD = $modelName::find($id);

        if (!$dataOLD) {
            return [];
        }

        $differences = [];

        $excludeKeys = ['updated_by', 'updated_at', 'mod_user', 'mod_date'];

        foreach ($newData as $key => $value) {

            if (in_array(strtolower($key), $excludeKeys)) {
                continue;
            }

            if ($dataOLD->$key != $value) {
                $differences[$key] = $value;
            }
        }

        if (!empty($differences)) {
            foreach ($differences as $key => $newValue) {
                $dataLog = [
                    'id' => Uuid::uuid7()->toString(),
                    'table_name' => $dataOLD->getTable(),
                    'table_id' => $id,
                    'field_name' => $key,
                    'old_value' => $dataOLD[$key],
                    'new_value' => $newValue,
                    'altered_by' => $request->user()->id ?? 0,
                    'altered_time' => Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s')
                ];

                M_TransactionLog::create($dataLog);
            }
        }
    }
}

if (!function_exists('generateCode')) {
    function generateCode($request, $table, $column)
    {
        $branchId = $request->user()->branch_id;
        $branch = M_Branch::find($branchId);

        if (!$branch) {
            throw new Exception("Cabang tidak ditemukan.");
        }

        $branchCodeNumber = $branch->CODE_NUMBER;

        $latestRecord = DB::table($table)
            ->select($column)
            ->where($column, 'like', '%' . $branchCodeNumber . '%')
            ->orderByRaw("CAST(SUBSTRING($column, -5) AS UNSIGNED) DESC")
            ->first();

        $lastSequence = $latestRecord
            ? (int) substr($latestRecord->$column, -5) + 1
            : 1;

        $currentDate = Carbon::now('Asia/Jakarta');
        $year = $currentDate->format('y');
        $month = $currentDate->format('m');

        return sprintf("%s%s%s%05d", $branchCodeNumber, $year, $month, $lastSequence);
    }
}

if (!function_exists('generateCodePrefix')) {
    function generateCodePrefix($request, $table, $column, $prefix)
    {
        // Get the branch ID and find the branch
        $branchId = $request->user()->branch_id;
        $branch = M_Branch::findOrFail($branchId);
        $branchCodeNumber = $branch->CODE_NUMBER;

        // Handle null prefix with a default empty string
        $prefix = $prefix ?? '';

        // Calculate total prefix length including hyphen
        $prefixWithHyphen = $prefix . '-';

        // Query to find the latest record, ensuring proper numerical sorting
        $latestRecord = DB::table($table)
            ->select($column)
            ->where($column, 'like', '%' . $branchCodeNumber . '%')
            ->orderByRaw("CAST(SUBSTRING($column, -5) AS UNSIGNED) DESC")
            ->first();

        // Extract last sequence dynamically based on calculated prefix length
        $lastSequence = $latestRecord
            ? (int) substr($latestRecord->$column, -5) + 1
            : 1;

        // Current date
        $year = date('y');
        $month = date('m');

        // Generate and return the code
        return sprintf("%s%s%s%s%05d", $prefixWithHyphen, $branchCodeNumber, $year, $month, $lastSequence);
    }
}

if (!function_exists('generateCodeJaminan')) {
    function generateCodeJaminan($request, $table, $column, $prefix)
    {
        static $counter = 0;  // Static variable to maintain count between function calls

        $branchId = $request->user()->branch_id;
        $branch = M_Branch::findOrFail($branchId);
        $branchCodeNumber = $branch->CODE_NUMBER;

        // Handle null prefix with a default empty string
        $prefix = $prefix ?? '';

        // Calculate total prefix length including hyphen
        $prefixWithHyphen = $prefix ? $prefix . '-' : '';

        if ($counter === 0) {
            // Only query the database for the first call
            $latestRecord = DB::table($table)
                ->select($column)
                ->where($column, 'like', '%' . $branchCodeNumber . '%')
                ->orderByRaw("CAST(SUBSTRING($column, -5) AS UNSIGNED) DESC")
                ->first();

            // Extract last sequence dynamically based on calculated prefix length
            $lastSequence = $latestRecord
                ? (int) substr($latestRecord->$column, -5)
                : 0;

            $counter = $lastSequence;
        }

        // Increment counter for each call
        $counter++;

        // Current year and month with leading zeroes for consistent length
        $year = date('y');  // Two digits of the current year
        $month = date('m'); // Two digits of the current month

        // Format the code: prefix, branch code, year, month, and sequence
        $newCode = sprintf("%s%s%s%s%05d", $prefixWithHyphen, $branchCodeNumber, $year, $month, $counter);

        return $newCode;
    }
}

if (!function_exists('generateCodeKwitansi')) {
    function generateCodeKwitansi($request, $table, $column, $prefix)
    {
        $branchId = $request->input('CABANG', $request->input('cabang')) ?? $request->user()->branch_id;
        $branch = M_Branch::findOrFail($branchId);
        $branchCodeNumber = (string) $branch->CODE_NUMBER;

        $prefix = $prefix ?? '';
        $prefixWithHyphen = $prefix . '-';
        $lastSequence = null;

        if (\Illuminate\Support\Facades\Schema::hasTable('kwitansi_sequences')) {
            $seqRow = DB::table('kwitansi_sequences')
                ->where('table_name', $table)
                ->where('branch_code_number', $branchCodeNumber)
                ->lockForUpdate()
                ->first();

            if ($seqRow) {
                $lastSequence = (int) $seqRow->last_sequence + 1;
                DB::table('kwitansi_sequences')
                    ->where('id', $seqRow->id)
                    ->update([
                        'last_sequence' => $lastSequence,
                        'updated_at' => now(),
                    ]);
            } else {
                $latestRecord = DB::table($table)
                    ->select($column)
                    ->where($column, 'like', '%' . $branchCodeNumber . '%')
                    ->orderByRaw("CAST(SUBSTRING($column, -5) AS UNSIGNED) DESC")
                    ->first();

                $lastSequence = $latestRecord
                    ? (int) substr($latestRecord->$column, -5) + 1
                    : 1;

                DB::table('kwitansi_sequences')->insert([
                    'table_name' => $table,
                    'branch_code_number' => $branchCodeNumber,
                    'last_sequence' => $lastSequence,
                    'updated_at' => now(),
                ]);
            }
        }

        if ($lastSequence === null) {
            $latestRecord = DB::table($table)
                ->select($column)
                ->where($column, 'like', '%' . $branchCodeNumber . '%')
                ->orderByRaw("CAST(SUBSTRING($column, -5) AS UNSIGNED) DESC")
                ->first();

            $lastSequence = $latestRecord
                ? (int) substr($latestRecord->$column, -5) + 1
                : 1;
        }

        $year = date('y');
        $month = date('m');
        $uniq = $branchCodeNumber . $request->user()->id . '-';

        return sprintf("%s%s%s%s%05d", $prefixWithHyphen, $uniq, $year, $month, $lastSequence);
    }
}

if (!function_exists('generateTicketCode')) {
    function generateTicketCode(
        string $branchId,
        string $table,
        string $column,
        string $prefix = 'TCK'
    ) {
        $branchCode = M_Branch::where('id', $branchId)
            ->value('CODE_NUMBER');

        if (!$branchCode) {
            throw new \Exception('Kode cabang tidak ditemukan');
        }

        $lastNumber = DB::table($table)
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX($column, '-', -1) AS UNSIGNED)) AS last_number")
            ->value('last_number');

        $next = ((int) $lastNumber) + 1;

        return sprintf(
            '%s-%s-%07d',
            $prefix,
            $branchCode,
            $next
        );
    }
}



if (!function_exists('generateCustCode')) {
    function generateCustCode($request, $table, $column)
    {
        // Ambil data cabang berdasarkan ID cabang dari user yang sedang login
        $branch = M_Branch::find($request->user()->branch_id);

        if (!$branch) {
            throw new Exception("Cabang tidak ditemukan untuk user ID: " . $request->user()->id);
        }

        $branchCodeNumber = $branch->CODE_NUMBER;

        // Ambil record terakhir berdasarkan urutan angka 5 digit di akhir kode
        $latestRecord = DB::table($table)
            ->select($column)
            ->where($column, 'like', '%' . $branchCodeNumber . '%')
            ->orderByRaw("CAST(RIGHT($column, 5) AS UNSIGNED) DESC")
            ->first();

        // Tentukan angka urutan berikutnya
        $lastSequence = $latestRecord
            ? ((int) substr($latestRecord->$column, -5)) + 1
            : 1;

        // Gabungkan kode cabang dengan nomor urut baru, 5 digit
        return sprintf("%s%05d", $branchCodeNumber, $lastSequence);
    }
}


if (!function_exists('angkaKeKata')) {
    function angkaKeKata($angka, $rupiah = true)
    {
        $angka = abs($angka);
        $kata = array("", "satu", "dua", "tiga", "empat", "lima", "enam", "tujuh", "delapan", "sembilan", "sepuluh", "sebelas");
        $hasil = "";

        if ($angka < 12) {
            $hasil = " " . $kata[$angka];
        } else if ($angka < 20) {
            $hasil = angkaKeKata($angka - 10) . " belas";
        } else if ($angka < 100) {
            $hasil = angkaKeKata(floor($angka / 10)) . " puluh" . angkaKeKata($angka % 10);
        } else if ($angka < 200) {
            $hasil = " seratus" . angkaKeKata($angka - 100);
        } else if ($angka < 1000) {
            $hasil = angkaKeKata(floor($angka / 100)) . " ratus" . angkaKeKata($angka % 100);
        } else if ($angka < 2000) {
            $hasil = " seribu" . angkaKeKata($angka - 1000);
        } else if ($angka < 1000000) {
            $hasil = angkaKeKata(floor($angka / 1000)) . " ribu" . angkaKeKata($angka % 1000);
        } else if ($angka < 1000000000) {
            $hasil = angkaKeKata(floor($angka / 1000000)) . " juta" . angkaKeKata($angka % 1000000);
        } else if ($angka < 1000000000000) {
            $hasil = angkaKeKata(floor($angka / 1000000000)) . " milyar" . angkaKeKata($angka % 1000000000);
        } else if ($angka < 1000000000000000) {
            $hasil = angkaKeKata(floor($angka / 1000000000000)) . " triliun" . angkaKeKata($angka % 1000000000000);
        }

        if ($rupiah) {
            $final_result = str_replace("rupiah", "", $hasil) . " rupiah";
            $cleaned = preg_replace('/\s+/', ' ', $final_result);
        } else {
            $final_result = str_replace("rupiah", "", $hasil);
            $cleaned = preg_replace('/\s+/', ' ', $final_result);
        }

        return $cleaned;
    }
}

// if (!function_exists('calculateRate')) {
//     function calculateRate($nprest, $vlrparc, $vp, $guess = 0.25) {
//         $maxit = 100;
//         $precision = 14;
//         $guess = round($guess,$precision);
//         for ($i=0 ; $i<$maxit ; $i++) {
//             $divdnd = $vlrparc - ( $vlrparc * (pow(1 + $guess , -$nprest)) ) - ($vp * $guess);
//             $divisor = $nprest * $vlrparc * pow(1 + $guess , (-$nprest - 1)) - $vp;
//             $newguess = $guess - ( $divdnd / $divisor );
//             $newguess = round($newguess, $precision);
//             if ($newguess == $guess) {
//                 return $newguess;
//             } else {
//                 $guess = $newguess;
//             }
//         }
//         return null;
//     }
// }

function add_months($date_str, $months)
{
    $date = explode('-', $date_str);
    $year = $date[0];
    $month = $date[1];
    $day = $date[2];

    $new_month = $month + $months;
    $new_year = $year + floor($new_month / 12);
    $new_month = $new_month % 12;
    if ($new_month == 0) {
        $new_month = 12;
        $new_year--;
    }

    if (!checkdate($new_month, $day, $new_year)) {
        $lastDay = date('t', mktime(0, 0, 0, $new_month, 1, $new_year));
        return sprintf("%04d-%02d-%02d", $new_year, $new_month, $lastDay);
    } else {
        return sprintf("%04d-%02d-%02d", $new_year, $new_month, $day);
    }
}


if (!function_exists('bilangan')) {
    function bilanganCreditFormat($principal, $currency = true)
    {

        if ($currency) {
            $formattedNumber = 'Rp. ' . number_format($principal);
            $principalInWords = strtoupper(angkaKeKata(round($principal, 2)));
        } else {
            $formattedNumber = number_format($principal);
            $principalInWords = strtoupper(angkaKeKata(round($principal, 2), false));
        }

        $formattedPrincipal = $formattedNumber . ' (' . $principalInWords . ')';
        return str_replace(' ( ', ' (', $formattedPrincipal);
    }
}

if (!function_exists('bilangan')) {
    function bilangan($principal, $currency = true)
    {
        // Bersihkan jika input string ada Rp, titik, koma, spasi
        $principal = str_replace(['Rp', '.', ',', ' '], '', $principal);

        // Kalau kosong atau bukan angka, set default 0
        if (!is_numeric($principal)) {
            $principal = 0;
        }

        // Paksa jadi float
        $principal = (float) $principal;

        if ($currency) {
            $formattedNumber = 'Rp. ' . number_format($principal, 0, ',', '.');
            $principalInWords = strtoupper(angkaKeKata($principal));
        } else {
            $formattedNumber = number_format($principal, 0, ',', '.');
            $principalInWords = strtoupper(angkaKeKata($principal, false));
        }

        return $formattedNumber . ' (' . $principalInWords . ')';
    }
}


if (!function_exists('converttodecimal')) {
    function converttodecimal($number)
    {
        return floatval(str_replace(',', '',  $number));
    }
}

// if (!function_exists('excelRate')) {
//     function excelRate($nper, $pmt, $pv, $fv = 0, $type = 0, $guess = 0.1)
//     {
//         $tolerance = 1.0e-15; // Toleransi tinggi untuk presisi
//         $maxIterations = 500;

//         if ($nper <= 0) {
//             return false;
//         }

//         $rate = $guess;
//         for ($i = 0; $i < $maxIterations; $i++) {
//             $f = calculateRateEquation($rate, $nper, $pmt, $pv, $fv, $type);
//             $df = calculateRateDerivative($rate, $nper, $pmt, $pv, $fv, $type);

//             if (abs($df) < $tolerance) {
//                 return false;
//             }

//             $newRate = $rate - $f / $df;

//             // Cek konvergensi
//             if (abs($newRate - $rate) < $tolerance) {
//                 return ceilToPrecision($newRate, 10);
//             }

//             $rate = $newRate;
//         }

//         return false;
//     }
// }

// if (!function_exists('calculateRateEquation')) {
//     function calculateRateEquation($rate, $nper, $pmt, $pv, $fv, $type)
//     {
//         if (abs($rate) < 1e-15) {
//             return $pv + $pmt * $nper + $fv;
//         }

//         $pow = pow(1 + $rate, $nper);
//         return $pv * $pow
//             + $pmt * (1 + $rate * $type) * (($pow - 1) / $rate)
//             + $fv;
//     }
// }

// if (!function_exists('calculateRateDerivative')) {
//     function calculateRateDerivative($rate, $nper, $pmt, $pv, $fv, $type)
//     {
//         if (abs($rate) < 1e-15) {
//             return $pv * $nper + $pmt * $nper * $type;
//         }

//         $pow1 = pow(1 + $rate, $nper - 1);
//         $pow2 = pow(1 + $rate, $nper);

//         return $pv * $nper * $pow1
//             + $pmt * $type * $nper * (1 + $rate)
//             + $pmt * ($nper * $pow1 - (($pow2 - 1) / ($rate * $rate)));
//     }
// }

// if (!function_exists('ceilToPrecision')) {
//     function ceilToPrecision($number, $precision)
//     {
//         $factor = pow(10, $precision);
//         return round($number * $factor) / $factor;
//     }
// }

if (!function_exists('getCustomerDocument')) {
    function getCustomerDocument($cust_id, $param)
    {
        $param = implode(',', array_map(function ($type) {
            return "'" . addslashes($type) . "'"; // Escape each type
        }, $param));

        $documents = DB::select(
            "   SELECT *
                FROM customer_document AS csd
                WHERE (TYPE, TIMESTAMP) IN (
                    SELECT TYPE, MAX(TIMESTAMP)
                    FROM customer_document
                    WHERE `TYPE` IN ($param)
                        AND CUSTOMER_ID = '$cust_id'
                    GROUP BY TYPE
                )
                ORDER BY TIMESTAMP DESC"
        );

        return $documents;
    }
}

if (!function_exists('parseDate')) {
    function parseDatetoYMD($date)
    {
        $dateTime = DateTime::createFromFormat('Y-m-d', $date);
        $formattedDate = $dateTime->format('Y-m-d');

        return $formattedDate;
    }
}

if (!function_exists('setPaymentDate')) {
    function setPaymentDate($setDate, $monthIncrement = 1)
    {
        // Convert the input date to a timestamp
        $timestamp = strtotime($setDate);

        // Get the day of the month from the input date
        $dayOfMonth = date('d', $timestamp);

        // If the day is between 26 and 31, set the date to the 1st of the next month
        if ($dayOfMonth >= 26) {
            $timestamp = strtotime("first day of next month", $timestamp);
        }

        // Increment the month by the specified amount
        $newDate = strtotime("+$monthIncrement month", $timestamp);

        // Get the last day of the new month
        $newMonthLastDay = date('t', $newDate);
        // Get the current day of the new date
        $newDateDay = date('d', $newDate);

        // If the day of the new date is greater than the last day of the new month, set it to the last day of that month
        if ($newDateDay > $newMonthLastDay) {
            $newDate = strtotime("last day of this month", $newDate);
        }

        // Return the formatted date
        return date('Y-m-d', $newDate);
    }
}

if (!function_exists('getLastAttachment')) {
    function getLastAttachment($survey_id, $data, $header_id = null)
    {
        $query = DB::table('cr_survey_document as csd')
            ->whereIn(DB::raw('(TYPE, TIMEMILISECOND)'), function ($subquery) use ($survey_id, $data, $header_id) {
                $subquery->select(DB::raw('TYPE, MAX(TIMEMILISECOND)'))
                    ->from('cr_survey_document')
                    ->whereIn('TYPE', $data)
                    ->where('CR_SURVEY_ID', $survey_id);

                if ($header_id !== null) {
                    $subquery->where('COUNTER_ID', $header_id);
                }

                $subquery->groupBy('TYPE');
            })
            ->orderBy('TIMEMILISECOND', 'DESC');

        return $query->get();
    }
}

if (!function_exists('calculateArrears')) {
    function calculateArrears($installment, $date)
    {
        $getInstallment  = floatval($installment);
        $setArrearsPercentage = 0.005;
        $currentDate = date('Y-m-d');
        $daysDiff = (strtotime($currentDate) - strtotime($date)) / (60 * 60 * 24);

        $resValue = $getInstallment * ($daysDiff * $setArrearsPercentage);

        return $resValue;
    }
}

if (!function_exists('checkPosition')) {
    function checkPosition($request)
    {
        $getCurrentPosition = $request->user()->position;

        $setPositionAvailable  = ['mcf', 'kolektor'];
        $checkposition = in_array(strtolower($getCurrentPosition), $setPositionAvailable);

        return $checkposition;
    }
}
