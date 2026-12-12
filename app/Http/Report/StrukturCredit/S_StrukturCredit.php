<?php

namespace App\Http\Report\StrukturCredit;

use App\Enums\CreditStatus;
use App\Models\M_Credit;
use Carbon\Carbon;

class S_StrukturCredit
{
    protected const TYPE_MAP = [
        'bunga_menurun' => 'BUNGA MENURUN',
        'bulanan' => 'BULANAN',
        'musiman' => 'MUSIMAN',
    ];

    public function __construct(
        protected R_StrukturCredit $repository
    ) {}

    public function getStruktur(string $loanNumber): array
    {
        $schedule = [
            'detail' => [],
            'data_credit' => [],
            'total' => [],
        ];

        $credit = $this->repository->findCreditWithCustomer((string) $loanNumber);
        if (!$credit) {
            return $schedule;
        }

        $isDeclining = strtolower((string) $credit->CREDIT_TYPE) === 'bunga_menurun';

        if ($isDeclining) {
            $rows = $this->repository->getDecliningDetails($loanNumber);
            if (empty($rows)) {
                return $schedule;
            }
            [$dataCredit, $total] = $this->formatDeclining($rows, $this->repository->getTotalPrincipal($loanNumber));
        } else {
            $rows = $this->repository->getRegularDetails($loanNumber);
            if (empty($rows)) {
                return $schedule;
            }
            [$dataCredit, $total] = $this->formatRegular($rows);
        }

        $schedule['data_credit'] = $dataCredit;
        $schedule['total'] = $total;
        $schedule['detail'] = $this->formatDetail($credit);

        return $schedule;
    }

    protected function formatRegular(array $rows): array
    {
        $this->sortRows($rows, 'ENTRY_DATE');

        $dataCredit = [];
        $usedKeys = [];
        $ttlAmtAngs = 0.0;
        $ttlAmtBayar = 0.0;
        $ttlDenda = 0.0;
        $ttlBayarDenda = 0.0;
        $ttlOvd = 0.0;

        foreach ($rows as $res) {
            $ttlOvd += (float) ($res->OD2 ?? 0);

            $angs = $res->INSTALLMENT_COUNT ?? 0;
            $tglTempoFormatted = $this->formatDate($res->PAYMENT_DATE ?? null);
            $tglBayarFormatted = $this->formatDate($res->ENTRY_DATE ?? null);

            $amtAngs = (float) ($res->INSTALLMENT ?? 0);
            $amtBayar = (float) ($res->angsuran ?? 0);
            $byrDenda = (float) ($res->denda ?? 0);
            $sisaAngs = max($amtAngs - $amtBayar, 0.0);

            $uniqKey = $angs . '-' . $tglTempoFormatted;

            if (!isset($usedKeys[$uniqKey])) {
                $usedKeys[$uniqKey] = true;
                $penalty = (float) ($res->PAST_DUE_PENALTY ?? 0);

                $ttlAmtAngs += $amtAngs;
                $ttlDenda += $penalty;

                $dataCredit[] = [
                    'Angs' => $angs,
                    'Jt.Tempo' => $tglTempoFormatted,
                    'Seq' => $res->INST_COUNT_INCREMENT ?? 0,
                    'Amt Angs' => number_format($amtAngs, 0),
                    'Denda' => number_format($penalty, 0),
                    'No Invoice' => $res->INVOICE ?? '',
                    'Tgl Bayar' => $tglBayarFormatted,
                    'Amt Bayar' => number_format($amtBayar, 0),
                    'Sisa Angs' => number_format($sisaAngs, 0),
                    'Byr Dnda' => number_format($byrDenda, 0),
                    'Ovd' => $res->OD2 ?? 0,
                ];
            } elseif ($amtBayar != 0.0 || $byrDenda != 0.0) {
                $dataCredit[] = [
                    'Angs' => '',
                    'Jt.Tempo' => '',
                    'Seq' => '',
                    'Amt Angs' => '',
                    'Denda' => '',
                    'No Invoice' => $res->INVOICE ?? '',
                    'Tgl Bayar' => $tglBayarFormatted,
                    'Amt Bayar' => number_format($amtBayar, 0),
                    'Sisa Angs' => '',
                    'Byr Dnda' => number_format($byrDenda, 0),
                    'Ovd' => $res->OD2 ?? 0,
                ];
            }

            $ttlAmtBayar += $amtBayar;
            $ttlBayarDenda += $byrDenda;
        }

        $total = [
            '',
            '',
            '',
            number_format($ttlAmtAngs, 0, ',', '.'),
            number_format($ttlDenda, 0, ',', '.'),
            '',
            '',
            number_format($ttlAmtBayar, 0, ',', '.'),
            number_format($ttlAmtAngs - $ttlAmtBayar, 0, ',', '.'),
            number_format($ttlBayarDenda, 0, ',', '.'),
            number_format($ttlOvd, 0, ',', '.'),
        ];

        return [$dataCredit, $total];
    }

