<?php

namespace App\Http\Report\Listban;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class R_Listban
{
    public function hasSnapshot(string $periode): bool
    {
        return M_ListbanSnapshot::where('periode', $periode)->exists();
    }

    public function getFromSnapshot(
        string $periode,
        ?string $branchId,
        bool $isHO,
        bool $filterArrCount,
        array $allowedCycles
    ): array {
        $query = M_ListbanSnapshot::query()
            ->select('payload')
            ->where('periode', $periode);

        if ($filterArrCount) {
            $query->where('arr_count', '<=', 8);
        }

        if (!$isHO) {
            $query->where('branch_id', (string) $branchId);
            if (!empty($allowedCycles)) {
                $query->whereIn('cycle_awal', $allowedCycles);
            }
        } elseif (!empty($branchId) && !in_array($branchId, ['SEMUA CABANG', '8593fd4e-b54e-11ef-97d5-bc24112eb731', 'semua'], true)) {
            $query->where('branch_id', (string) $branchId);
        }

        $query->orderBy('branch_name')->orderBy('credit_created_at');

        return $query->get()->pluck('payload')->values()->all();
    }

    public function rebuildPeriod(string $periode, ?string $loanNumber = null): int
    {
        $now = Carbon::now('Asia/Jakarta');
        $isCurrentPeriod = $now->format('mY') === $periode;
        $yearUsed = $this->resolveLogYear($periode, $now);

        $rows = $this->fetchSourceRows($periode, $yearUsed, $isCurrentPeriod, $loanNumber);
        if (empty($rows)) {
            if ($loanNumber !== null) {
                M_ListbanSnapshot::where('periode', $periode)
                    ->where('no_kontrak', (string) $loanNumber)
                    ->delete();
            }
            return 0;
        }

        $usersMap = User::pluck('fullname', 'id')->all();
        $timestamp = Carbon::now('Asia/Jakarta');
        $upsertRows = [];

        foreach ($rows as $row) {
            $formatted = $this->formatRow($row, $isCurrentPeriod, $usersMap);
            $upsertRows[] = [
                'id' => Uuid::uuid7()->toString(),
                'periode' => $periode,
                'branch_id' => (string) ($row->BRANCH_ID ?? ''),
                'no_kontrak' => (string) ($row->NO_KONTRAK ?? ''),
                'arr_count' => (int) ($row->ARR_COUNT ?? 0),
                'cycle_awal' => (string) ($row->CYCLE_AWAL ?? ''),
                'branch_name' => (string) ($row->NAMA_CABANG ?? ''),
                'credit_created_at' => $row->TGL_BOOKING ?? null,
                'payload' => json_encode($formatted, JSON_UNESCAPED_UNICODE),
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        if ($loanNumber === null) {
            M_ListbanSnapshot::where('periode', $periode)->delete();
        }

        foreach (array_chunk($upsertRows, 500) as $chunk) {
            M_ListbanSnapshot::upsert(
                $chunk,
                ['periode', 'no_kontrak'],
                [
                    'branch_id',
                    'arr_count',
                    'cycle_awal',
                    'branch_name',
                    'credit_created_at',
                    'payload',
                    'updated_at',
                ]
            );
        }

        return count($upsertRows);
    }

    protected function resolveLogYear(string $periode, Carbon $now): int
    {
        $yearFromPayload = (int) substr($periode, -4);
        return $now->year === $yearFromPayload ? $now->year : $yearFromPayload;
    }

    protected function fetchSourceRows(string $dateFrom, int $yearUsed, bool $isCurrentPeriod, ?string $loanNumber): array
    {
        $loanFilter = $loanNumber !== null ? ' AND cl.LOAN_NUMBER = ?' : '';
        $bindings = $loanNumber !== null ? [$loanNumber] : [];

        if ($isCurrentPeriod) {
            $sql = $this->buildCurrentQuery($dateFrom, $loanFilter);
        } else {
            $sql = $this->buildHistoryQuery($dateFrom, $yearUsed, $loanFilter);
        }

        return DB::select($sql, $bindings);
    }

    protected function buildCurrentQuery(string $dateFrom, string $loanFilter): string
    {
        return "
            SELECT
                cl.BRANCH AS BRANCH_ID,
                COALESCE(st.arr_count, 0) AS ARR_COUNT,
                CONCAT(b.CODE, '-', b.CODE_NUMBER) AS KODE,
                b.NAME AS NAMA_CABANG,
                cl.LOAN_NUMBER AS NO_KONTRAK,
                c.NAME AS NAMA_PELANGGAN,
                cl.CREATED_AT AS TGL_BOOKING,
                cl.OD,
                '' AS UB,
                NULL AS PLATFORM,
                CONCAT(
                    IFNULL(c.INS_ADDRESS, ''),
                    IF(c.INS_RT IS NOT NULL AND c.INS_RT <> '', CONCAT(' RT ', LPAD(c.INS_RT, 3, '0')), ''),
                    IF(c.INS_RW IS NOT NULL AND c.INS_RW <> '', CONCAT(' RW ', LPAD(c.INS_RW, 3, '0')), ''),
                    IF(c.INS_KELURAHAN IS NOT NULL AND c.INS_KELURAHAN <> '', CONCAT(' Kel. ', c.INS_KELURAHAN), ''),
                    IF(c.INS_KECAMATAN IS NOT NULL AND c.INS_KECAMATAN <> '', CONCAT(' Kec. ', c.INS_KECAMATAN), ''),
                    IF(c.INS_CITY IS NOT NULL AND c.INS_CITY <> '', CONCAT(' ', c.INS_CITY), ''),
                    IF(c.INS_ZIP_CODE IS NOT NULL AND c.INS_ZIP_CODE <> '', CONCAT(' Kode Pos ', c.INS_ZIP_CODE), '')
                ) AS ALAMAT_TAGIH,
                c.INS_KECAMATAN AS KODE_POST,
                c.INS_KELURAHAN AS SUB_ZIP,
                c.PHONE_HOUSE AS NO_TELP,
                c.PHONE_PERSONAL AS NO_HP,
                c.PHONE_PERSONAL AS NO_HP2,
                c.OCCUPATION AS PEKERJAAN,
                CONCAT(COALESCE(co.REF_PELANGGAN, ''), ' ', COALESCE(co.REF_PELANGGAN_OTHER, '')) AS supplier,
                COALESCE(u.fullname, cl.mcf_id) AS SURVEYOR,
                COALESCE(co.SURVEY_NOTE, osn.SURVEY_NOTE) AS CATT_SURVEY,
                REPLACE(FORMAT(cl.PCPL_ORI, 0), ',', '') AS PKK_HUTANG,
                cl.PERIOD AS JUMLAH_ANGSURAN,
                REPLACE(FORMAT(cl.PERIOD / cl.INSTALLMENT_COUNT, 0), ',', '') AS JARAK_ANGSURAN,
                cl.INSTALLMENT_COUNT AS PERIOD,
                REPLACE(FORMAT(CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN cl.PCPL_ORI ELSE st.init_pcpl END, 0), ',', '') AS OUTSTANDING,
                REPLACE(FORMAT(CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN cl.INTRST_ORI ELSE st.init_int END, 0), ',', '') AS OS_BUNGA,
                GREATEST(0, COALESCE(DATEDIFF(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN en.first_installment ELSE COALESCE(st.first_arr, en.first_arr) END), 0)) AS OVERDUE_AWAL,
                REPLACE(FORMAT(COALESCE(st.arr_pcpl, 0), 0), ',', '') AS AMBC_PKK_AWAL,
                REPLACE(FORMAT(COALESCE(st.arr_int, 0), 0), ',', '') AS AMBC_BNG_AWAL,
                REPLACE(FORMAT(COALESCE(st.arr_pcpl, 0) + COALESCE(st.arr_int, 0), 0), ',', '') AS AMBC_TOTAL_AWAL,
                CONCAT('C', CASE
                    WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN 'N'
                    WHEN cl.STATUS_REC = 'RP' AND py.ID IS NULL AND DATE_FORMAT(col.SITA_AT, '%m%Y') <> '{$dateFrom}' THEN 'L'
                    WHEN REPLACE(FORMAT(CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN (cl.PCPL_ORI + cl.INTRST_ORI) ELSE (st.init_pcpl + st.init_int) END, 0), ',', '') = 0 THEN 'L'
                    WHEN CASE WHEN (cl.INSTALLMENT_COUNT / cl.PERIOD) = 1 THEN 'REGULER' ELSE 'MUSIMAN' END = 'MUSIMAN'
                        AND DATE_FORMAT(st.first_arr, '%m%Y') = DATE_FORMAT(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 1 MONTH), '%m%Y') THEN 'N'
                    WHEN st.first_arr >= DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 2 MONTH) THEN 'N'
                    WHEN st.first_arr > DATE_ADD(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 1 MONTH), INTERVAL -1 DAY)
                        AND CASE WHEN (cl.INSTALLMENT_COUNT / cl.PERIOD) = 1 THEN 'REGULER' ELSE 'MUSIMAN' END = 'REGULER' THEN 'M'
                    WHEN st.arr_count > 8 THEN 'X'
                    ELSE st.arr_count
                END) AS CYCLE_AWAL,
                cl.STATUS_REC,
                kjg.kunj_terakhir AS STATUS_BEBAN,
                CASE WHEN cl.CREDIT_TYPE = 'bulanan' THEN 'reguler' ELSE cl.CREDIT_TYPE END AS pola_bayar,
                REPLACE(FORMAT(COALESCE(en.init_pcpl, 0), 0), ',', '') AS OS_PKK_AKHIR,
                REPLACE(FORMAT(COALESCE(en.init_int, 0), 0), ',', '') AS OS_BNG_AKHIR,
                GREATEST(0, COALESCE(DATEDIFF(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 1 MONTH), en.first_arr), 0)) AS OVERDUE_AKHIR,
                cl.INSTALLMENT,
                CASE
                    WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN 1
                    WHEN COALESCE(st.first_arr, en.first_arr) IS NULL THEN ''
                    ELSE COALESCE(st.last_inst, en.last_inst)
                END AS LAST_INST,
                ca.INSTALLMENT_TYPE AS tipe,
                CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN en.first_installment ELSE COALESCE(st.first_arr, en.first_arr) END AS F_ARR_CR_SCHEDL,
                en.first_arr AS curr_arr,
                py.last_pay AS LAST_PAY,
                k.KOLEKTOR AS COLLECTOR,
                py.payment_method AS cara_bayar,
                REPLACE(FORMAT(COALESCE(en.arr_pcpl, 0), 0), ',', '') AS AMBC_PKK_AKHIR,
                REPLACE(FORMAT(COALESCE(en.arr_int, 0), 0), ',', '') AS AMBC_BNG_AKHIR,
                REPLACE(FORMAT(COALESCE(en.arr_pcpl, 0) + COALESCE(en.arr_int, 0), 0), ',', '') AS AMBC_TOTAL_AKHIR,
                REPLACE(FORMAT(COALESCE(py.this_pcpl, 0), 0), ',', '') AS AC_PKK,
                REPLACE(FORMAT(COALESCE(py.this_int, 0), 0), ',', '') AS AC_BNG_MRG,
                REPLACE(FORMAT(COALESCE(py.this_cash, 0), 0), ',', '') AS AC_TOTAL,
                CONCAT('C', CASE
                    WHEN cl.STATUS <> 'A' THEN 'L'
                    WHEN REPLACE(FORMAT(CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN (cl.PCPL_ORI + cl.INTRST_ORI) ELSE (en.init_pcpl + en.init_int) END, 0), ',', '') = 0 THEN 'L'
                    WHEN CASE WHEN (cl.INSTALLMENT_COUNT / cl.PERIOD) = 1 THEN 'REGULER' ELSE 'MUSIMAN' END = 'MUSIMAN'
                        AND DATE_FORMAT(en.first_arr, '%m%Y') = DATE_FORMAT(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 2 MONTH), '%m%Y') THEN 'N'
                    WHEN en.first_arr >= DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 3 MONTH) THEN 'N'
                    WHEN en.first_arr > DATE_ADD(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 2 MONTH), INTERVAL -1 DAY)
                        AND CASE WHEN (cl.INSTALLMENT_COUNT / cl.PERIOD) = 1 THEN 'REGULER' ELSE 'MUSIMAN' END = 'REGULER' THEN 'M'
                    WHEN en.arr_count > 8 THEN 'X'
                    ELSE en.arr_count
                END) AS CYCLE_AKHIR,
                CASE WHEN cl.CREDIT_TYPE = 'bulanan' THEN 'reguler' ELSE cl.CREDIT_TYPE END AS pola_bayar_akhir,
                col.COL_TYPE AS jenis_jaminan,
                col.COLLATERAL,
                col.POLICE_NUMBER,
                col.ENGINE_NUMBER,
                col.CHASIS_NUMBER,
                col.PRODUCTION_YEAR,
                REPLACE(FORMAT(cl.PCPL_ORI - cl.TOTAL_ADMIN, 0), ',', '') AS NILAI_PINJAMAN,
                REPLACE(FORMAT(cl.TOTAL_ADMIN, 0), ',', '') AS TOTAL_ADMIN,
                cl.CUST_CODE
            FROM credit cl
            INNER JOIN branch b ON CAST(b.ID AS CHAR) = CAST(cl.BRANCH AS CHAR)
            LEFT JOIN customer c ON CAST(c.CUST_CODE AS CHAR) = CAST(cl.CUST_CODE AS CHAR)
            LEFT JOIN users u ON CAST(u.ID AS CHAR) = CAST(cl.MCF_ID AS CHAR)
            LEFT JOIN cr_application ca ON CAST(ca.ORDER_NUMBER AS CHAR) = CAST(cl.ORDER_NUMBER AS CHAR)
            LEFT JOIN cr_order co ON CAST(co.APPLICATION_ID AS CHAR) = CAST(ca.ID AS CHAR)
            LEFT JOIN (
                SELECT LOAN_NUMBER, KOLEKTOR
                FROM kolektor
                WHERE DATE_FORMAT(BACK_DATE, '%m%Y') = '{$dateFrom}'
            ) k ON CAST(k.LOAN_NUMBER AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
            LEFT JOIN temp_lis_03C col ON CAST(col.CR_CREDIT_ID AS CHAR) = CAST(cl.ID AS CHAR)
            LEFT JOIN temp_lis_01C st
                ON CAST(st.loan_number AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
                AND st.type = DATE_FORMAT(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL -1 DAY), '%d%m%Y')
            LEFT JOIN temp_lis_01C en
                ON CAST(en.loan_number AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
                AND en.type = DATE_FORMAT(NOW(), '%d%m%Y')
            LEFT JOIN temp_lis_02C py ON CAST(py.loan_num AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
            LEFT JOIN old_survey_note osn ON CAST(osn.loan_number AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
            LEFT JOIN (
                SELECT cd.CREDIT_ID, GROUP_CONCAT(DISTINCT csl.DESCRIPTION) AS kunj_terakhir
                FROM cl_survey_logs csl
                INNER JOIN cl_deploy cd ON cd.NO_SURAT = csl.REFERENCE_ID
                WHERE (cd.CREDIT_ID, csl.CREATED_AT) IN (
                    SELECT cd.CREDIT_ID, MAX(csl.CREATED_AT)
                    FROM cl_survey_logs csl
                    INNER JOIN cl_deploy cd ON cd.NO_SURAT = csl.REFERENCE_ID
                    GROUP BY cd.CREDIT_ID
                )
                GROUP BY cd.CREDIT_ID
            ) kjg ON kjg.CREDIT_ID = cl.ID
            WHERE (
                cl.STATUS = 'A'
                OR (cl.STATUS_REC = 'RP' AND COALESCE(cl.mod_user, '') <> 'exclude jaminan' AND CAST(cl.LOAN_NUMBER AS CHAR) NOT IN (SELECT CAST(pp.LOAN_NUM AS CHAR) FROM payment pp WHERE pp.ACC_KEY = 'JUAL UNIT'))
                OR (CAST(cl.LOAN_NUMBER AS CHAR) IN (SELECT CAST(loan_num AS CHAR) FROM temp_lis_02C))
            )
            {$loanFilter}
            ORDER BY b.NAME, cl.CREATED_AT ASC
        ";
    }

    protected function buildHistoryQuery(string $dateFrom, int $yearUsed, string $loanFilter): string
    {
        return "
            SELECT
                cl.BRANCH AS BRANCH_ID,
                COALESCE(st.arr_count, 0) AS ARR_COUNT,
                CONCAT(b.CODE, '-', b.CODE_NUMBER) AS KODE,
                b.NAME AS NAMA_CABANG,
                cl.LOAN_NUMBER AS NO_KONTRAK,
                c.NAME AS NAMA_PELANGGAN,
                cl.CREATED_AT AS TGL_BOOKING,
                NULL AS OD,
                NULL AS UB,
                NULL AS PLATFORM,
                CONCAT(
                    IFNULL(c.INS_ADDRESS, ''),
                    IF(c.INS_RT IS NOT NULL AND c.INS_RT <> '', CONCAT(' RT ', LPAD(c.INS_RT, 3, '0')), ''),
                    IF(c.INS_RW IS NOT NULL AND c.INS_RW <> '', CONCAT(' RW ', LPAD(c.INS_RW, 3, '0')), ''),
                    IF(c.INS_KELURAHAN IS NOT NULL AND c.INS_KELURAHAN <> '', CONCAT(' Kel. ', c.INS_KELURAHAN), ''),
                    IF(c.INS_KECAMATAN IS NOT NULL AND c.INS_KECAMATAN <> '', CONCAT(' Kec. ', c.INS_KECAMATAN), ''),
                    IF(c.INS_CITY IS NOT NULL AND c.INS_CITY <> '', CONCAT(' ', c.INS_CITY), ''),
                    IF(c.INS_ZIP_CODE IS NOT NULL AND c.INS_ZIP_CODE <> '', CONCAT(' Kode Pos ', c.INS_ZIP_CODE), '')
                ) AS ALAMAT_TAGIH,
                c.INS_KECAMATAN AS KODE_POST,
                c.INS_KELURAHAN AS SUB_ZIP,
                c.PHONE_HOUSE AS NO_TELP,
                c.PHONE_PERSONAL AS NO_HP,
                c.PHONE_PERSONAL AS NO_HP2,
                c.OCCUPATION AS PEKERJAAN,
                CONCAT(COALESCE(co.REF_PELANGGAN, ''), ' ', COALESCE(co.REF_PELANGGAN_OTHER, '')) AS supplier,
                COALESCE(u.fullname, cl.mcf_id) AS SURVEYOR,
                COALESCE(co.SURVEY_NOTE, osn.SURVEY_NOTE) AS CATT_SURVEY,
                REPLACE(FORMAT(cl.PCPL_ORI, 0), ',', '') AS PKK_HUTANG,
                cl.PERIOD AS JUMLAH_ANGSURAN,
                REPLACE(FORMAT(cl.PERIOD / cl.INSTALLMENT_COUNT, 0), ',', '') AS JARAK_ANGSURAN,
                cl.INSTALLMENT_COUNT AS PERIOD,
                REPLACE(FORMAT(CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN cl.PCPL_ORI ELSE st.init_pcpl END, 0), ',', '') AS OUTSTANDING,
                REPLACE(FORMAT(CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN cl.INTRST_ORI ELSE st.init_int END, 0), ',', '') AS OS_BUNGA,
                GREATEST(0, COALESCE(DATEDIFF(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN en.first_installment ELSE COALESCE(st.first_arr, en.first_arr) END), 0)) AS OVERDUE_AWAL,
                REPLACE(FORMAT(COALESCE(st.arr_pcpl, 0), 0), ',', '') AS AMBC_PKK_AWAL,
                REPLACE(FORMAT(COALESCE(st.arr_int, 0), 0), ',', '') AS AMBC_BNG_AWAL,
                REPLACE(FORMAT(COALESCE(st.arr_pcpl, 0) + COALESCE(st.arr_int, 0), 0), ',', '') AS AMBC_TOTAL_AWAL,
                CONCAT('C', CASE
                    WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN 'N'
                    WHEN cl.STATUS_REC = 'RP' AND py.ID IS NULL AND DATE_FORMAT(col.SITA_AT, '%m%Y') <> '{$dateFrom}' THEN 'L'
                    WHEN REPLACE(FORMAT(CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN (cl.PCPL_ORI + cl.INTRST_ORI) ELSE (st.init_pcpl + st.init_int) END, 0), ',', '') = 0 THEN 'L'
                    WHEN CASE WHEN (cl.INSTALLMENT_COUNT / cl.PERIOD) = 1 THEN 'REGULER' ELSE 'MUSIMAN' END = 'MUSIMAN'
                        AND DATE_FORMAT(st.first_arr, '%m%Y') = DATE_FORMAT(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 1 MONTH), '%m%Y') THEN 'N'
                    WHEN st.first_arr >= DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 2 MONTH) THEN 'N'
                    WHEN st.first_arr > DATE_ADD(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 1 MONTH), INTERVAL -1 DAY)
                        AND CASE WHEN (cl.INSTALLMENT_COUNT / cl.PERIOD) = 1 THEN 'REGULER' ELSE 'MUSIMAN' END = 'REGULER' THEN 'M'
                    WHEN st.arr_count > 8 THEN 'X'
                    ELSE st.arr_count
                END) AS CYCLE_AWAL,
                cl.STATUS_REC,
                kjg.kunj_terakhir AS STATUS_BEBAN,
                CASE WHEN cl.CREDIT_TYPE = 'bulanan' THEN 'reguler' ELSE cl.CREDIT_TYPE END AS pola_bayar,
                REPLACE(FORMAT(COALESCE(en.init_pcpl, 0), 0), ',', '') AS OS_PKK_AKHIR,
                REPLACE(FORMAT(COALESCE(en.init_int, 0), 0), ',', '') AS OS_BNG_AKHIR,
                GREATEST(0, COALESCE(DATEDIFF(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 1 MONTH), en.first_arr), 0)) AS OVERDUE_AKHIR,
                cl.INSTALLMENT,
                CASE
                    WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN 1
                    WHEN COALESCE(st.first_arr, en.first_arr) IS NULL THEN ''
                    ELSE COALESCE(st.last_inst, en.last_inst)
                END AS LAST_INST,
                ca.INSTALLMENT_TYPE AS tipe,
                CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN en.first_installment ELSE COALESCE(st.first_arr, en.first_arr) END AS F_ARR_CR_SCHEDL,
                en.first_arr AS curr_arr,
                py.last_pay AS LAST_PAY,
                k.KOLEKTOR AS COLLECTOR,
                py.payment_method AS cara_bayar,
                REPLACE(FORMAT(COALESCE(en.arr_pcpl, 0), 0), ',', '') AS AMBC_PKK_AKHIR,
                REPLACE(FORMAT(COALESCE(en.arr_int, 0), 0), ',', '') AS AMBC_BNG_AKHIR,
                REPLACE(FORMAT(COALESCE(en.arr_pcpl, 0) + COALESCE(en.arr_int, 0), 0), ',', '') AS AMBC_TOTAL_AKHIR,
                REPLACE(FORMAT(COALESCE(py.this_pcpl, 0), 0), ',', '') AS AC_PKK,
                REPLACE(FORMAT(COALESCE(py.this_int, 0), 0), ',', '') AS AC_BNG_MRG,
                REPLACE(FORMAT(COALESCE(py.this_cash, 0), 0), ',', '') AS AC_TOTAL,
                CONCAT('C', CASE
                    WHEN cl.STATUS <> 'A' THEN 'L'
                    WHEN REPLACE(FORMAT(CASE WHEN DATE_FORMAT(cl.created_at, '%m%Y') = '{$dateFrom}' THEN (cl.PCPL_ORI + cl.INTRST_ORI) ELSE (en.init_pcpl + en.init_int) END, 0), ',', '') = 0 THEN 'L'
                    WHEN CASE WHEN (cl.INSTALLMENT_COUNT / cl.PERIOD) = 1 THEN 'REGULER' ELSE 'MUSIMAN' END = 'MUSIMAN'
                        AND DATE_FORMAT(en.first_arr, '%m%Y') = DATE_FORMAT(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 2 MONTH), '%m%Y') THEN 'N'
                    WHEN en.first_arr >= DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 3 MONTH) THEN 'N'
                    WHEN en.first_arr > DATE_ADD(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 2 MONTH), INTERVAL -1 DAY)
                        AND CASE WHEN (cl.INSTALLMENT_COUNT / cl.PERIOD) = 1 THEN 'REGULER' ELSE 'MUSIMAN' END = 'REGULER' THEN 'M'
                    WHEN en.arr_count > 8 THEN 'X'
                    ELSE en.arr_count
                END) AS CYCLE_AKHIR,
                CASE WHEN cl.CREDIT_TYPE = 'bulanan' THEN 'reguler' ELSE cl.CREDIT_TYPE END AS pola_bayar_akhir,
                col.COL_TYPE AS jenis_jaminan,
                col.COLLATERAL,
                col.POLICE_NUMBER,
                col.ENGINE_NUMBER,
                col.CHASIS_NUMBER,
                col.PRODUCTION_YEAR,
                REPLACE(FORMAT(cl.PCPL_ORI - cl.TOTAL_ADMIN, 0), ',', '') AS NILAI_PINJAMAN,
                REPLACE(FORMAT(cl.TOTAL_ADMIN, 0), ',', '') AS TOTAL_ADMIN,
                cl.CUST_CODE
            FROM credit_log_{$yearUsed} cl
            INNER JOIN branch b ON CAST(b.ID AS CHAR) = CAST(cl.BRANCH AS CHAR)
            LEFT JOIN customer c ON CAST(c.CUST_CODE AS CHAR) = CAST(cl.CUST_CODE AS CHAR)
            LEFT JOIN users u ON CAST(u.ID AS CHAR) = CAST(cl.MCF_ID AS CHAR)
            LEFT JOIN (
                SELECT LOAN_NUMBER, KOLEKTOR
                FROM kolektor
                WHERE DATE_FORMAT(BACK_DATE, '%m%Y') = '{$dateFrom}'
            ) k ON CAST(k.LOAN_NUMBER AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
            LEFT JOIN cr_application ca ON CAST(ca.ORDER_NUMBER AS CHAR) = CAST(cl.ORDER_NUMBER AS CHAR)
            LEFT JOIN cr_order co ON CAST(co.APPLICATION_ID AS CHAR) = CAST(ca.ID AS CHAR)
            LEFT JOIN temp_lis_03 col ON CAST(col.LOAN_NUMBER AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
            LEFT JOIN temp_lis_01 st
                ON CAST(st.loan_number AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
                AND st.type = DATE_FORMAT(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL -1 DAY), '%d%m%Y')
            LEFT JOIN temp_lis_01 en
                ON CAST(en.loan_number AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
                AND en.type = DATE_FORMAT(DATE_ADD(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 1 MONTH), INTERVAL -1 DAY), '%d%m%Y')
            LEFT JOIN temp_lis_02 py ON CAST(py.loan_num AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
            LEFT JOIN old_survey_note osn ON CAST(osn.loan_number AS CHAR) = CAST(cl.LOAN_NUMBER AS CHAR)
            LEFT JOIN (
                SELECT cd.CREDIT_ID, GROUP_CONCAT(DISTINCT csl.DESCRIPTION) AS kunj_terakhir
                FROM cl_survey_logs csl
                INNER JOIN cl_deploy cd ON cd.NO_SURAT = csl.REFERENCE_ID
                WHERE (cd.CREDIT_ID, csl.CREATED_AT) IN (
                    SELECT cd.CREDIT_ID, MAX(csl.CREATED_AT)
                    FROM cl_survey_logs csl
                    INNER JOIN cl_deploy cd ON cd.NO_SURAT = csl.REFERENCE_ID
                    GROUP BY cd.CREDIT_ID
                )
                AND csl.CREATED_AT <= DATE_ADD(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 1 MONTH), INTERVAL -1 DAY)
                GROUP BY cd.CREDIT_ID
            ) kjg ON kjg.CREDIT_ID = cl.ID
            WHERE DATE_FORMAT(cl.BACK_DATE, '%d%m%Y') = DATE_FORMAT(DATE_ADD(DATE_ADD(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), INTERVAL 1 MONTH), INTERVAL -1 DAY), '%d%m%Y')
            AND (
                cl.STATUS = 'A'
                OR (cl.STATUS_REC = 'RP' AND COALESCE(cl.mod_user, '') <> 'exclude jaminan' AND CAST(cl.LOAN_NUMBER AS CHAR) NOT IN (SELECT CAST(pp.LOAN_NUM AS CHAR) FROM payment pp WHERE pp.ACC_KEY = 'JUAL UNIT' AND pp.ENTRY_DATE <= DATE_FORMAT(STR_TO_DATE(CONCAT('01', '{$dateFrom}'), '%d%m%Y'), '%Y-%m-%d')))
                OR (CAST(cl.LOAN_NUMBER AS CHAR) IN (SELECT CAST(loan_num AS CHAR) FROM temp_lis_02))
            )
            {$loanFilter}
            ORDER BY b.NAME, cl.CREATED_AT ASC
        ";
    }

    public function formatRow(object $result, bool $useUbLogic, array $usersMap): array
    {
        $cleanDate = preg_replace('/[^\d\/\-\.]/', '', trim((string) ($result->LAST_PAY ?? '')));
        $ub = $useUbLogic ? $this->resolveUb((string) ($result->CYCLE_AWAL ?? ''), (int) ($result->OD ?? 0)) : '';
        $surveyorName = $usersMap[$result->SURVEYOR ?? ''] ?? ($result->SURVEYOR ?? '');

        return [
            'KODE CABANG' => $result->KODE ?? '',
            'NAMA CABANG' => $result->NAMA_CABANG ?? '',
            'NO KONTRAK' => is_numeric($result->NO_KONTRAK) ? (int) $result->NO_KONTRAK : ($result->NO_KONTRAK ?? ''),
            'NAMA PELANGGAN' => $result->NAMA_PELANGGAN ?? '',
            'TGL BOOKING' => !empty($result->TGL_BOOKING) ? Carbon::parse($result->TGL_BOOKING)->format('m/d/Y') : '',
            'UB' => $ub,
            'PLATFORM' => $result->PLATFORM ?? '',
            'ALAMAT TAGIH' => $result->ALAMAT_TAGIH ?? '',
            'KECAMATAN' => $result->KODE_POST ?? '',
            'KELURAHAN' => $result->SUB_ZIP ?? '',
            'NO TELP' => $result->NO_TELP ?? '',
            'NO HP1' => $result->NO_HP ?? '',
            'NO HP2' => $result->NO_HP2 ?? '',
            'PEKERJAAN' => $result->PEKERJAAN ?? '',
            'SUPPLIER' => $result->supplier ?? '',
            'SURVEYOR' => $surveyorName,
            'CATT SURVEY' => $result->CATT_SURVEY ?? '',
            'PKK HUTANG' => (int) ($result->PKK_HUTANG ?? 0),
            'JML ANGS' => $result->JUMLAH_ANGSURAN ?? '',
            'JRK ANGS' => (int) ($result->JARAK_ANGSURAN ?? 0),
            'PERIOD' => $result->PERIOD ?? '',
            'OUT PKK AWAL' => (int) ($result->OUTSTANDING ?? 0),
            'OUT BNG AWAL' => (int) ($result->OS_BUNGA ?? 0),
            'OVERDUE AWAL' => $result->OVERDUE_AWAL ?? 0,
            'AMBC PKK AWAL' => (int) ($result->AMBC_PKK_AWAL ?? 0),
            'AMBC BNG AWAL' => (int) ($result->AMBC_BNG_AWAL ?? 0),
            'AMBC TOTAL AWAL' => (int) ($result->AMBC_TOTAL_AWAL ?? 0),
            'CYCLE AWAL' => $result->CYCLE_AWAL ?? '',
            'STS KONTRAK' => $result->STATUS_REC ?? '',
            'KUNJUNGAN TERAKHIR' => $result->STATUS_BEBAN ?? '',
            'POLA BYR AWAL' => '',
            'OUTS PKK AKHIR' => (int) ($result->OS_PKK_AKHIR ?? 0),
            'OUTS BNG AKHIR' => (int) ($result->OS_BNG_AKHIR ?? 0),
            'OVERDUE AKHIR' => (int) ($result->OVERDUE_AKHIR ?? 0),
            'ANGSURAN' => (int) ($result->INSTALLMENT ?? 0),
            'ANGS KE' => (int) ($result->LAST_INST ?? 0),
            'TIPE ANGSURAN' => ($result->pola_bayar ?? '') === 'bunga_menurun'
                ? str_replace('_', ' ', $result->pola_bayar)
                : ($result->pola_bayar ?? ''),
            'JTH TEMPO AWAL' => $this->formatDateOrEmpty($result->F_ARR_CR_SCHEDL ?? ''),
            'JTH TEMPO AKHIR' => $this->formatDateOrEmpty($result->curr_arr ?? ''),
            'TGL BAYAR' => $this->formatDateOrEmpty($cleanDate),
            'KOLEKTOR' => $result->COLLECTOR ?? null,
            'CARA BYR' => $result->cara_bayar ?? null,
            'AMBC PKK_AKHIR' => (int) ($result->AMBC_PKK_AKHIR ?? 0),
            'AMBC BNG_AKHIR' => (int) ($result->AMBC_BNG_AKHIR ?? 0),
            'AMBC TOTAL_AKHIR' => (int) ($result->AMBC_TOTAL_AKHIR ?? 0),
            'AC PKK' => (int) ($result->AC_PKK ?? 0),
            'AC BNG MRG' => (int) ($result->AC_BNG_MRG ?? 0),
            'AC TOTAL' => (int) ($result->AC_TOTAL ?? 0),
            'CYCLE AKHIR' => $result->CYCLE_AKHIR ?? '',
            'POLA BYR AKHIR' => '',
            'NAMA BRG' => $result->jenis_jaminan ?? null,
            'TIPE BRG' => $result->COLLATERAL ?? '',
            'NO POL' => $result->POLICE_NUMBER ?? '',
            'NO MESIN' => $result->ENGINE_NUMBER ?? '',
            'NO RANGKA' => $result->CHASIS_NUMBER ?? '',
            'TAHUN' => (int) ($result->PRODUCTION_YEAR ?? 0),
            'NILAI PINJAMAN' => (int) ($result->NILAI_PINJAMAN ?? 0),
            'ADMIN' => (int) ($result->TOTAL_ADMIN ?? 0),
            'CUST_ID' => is_numeric($result->CUST_CODE) ? (int) $result->CUST_CODE : ($result->CUST_CODE ?? ''),
        ];
    }

    protected function resolveUb(string $cycle, int $od): string
    {
        if (in_array($cycle, ['C2', 'C3', 'C4', 'C5', 'C6', 'C7', 'C8'], true)) {
            return 'RO3';
        }
        if (in_array($cycle, ['CN', 'CM', 'C0', 'CL'], true) && $od <= 15) {
            return 'RO1';
        }
        if (in_array($cycle, ['CN', 'CM', 'C0'], true) && $od > 15) {
            return 'RO2';
        }
        if ($cycle === 'C1') {
            return 'RO2';
        }
        if ($cycle === 'CL' && $od > 15) {
            return 'RO2 - RO3';
        }

        return '';
    }

    protected function formatDateOrEmpty(mixed $value): string
    {
        $str = trim((string) ($value ?? ''));
        if ($str === '' || $str === '0' || strtolower($str) === 'null') {
            return '';
        }

        return Carbon::parse($str)->format('m/d/Y');
    }
}
