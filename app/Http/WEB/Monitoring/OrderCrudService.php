<?php

namespace App\Http\WEB\Monitoring;

use App\Http\WEB\Settings\FormFieldSettingService;
use App\Models\M_Branch;
use App\Models\M_CrApplication;
use App\Models\M_CrApplicationGuarantor;
use App\Models\M_CrGuaranteSertification;
use App\Models\M_CrGuaranteVehicle;
use App\Models\M_CrOrder;
use App\Models\M_CrPersonal;
use App\Models\M_CrSurvey;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderCrudService
{
    public function __construct(
        private readonly FormFieldSettingService $fieldSettingService
    ) {}

    public function getFormOptions(?array $allowedBranches): array
    {
        return [
            'branches' => M_Branch::query()
                ->select(['ID as id', 'NAME as name', 'CODE_NUMBER as code'])
                ->when($allowedBranches !== null, fn ($q) => $q->whereIn('ID', $allowedBranches))
                ->orderBy('NAME')
                ->get()
                ->toArray(),
            'requiredMap' => $this->fieldSettingService->getRequiredMap(),
            'groupedFields' => $this->fieldSettingService->getGroupedSettings(),
        ];
    }

    public function getOrderForEdit(string $orderId): ?array
    {
        $app = M_CrApplication::query()
            ->whereNull('DELETED_AT')
            ->with([
                'cr_personal',
                'cr_oder',
                'cr_guarantors',
                'guarantee_vehicles',
                'guarantee_certifications',
            ])
            ->find($orderId);

        if (!$app) {
            return null;
        }

        $jaminan = [];
        foreach ($app->guarantee_vehicles as $v) {
            $jaminan[] = [
                'id' => $v->ID,
                'jenis_jaminan' => 'kendaraan',
                'merk' => $v->BRAND ?? '',
                'tipe' => $v->TYPE ?? '',
                'tahun' => $v->PRODUCTION_YEAR ?? '',
                'warna' => $v->COLOR ?? '',
                'atas_nama' => $v->ON_BEHALF ?? '',
                'no_polisi' => $v->POLICE_NUMBER ?? '',
                'no_rangka' => $v->CHASIS_NUMBER ?? '',
                'no_mesin' => $v->ENGINE_NUMBER ?? '',
                'no_bpkb' => $v->BPKB_NUMBER ?? '',
                'nilai' => $v->VALUE !== null ? (string) $v->VALUE : '',
            ];
        }

        foreach ($app->guarantee_certifications as $s) {
            $jaminan[] = [
                'id' => $s->ID,
                'jenis_jaminan' => 'sertifikat',
                'merk' => $s->STATUS_KEPEMILIKAN ?? '',
                'tipe' => $s->LUAS_TANAH ?? '',
                'tahun' => '',
                'warna' => '',
                'atas_nama' => $s->ATAS_NAMA ?? '',
                'no_polisi' => $s->LOKASI ?? '',
                'no_rangka' => $s->IMB ?? '',
                'no_mesin' => '',
                'no_bpkb' => $s->NO_SERTIFIKAT ?? '',
                'nilai' => $s->NILAI !== null ? (string) $s->NILAI : '',
            ];
        }

        $penjamin = $app->cr_guarantors->map(fn ($g) => [
            'id' => $g->ID,
            'nama' => $g->NAME ?? '',
            'jenis_kelamin' => $g->GENDER ?? '',
            'no_identitas' => $g->NUMBER_IDENTITY ?? '',
            'no_hp' => $g->MOBILE_NUMBER ?? '',
            'alamat' => $g->ADDRESS ?? '',
            'pekerjaan' => $g->OCCUPATION ?? '',
            'hub_cust' => $g->STATUS_WITH_DEBITUR ?? '',
            'pendapatan' => $g->INCOME ?? '',
        ])->values()->all();

        return [
            'id' => $app->ID,
            'order_number' => $app->ORDER_NUMBER ?? '',
            'order_date' => $app->cr_oder?->ORDER_TANGGAL ?? ($app->ENTRY_DATE ? substr((string) $app->ENTRY_DATE, 0, 10) : date('Y-m-d')),
            'branch_id' => $app->BRANCH ?? '',
            'customer_name' => $app->cr_personal?->NAME ?? '',
            'customer_nik' => $app->cr_personal?->ID_NUMBER ?? '',
            'customer_phone' => $app->cr_personal?->PHONE_PERSONAL ?? '',
            'customer_address' => $app->cr_personal?->ADDRESS ?? '',
            'installment_type' => $app->INSTALLMENT_TYPE ?? 'bulanan',
            'submission_value' => $app->SUBMISSION_VALUE !== null ? (string) $app->SUBMISSION_VALUE : '',
            'tenor' => $app->TENOR ?? '',
            'installment' => $app->INSTALLMENT !== null ? (string) $app->INSTALLMENT : '',
            'survey_note' => $app->cr_oder?->SURVEY_NOTE ?? '',
            'jaminan' => $jaminan,
            'penjamin' => $penjamin,
        ];
    }

    public function validatePayload(Request $request, ?string $ignoreOrderId = null): array
    {
        $reqMap = $this->fieldSettingService->getRequiredMap();
        $oReq = $reqMap['orders'] ?? [];
        $jReq = $reqMap['jaminan'] ?? [];
        $pReq = $reqMap['penjamin'] ?? [];

        $rules = [
            'order_number' => [($oReq['order_number'] ?? true) ? 'required' : 'nullable', 'string', 'max:100'],
            'order_date' => [($oReq['order_date'] ?? true) ? 'required' : 'nullable', 'date'],
            'branch_id' => [($oReq['branch_id'] ?? true) ? 'required' : 'nullable', 'string', 'max:100'],
            'customer_name' => [($oReq['customer_name'] ?? true) ? 'required' : 'nullable', 'string', 'max:255'],
            'customer_nik' => [($oReq['customer_nik'] ?? true) ? 'required' : 'nullable', 'string', 'max:64'],
            'customer_phone' => [($oReq['customer_phone'] ?? false) ? 'required' : 'nullable', 'string', 'max:64'],
            'customer_address' => [($oReq['customer_address'] ?? false) ? 'required' : 'nullable', 'string', 'max:200'],
            'installment_type' => [($oReq['installment_type'] ?? true) ? 'required' : 'nullable', 'in:bulanan,musiman,bunga_menurun'],
            'submission_value' => [($oReq['submission_value'] ?? true) ? 'required' : 'nullable', 'numeric', 'min:0'],
            'tenor' => [($oReq['tenor'] ?? true) ? 'required' : 'nullable', 'integer', 'min:1'],
            'installment' => [($oReq['installment'] ?? false) ? 'required' : 'nullable', 'numeric', 'min:0'],
            'survey_note' => [($oReq['survey_note'] ?? false) ? 'required' : 'nullable', 'string'],

            'jaminan' => ['nullable', 'array'],
            'jaminan.*.id' => ['nullable', 'string'],
            'jaminan.*.jenis_jaminan' => [($jReq['jenis_jaminan'] ?? true) ? 'required' : 'nullable', 'in:kendaraan,sertifikat'],
            'jaminan.*.merk' => [($jReq['merk'] ?? false) ? 'required' : 'nullable', 'string', 'max:255'],
            'jaminan.*.tipe' => [($jReq['tipe'] ?? false) ? 'required' : 'nullable', 'string', 'max:255'],
            'jaminan.*.tahun' => [($jReq['tahun'] ?? false) ? 'required' : 'nullable', 'string', 'max:20'],
            'jaminan.*.warna' => [($jReq['warna'] ?? false) ? 'required' : 'nullable', 'string', 'max:100'],
            'jaminan.*.atas_nama' => [($jReq['atas_nama'] ?? true) ? 'required' : 'nullable', 'string', 'max:255'],
            'jaminan.*.no_polisi' => [($jReq['no_polisi'] ?? false) ? 'required' : 'nullable', 'string', 'max:255'],
            'jaminan.*.no_rangka' => [($jReq['no_rangka'] ?? false) ? 'required' : 'nullable', 'string', 'max:255'],
            'jaminan.*.no_mesin' => [($jReq['no_mesin'] ?? false) ? 'required' : 'nullable', 'string', 'max:255'],
            'jaminan.*.no_bpkb' => [($jReq['no_bpkb'] ?? true) ? 'required' : 'nullable', 'string', 'max:255'],
            'jaminan.*.nilai' => [($jReq['nilai'] ?? false) ? 'required' : 'nullable', 'numeric', 'min:0'],

            'penjamin' => ['nullable', 'array'],
            'penjamin.*.id' => ['nullable', 'string'],
            'penjamin.*.nama' => [($pReq['nama'] ?? true) ? 'required' : 'nullable', 'string', 'max:255'],
            'penjamin.*.jenis_kelamin' => [($pReq['jenis_kelamin'] ?? false) ? 'required' : 'nullable', 'string', 'max:50'],
            'penjamin.*.no_identitas' => [($pReq['no_identitas'] ?? true) ? 'required' : 'nullable', 'string', 'max:100'],
            'penjamin.*.no_hp' => [($pReq['no_hp'] ?? false) ? 'required' : 'nullable', 'string', 'max:50'],
            'penjamin.*.alamat' => [($pReq['alamat'] ?? false) ? 'required' : 'nullable', 'string', 'max:255'],
            'penjamin.*.pekerjaan' => [($pReq['pekerjaan'] ?? false) ? 'required' : 'nullable', 'string', 'max:255'],
            'penjamin.*.hub_cust' => [($pReq['hub_cust'] ?? false) ? 'required' : 'nullable', 'string', 'max:255'],
            'penjamin.*.pendapatan' => [($pReq['pendapatan'] ?? false) ? 'required' : 'nullable', 'string', 'max:255'],
        ];

        $validated = Validator::make($request->all(), $rules)->validate();

        $orderNumber = trim((string) ($validated['order_number'] ?? ''));
        if ($orderNumber !== '') {
            $duplicate = M_CrApplication::query()
                ->where('ORDER_NUMBER', $orderNumber)
                ->whereNull('DELETED_AT')
                ->when($ignoreOrderId !== null, fn ($q) => $q->where('ID', '!=', $ignoreOrderId))
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'order_number' => "Nomor Order {$orderNumber} sudah digunakan.",
                ]);
            }
        }

        return $validated;
    }

    public function createOrder(array $data, string $actor): M_CrApplication
    {
        $now = Carbon::now('Asia/Jakarta');

        return DB::transaction(function () use ($data, $actor, $now) {
            $surveyId = Str::uuid()->toString();
            $appId = Str::uuid()->toString();
            $orderNumber = trim((string) ($data['order_number'] ?? '')) ?: ('ORD/' . $now->format('Ymd') . '/' . strtoupper(Str::random(5)));

            M_CrSurvey::create([
                'id' => $surveyId,
                'branch_id' => $data['branch_id'] ?? null,
                'visit_date' => $data['order_date'] ?? $now->format('Y-m-d'),
                'nama' => $data['customer_name'] ?? null,
                'ktp' => $data['customer_nik'] ?? null,
                'hp' => $data['customer_phone'] ?? null,
                'alamat' => $data['customer_address'] ?? null,
                'plafond' => $data['submission_value'] ?? 0,
                'tenor' => $data['tenor'] ?? null,
                'created_by' => $actor,
                'created_at' => $now,
            ]);

            $app = M_CrApplication::create([
                'ID' => $appId,
                'CR_SURVEY_ID' => $surveyId,
                'BRANCH' => $data['branch_id'] ?? null,
                'ORDER_NUMBER' => $orderNumber,
                'ENTRY_DATE' => $data['order_date'] ?? $now->format('Y-m-d H:i:s'),
                'SUBMISSION_VALUE' => $data['submission_value'] ?? 0,
                'CREDIT_TYPE' => $data['installment_type'] ?? 'bulanan',
                'INSTALLMENT_TYPE' => $data['installment_type'] ?? 'bulanan',
                'TENOR' => $data['tenor'] ?? null,
                'INSTALLMENT_COUNT' => $data['tenor'] ?? null,
                'INSTALLMENT' => $data['installment'] ?? 0,
                'INTEREST_FEE' => 0,
                'PROCCESS_FEE' => 0,
                'VERSION' => 1,
                'CREATE_DATE' => $now,
                'CREATE_BY' => $actor,
            ]);

            M_CrOrder::create([
                'ID' => Str::uuid()->toString(),
                'APPLICATION_ID' => $appId,
                'ORDER_TANGGAL' => $data['order_date'] ?? $now->format('Y-m-d'),
                'ORDER_STATUS' => 'DRAFT ORDER',
                'TITLE' => $data['installment_type'] ?? 'bulanan',
                'SURVEY_NOTE' => $data['survey_note'] ?? null,
            ]);

            M_CrPersonal::create([
                'ID' => Str::uuid()->toString(),
                'APPLICATION_ID' => $appId,
                'NAME' => $data['customer_name'] ?? null,
                'ID_NUMBER' => $data['customer_nik'] ?? null,
                'PHONE_PERSONAL' => $data['customer_phone'] ?? null,
                'ADDRESS' => $data['customer_address'] ?? null,
                'VERSION' => 1,
                'CREATE_DATE' => $now,
                'CREATE_BY' => $actor,
            ]);

            $this->syncJaminan($surveyId, $data['jaminan'] ?? [], $actor, $now);
            $this->syncPenjamin($appId, $data['penjamin'] ?? []);

            return $app;
        });
    }

    public function updateOrder(string $orderId, array $data, string $actor, string $scopeKey): M_CrApplication
    {
        $now = Carbon::now('Asia/Jakarta');

        $app = DB::transaction(function () use ($orderId, $data, $actor, $now) {
            $app = M_CrApplication::query()->whereNull('DELETED_AT')->lockForUpdate()->findOrFail($orderId);

            $surveyId = $app->CR_SURVEY_ID;
            if (empty($surveyId)) {
                $surveyId = Str::uuid()->toString();
                M_CrSurvey::create([
                    'id' => $surveyId,
                    'branch_id' => $data['branch_id'] ?? $app->BRANCH,
                    'visit_date' => $data['order_date'] ?? $now->format('Y-m-d'),
                    'nama' => $data['customer_name'] ?? null,
                    'ktp' => $data['customer_nik'] ?? null,
                    'created_by' => $actor,
                    'created_at' => $now,
                ]);
            }

            $app->update([
                'CR_SURVEY_ID' => $surveyId,
                'BRANCH' => $data['branch_id'] ?? $app->BRANCH,
                'ORDER_NUMBER' => $data['order_number'] ?? $app->ORDER_NUMBER,
                'ENTRY_DATE' => $data['order_date'] ?? $app->ENTRY_DATE,
                'SUBMISSION_VALUE' => $data['submission_value'] ?? $app->SUBMISSION_VALUE,
                'CREDIT_TYPE' => $data['installment_type'] ?? $app->CREDIT_TYPE,
                'INSTALLMENT_TYPE' => $data['installment_type'] ?? $app->INSTALLMENT_TYPE,
                'TENOR' => $data['tenor'] ?? $app->TENOR,
                'INSTALLMENT_COUNT' => $data['tenor'] ?? $app->INSTALLMENT_COUNT,
                'INSTALLMENT' => $data['installment'] ?? $app->INSTALLMENT,
                'MOD_DATE' => $now,
                'MOD_BY' => $actor,
            ]);

            $order = M_CrOrder::where('APPLICATION_ID', $app->ID)->first();
            if ($order) {
                $order->update([
                    'ORDER_TANGGAL' => $data['order_date'] ?? $order->ORDER_TANGGAL,
                    'TITLE' => $data['installment_type'] ?? $order->TITLE,
                    'SURVEY_NOTE' => $data['survey_note'] ?? $order->SURVEY_NOTE,
                ]);
            } else {
                M_CrOrder::create([
                    'ID' => Str::uuid()->toString(),
                    'APPLICATION_ID' => $app->ID,
                    'ORDER_TANGGAL' => $data['order_date'] ?? $now->format('Y-m-d'),
                    'ORDER_STATUS' => 'DRAFT ORDER',
                    'TITLE' => $data['installment_type'] ?? 'bulanan',
                    'SURVEY_NOTE' => $data['survey_note'] ?? null,
                ]);
            }

            $personal = M_CrPersonal::where('APPLICATION_ID', $app->ID)->first();
            if ($personal) {
                $personal->update([
                    'NAME' => $data['customer_name'] ?? $personal->NAME,
                    'ID_NUMBER' => $data['customer_nik'] ?? $personal->ID_NUMBER,
                    'PHONE_PERSONAL' => $data['customer_phone'] ?? $personal->PHONE_PERSONAL,
                    'ADDRESS' => $data['customer_address'] ?? $personal->ADDRESS,
                    'MOD_DATE' => $now,
                    'MOD_BY' => $actor,
                ]);
            } else {
                M_CrPersonal::create([
                    'ID' => Str::uuid()->toString(),
                    'APPLICATION_ID' => $app->ID,
                    'NAME' => $data['customer_name'] ?? null,
                    'ID_NUMBER' => $data['customer_nik'] ?? null,
                    'PHONE_PERSONAL' => $data['customer_phone'] ?? null,
                    'ADDRESS' => $data['customer_address'] ?? null,
                    'VERSION' => 1,
                    'CREATE_DATE' => $now,
                    'CREATE_BY' => $actor,
                ]);
            }

            $this->syncJaminan($surveyId, $data['jaminan'] ?? [], $actor, $now);
            $this->syncPenjamin($app->ID, $data['penjamin'] ?? []);

            return $app;
        });

        Cache::forget("monitoring:order:detail:v1:{$scopeKey}:{$orderId}");

        return $app;
    }

    public function deleteOrder(string $orderId, string $actor, string $scopeKey): void
    {
        $now = Carbon::now('Asia/Jakarta');

        DB::transaction(function () use ($orderId, $actor, $now) {
            $app = M_CrApplication::query()
                ->with('credit')
                ->whereNull('DELETED_AT')
                ->lockForUpdate()
                ->findOrFail($orderId);

            if ($app->credit && strtoupper((string) $app->credit->STATUS) === 'A') {
                throw ValidationException::withMessages([
                    'order' => 'Order tidak dapat dihapus karena sudah memiliki kontrak Credit aktif.',
                ]);
            }

            $app->update([
                'DELETED_AT' => $now,
                'DELETED_BY' => $actor,
            ]);
        });

        Cache::forget("monitoring:order:detail:v1:{$scopeKey}:{$orderId}");
    }

    private function syncJaminan(string $surveyId, array $items, string $actor, Carbon $now): void
    {
        $keptVehicleIds = [];
        $keptCertIds = [];

        foreach ($items as $item) {
            $jenis = strtolower((string) ($item['jenis_jaminan'] ?? 'kendaraan'));
            $existingId = $item['id'] ?? null;

            if ($jenis === 'sertifikat') {
                $payload = [
                    'CR_SURVEY_ID' => $surveyId,
                    'STATUS_KEPEMILIKAN' => $item['merk'] ?? null,
                    'LUAS_TANAH' => $item['tipe'] ?? null,
                    'ATAS_NAMA' => $item['atas_nama'] ?? null,
                    'LOKASI' => $item['no_polisi'] ?? null,
                    'IMB' => $item['no_rangka'] ?? null,
                    'NO_SERTIFIKAT' => $item['no_bpkb'] ?? null,
                    'NILAI' => $item['nilai'] !== '' && $item['nilai'] !== null ? $item['nilai'] : null,
                    'MOD_DATE' => $now,
                    'MOD_BY' => $actor,
                ];

                $cert = $existingId ? M_CrGuaranteSertification::where('CR_SURVEY_ID', $surveyId)->find($existingId) : null;
                if ($cert) {
                    $cert->update($payload);
                    $keptCertIds[] = $cert->ID;
                } else {
                    $created = M_CrGuaranteSertification::create($payload + [
                        'ID' => Str::uuid()->toString(),
                        'VERSION' => 1,
                        'CREATE_DATE' => $now,
                        'CREATE_BY' => $actor,
                    ]);
                    $keptCertIds[] = $created->ID;
                }
            } else {
                $payload = [
                    'CR_SURVEY_ID' => $surveyId,
                    'BRAND' => $item['merk'] ?? null,
                    'TYPE' => $item['tipe'] ?? null,
                    'PRODUCTION_YEAR' => $item['tahun'] ?? null,
                    'COLOR' => $item['warna'] ?? null,
                    'ON_BEHALF' => $item['atas_nama'] ?? null,
                    'POLICE_NUMBER' => $item['no_polisi'] ?? null,
                    'CHASIS_NUMBER' => $item['no_rangka'] ?? null,
                    'ENGINE_NUMBER' => $item['no_mesin'] ?? null,
                    'BPKB_NUMBER' => $item['no_bpkb'] ?? null,
                    'VALUE' => $item['nilai'] !== '' && $item['nilai'] !== null ? $item['nilai'] : null,
                    'MOD_DATE' => $now,
                    'MOD_BY' => $actor,
                ];

                $vehicle = $existingId ? M_CrGuaranteVehicle::where('CR_SURVEY_ID', $surveyId)->find($existingId) : null;
                if ($vehicle) {
                    $vehicle->update($payload);
                    $keptVehicleIds[] = $vehicle->ID;
                } else {
                    $created = M_CrGuaranteVehicle::create($payload + [
                        'ID' => Str::uuid()->toString(),
                        'VERSION' => 1,
                        'CREATE_DATE' => $now,
                        'CREATE_BY' => $actor,
                    ]);
                    $keptVehicleIds[] = $created->ID;
                }
            }
        }

        M_CrGuaranteVehicle::where('CR_SURVEY_ID', $surveyId)
            ->whereNull('DELETED_AT')
            ->when(!empty($keptVehicleIds), fn ($q) => $q->whereNotIn('ID', $keptVehicleIds))
            ->update(['DELETED_AT' => $now, 'DELETED_BY' => $actor]);

        M_CrGuaranteSertification::where('CR_SURVEY_ID', $surveyId)
            ->whereNull('DELETED_AT')
            ->when(!empty($keptCertIds), fn ($q) => $q->whereNotIn('ID', $keptCertIds))
            ->update(['DELETED_AT' => $now, 'DELETED_BY' => $actor]);
    }

    private function syncPenjamin(string $applicationId, array $items): void
    {
        $keptIds = [];

        foreach ($items as $item) {
            $existingId = $item['id'] ?? null;
            $payload = [
                'APPLICATION_ID' => $applicationId,
                'NAME' => $item['nama'] ?? null,
                'GENDER' => $item['jenis_kelamin'] ?? null,
                'IDENTITY_TYPE' => 'KTP',
                'NUMBER_IDENTITY' => $item['no_identitas'] ?? null,
                'MOBILE_NUMBER' => $item['no_hp'] ?? null,
                'ADDRESS' => $item['alamat'] ?? null,
                'OCCUPATION' => $item['pekerjaan'] ?? null,
                'STATUS_WITH_DEBITUR' => $item['hub_cust'] ?? null,
                'INCOME' => $item['pendapatan'] ?? null,
            ];

            $guarantor = $existingId ? M_CrApplicationGuarantor::where('APPLICATION_ID', $applicationId)->find($existingId) : null;
            if ($guarantor) {
                $guarantor->update($payload);
                $keptIds[] = $guarantor->ID;
            } else {
                $created = M_CrApplicationGuarantor::create($payload + ['ID' => Str::uuid()->toString()]);
                $keptIds[] = $created->ID;
            }
        }

        M_CrApplicationGuarantor::where('APPLICATION_ID', $applicationId)
            ->when(!empty($keptIds), fn ($q) => $q->whereNotIn('ID', $keptIds))
            ->delete();
    }
}