    protected function formatDeclining(array $rows, float $totalPrincipal): array
    {
        $this->sortRows($rows, 'tgl_byr');

        $dataCredit = [];
        $usedKeys = [];
        $bungaDibayarPerKey = [];
        $sisaPokok = $totalPrincipal;

        $ttlPokok = 0.0;
        $ttlBunga = 0.0;
        $ttlDenda = 0.0;
        $ttlByrPokok = 0.0;
        $ttlByrBunga = 0.0;
        $ttlByrDenda = 0.0;
        $ttlOvd = 0.0;

        foreach ($rows as $res) {
            $ttlOvd += (float) ($res->OD ?? 0);

            $angs = $res->INSTALLMENT_COUNT ?? 0;
            $tglTempoFormatted = $this->formatDate($res->PAYMENT_DATE ?? null);
            $tglBayarFormatted = $this->formatDate($res->tgl_byr ?? null);

            $byrPokok = (float) ($res->bayar_pokok ?? 0);
            $byrBunga = (float) ($res->bayar_bunga ?? 0);
            $byrDenda = (float) ($res->bayar_denda ?? 0);
            $interest = (float) ($res->INTEREST ?? 0);

            $ttlByrPokok += $byrPokok;
            $ttlByrBunga += $byrBunga;
            $ttlByrDenda += $byrDenda;

            $uniqKey = $angs . '-' . $tglTempoFormatted;
            $paidBungaSoFar = $bungaDibayarPerKey[$uniqKey] ?? 0.0;
            $interest = max(0.0, $interest - $paidBungaSoFar);
            $bungaDibayarPerKey[$uniqKey] = $paidBungaSoFar + $byrBunga;

            $sisaPokok = max(0.0, $sisaPokok - $byrPokok);

            if (!isset($usedKeys[$uniqKey])) {
                $usedKeys[$uniqKey] = true;
                $principal = (float) ($res->PRINCIPAL ?? 0);
                $penalty = (float) ($res->PENALTY ?? 0);

                $ttlPokok += $principal;
                $ttlBunga += $interest;
                $ttlDenda += $penalty;

                $dataCredit[] = [
                    'Angs' => $angs,
                    'Jt.Tempo' => $tglTempoFormatted,
                    'Pokok' => number_format($principal, 0),
                    'Bunga' => number_format($interest, 0),
                    'Denda' => number_format($penalty, 0),
                    'Tgl Bayar' => $tglBayarFormatted,
                    'Byr Pokok' => $byrPokok > 0 ? number_format($byrPokok, 0) : 0,
                    'Byr Bunga' => $byrBunga > 0 ? number_format($byrBunga, 0) : 0,
                    'Byr Dnda' => $byrDenda > 0 ? number_format($byrDenda, 0) : 0,
                    'Hari OD' => $res->OD ?? 0,
                ];
            } elseif ($byrPokok != 0.0 || $byrBunga != 0.0 || $byrDenda != 0.0) {
                $dataCredit[] = [
                    'Angs' => '',
                    'Jt.Tempo' => '',
                    'Pokok' => '',
                    'Bunga' => '',
                    'Denda' => '',
                    'Tgl Bayar' => $tglBayarFormatted,
                    'Byr Pokok' => $byrPokok > 0 ? number_format($byrPokok, 0) : 0,
                    'Byr Bunga' => $byrBunga > 0 ? number_format($byrBunga, 0) : 0,
                    'Byr Dnda' => $byrDenda > 0 ? number_format($byrDenda, 0) : 0,
                    'Hari OD' => $res->OD ?? 0,
                ];
            }
        }

        $total = [
            '',
            '',
            number_format($ttlPokok, 0, ',', '.'),
            number_format($ttlBunga, 0, ',', '.'),
            number_format($ttlDenda, 0, ',', '.'),
            '',
            number_format($ttlByrPokok, 0, ',', '.'),
            number_format($ttlByrBunga, 0, ',', '.'),
            number_format($ttlByrDenda, 0, ',', '.'),
            number_format($ttlOvd, 0, ',', '.'),
        ];

        return [$dataCredit, $total];
    }

    protected function formatDetail(M_Credit $credit): array
    {
        $status = ($credit->STATUS ?? '') === CreditStatus::STATUS_ACTIVE
            ? 'AKTIF'
            : 'TIDAK AKTIF / ' . $this->formatInactiveStatus($credit->STATUS_REC);

        return [
            'no_kontrak' => $credit->LOAN_NUMBER ?? '',
            'tgl_kontrak' => isset($credit->CREATED_AT) ? Carbon::parse($credit->CREATED_AT)->format('d-m-Y') : '',
            'nama' => $credit->customer->NAME ?? '',
            'no_pel' => $credit->CUST_CODE ?? '',
            'jns_credit' => self::TYPE_MAP[$credit->CREDIT_TYPE] ?? '',
            'status' => $status,
        ];
    }

    protected function formatInactiveStatus(?string $statusRec): string
    {
        return match ($statusRec) {
            CreditStatus::REC_CLOSED => 'LUNAS NORMAL (CL)',
            CreditStatus::REC_PAID_OFF, CreditStatus::REC_BLACKLIST => "LUNAS DIMUKA ({$statusRec})",
            'RP' => 'REPOSSED (RP)',
            'WO' => 'WRITE OFF (WO)',
            default => '',
        };
    }

    protected function sortRows(array &$rows, string $dateField): void
    {
        foreach ($rows as $row) {
            $row->_sort_ts = !empty($row->{$dateField}) ? strtotime((string) $row->{$dateField}) : 0;
        }

        usort($rows, function ($a, $b) {
            $cmp = ($a->INSTALLMENT_COUNT ?? 0) <=> ($b->INSTALLMENT_COUNT ?? 0);
            return $cmp !== 0 ? $cmp : ($a->_sort_ts <=> $b->_sort_ts);
        });
    }

    protected function formatDate(?string $value): string
    {
        if (empty($value)) {
            return '';
        }

        $ts = strtotime($value);
        return $ts !== false ? date('d-m-Y', $ts) : '';
    }
}
