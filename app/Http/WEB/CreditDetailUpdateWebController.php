<?php

namespace App\Http\WEB;

use App\Http\Controllers\Controller;
use App\Models\M_Arrears;
use App\Models\M_CrCollateral;
use App\Models\M_Credit;
use App\Models\M_CreditSchedule;
use App\Models\M_Customer;
use App\Models\M_Kwitansi;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CreditDetailUpdateWebController extends Controller
{
    private const LOCKED_FIELDS = ['ID', 'LOAN_NUMBER', 'CUST_CODE', 'CR_CREDIT_ID'];

    public function updateCredit(Request $request, string $id): RedirectResponse
    {
        try {
            $credit = M_Credit::findOrFail($id);
            $fields = $request->input('fields', []);

            if (!is_array($fields) || empty($fields)) {
                return back()->with('error', 'Tidak ada data field credit yang dikirim.');
            }

            DB::transaction(function () use ($credit, $fields, $request) {
                $payload = $this->filterAllowedFields($credit, $fields);
                $payload['MOD_DATE'] = Carbon::now('Asia/Jakarta');
                $payload['MOD_USER'] = (string) $request->session()->get('web_auth_user', 'WEB_ADMIN');
                $credit->update($payload);
            });

            return back()->with('success', "Data Credit {$credit->LOAN_NUMBER} berhasil diperbarui.");
        } catch (Exception $e) {
            return back()->with('error', 'Gagal update Credit: ' . $e->getMessage());
        }
    }

    public function updateSchedule(Request $request, string $creditId, string $scheduleId): RedirectResponse
    {
        try {
            $credit = M_Credit::findOrFail($creditId);
            $schedule = M_CreditSchedule::where('ID', $scheduleId)
                ->where('LOAN_NUMBER', $credit->LOAN_NUMBER)
                ->firstOrFail();

            $fields = $request->input('fields', []);
            if (!is_array($fields) || empty($fields)) {
                return back()->with('error', 'Tidak ada data schedule yang dikirim.');
            }

            DB::transaction(function () use ($schedule, $fields) {
                $payload = $this->filterAllowedFields($schedule, $fields);
                $schedule->update($payload);
            });

            return back()->with('success', "Schedule angsuran ke-{$schedule->INSTALLMENT_COUNT} berhasil diperbarui.");
        } catch (Exception $e) {
            return back()->with('error', 'Gagal update Schedule: ' . $e->getMessage());
        }
    }

    public function updateArrear(Request $request, string $creditId, string $arrearId): RedirectResponse
    {
        try {
            $credit = M_Credit::findOrFail($creditId);
            $arrear = M_Arrears::where('ID', $arrearId)
                ->where('LOAN_NUMBER', $credit->LOAN_NUMBER)
                ->firstOrFail();

            $fields = $request->input('fields', []);
            if (!is_array($fields) || empty($fields)) {
                return back()->with('error', 'Tidak ada data arrears yang dikirim.');
            }

            DB::transaction(function () use ($arrear, $fields) {
                $payload = $this->filterAllowedFields($arrear, $fields);
                $payload['UPDATED_AT'] = Carbon::now('Asia/Jakarta');
                $arrear->update($payload);
            });

            return back()->with('success', 'Data Arrears berhasil diperbarui.');
        } catch (Exception $e) {
            return back()->with('error', 'Gagal update Arrears: ' . $e->getMessage());
        }
    }

    public function updateKwitansi(Request $request, string $creditId, string $kwitansiId): RedirectResponse
    {
        try {
            $credit = M_Credit::findOrFail($creditId);
            $kwitansi = M_Kwitansi::where('ID', $kwitansiId)
                ->where('LOAN_NUMBER', $credit->LOAN_NUMBER)
                ->firstOrFail();

            $fields = $request->input('fields', []);
            if (!is_array($fields) || empty($fields)) {
                return back()->with('error', 'Tidak ada data kwitansi yang dikirim.');
            }

            DB::transaction(function () use ($kwitansi, $fields) {
                $payload = $this->filterAllowedFields($kwitansi, $fields);
                $kwitansi->update($payload);
            });

            return back()->with('success', "Kwitansi {$kwitansi->NO_TRANSAKSI} berhasil diperbarui.");
        } catch (Exception $e) {
            return back()->with('error', 'Gagal update Kwitansi: ' . $e->getMessage());
        }
    }

    public function updateCustomer(Request $request, string $creditId): RedirectResponse
    {
        try {
            $credit = M_Credit::findOrFail($creditId);
            $customer = M_Customer::where('CUST_CODE', $credit->CUST_CODE)->firstOrFail();

            $fields = $request->input('fields', []);
            if (!is_array($fields) || empty($fields)) {
                return back()->with('error', 'Tidak ada data customer yang dikirim.');
            }

            DB::transaction(function () use ($customer, $fields, $request) {
                $payload = $this->filterAllowedFields($customer, $fields);
                $payload['MOD_DATE'] = Carbon::now('Asia/Jakarta');
                $payload['MOD_USER'] = (string) $request->session()->get('web_auth_user', 'WEB_ADMIN');
                $customer->update($payload);
            });

            return back()->with('success', "Data Customer {$customer->NAME} berhasil diperbarui.");
        } catch (Exception $e) {
            return back()->with('error', 'Gagal update Customer: ' . $e->getMessage());
        }
    }

    public function updateCollateral(Request $request, string $creditId, string $collateralId): RedirectResponse
    {
        try {
            $credit = M_Credit::findOrFail($creditId);
            $collateral = M_CrCollateral::where('ID', $collateralId)
                ->where('CR_CREDIT_ID', $credit->ID)
                ->firstOrFail();

            $fields = $request->input('fields', []);
            if (!is_array($fields) || empty($fields)) {
                return back()->with('error', 'Tidak ada data jaminan yang dikirim.');
            }

            DB::transaction(function () use ($collateral, $fields, $request) {
                $payload = $this->filterAllowedFields($collateral, $fields);
                $payload['MOD_DATE'] = Carbon::now('Asia/Jakarta');
                $payload['MOD_BY'] = (string) $request->session()->get('web_auth_user', 'WEB_ADMIN');
                $collateral->update($payload);
            });

            return back()->with('success', "Data Jaminan ({$collateral->POLICE_NUMBER}) berhasil diperbarui.");
        } catch (Exception $e) {
            return back()->with('error', 'Gagal update Jaminan: ' . $e->getMessage());
        }
    }

    /**
     * Filter incoming fields to model fillable columns, never allowing ID or LOAN_NUMBER changes.
     */
    protected function filterAllowedFields(Model $model, array $fields): array
    {
        $allowed = array_diff($model->getFillable(), self::LOCKED_FIELDS);
        $allowedMap = array_flip($allowed);
        $originals = $model->getAttributes();
        $payload = [];

        foreach ($fields as $key => $value) {
            if (!isset($allowedMap[$key])) {
                continue;
            }

            if ($value === '' && array_key_exists($key, $originals)) {
                if ($originals[$key] === null) {
                    $value = null;
                } elseif (is_numeric($originals[$key]) && $key !== 'PAID_FLAG') {
                    $value = 0;
                }
            }

            $payload[$key] = $value;
        }

        return $payload;
    }
}
