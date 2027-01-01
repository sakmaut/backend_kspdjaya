<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class M_CrApplication extends Model
{
    use HasFactory;
    protected $table = 'cr_application';
    protected $fillable = [
        'ID',
        'CR_SURVEY_ID',
        'BRANCH',
        'FORM_NUMBER',
        'ORDER_NUMBER',
        'CUST_CODE',
        'ENTRY_DATE',
        'SUBMISSION_VALUE',
        'CREDIT_TYPE',
        'INSTALLMENT_COUNT',
        'PERIOD',
        'INSTALLMENT',
        'OPT_PERIODE',
        'FLAT_RATE',
        'EFF_RATE',
        'INTEREST_RATE',
        'TOTAL_INTEREST',
        'INSTALLMENT_TYPE',
        'TENOR',
        'ACC_VALUE',
        'POKOK_PEMBAYARAN',
        'NET_ADMIN',
        'TOTAL_ADMIN',
        'ALL_FEE',
        'INTEREST_FEE',
        'PROCCESS_FEE',
        'CADANGAN',
        'PAYMENT_WAY',
        'PROVISION',
        'INSURANCE',
        'TRANSFER_FEE',
        'INTEREST_MARGIN',
        'PRINCIPAL_MARGIN',
        'LAST_INSTALLMENT',
        'INTEREST_MARGIN_EFF_ACTUAL',
        'INTEREST_MARGIN_EFF_FLAT',
        'VERSION',
        'CREATE_DATE',
        'CREATE_BY',
        'MOD_DATE',
        'MOD_BY',
        'DELETED_AT',
        'DELETED_BY'
    ];
    protected $guarded = [];
    public $incrementing = false;
    protected $keyType = 'string';
    protected $primaryKey = 'ID';
    public $timestamps = false;

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if ($model->getKey() == null) {
                $model->setAttribute($model->getKeyName(), Str::uuid()->toString());
            }
        });
    }

    public function branch()
    {
        return $this->belongsTo(M_Branch::class, 'BRANCH', 'ID');
    }

    public function getKaposByBranch()
    {
        return $this->belongsTo(M_Branch::class, 'BRANCH', 'ID')->limit(1);
    }

    public function cr_survey()
    {
        return $this->belongsTo(M_CrSurvey::class, 'CR_SURVEY_ID', 'id');
    }

    public function cr_personal()
    {
        return $this->hasOne(M_CrPersonal::class, 'APPLICATION_ID');
    }

    public function cr_personal_extra()
    {
        return $this->hasOne(M_CrPersonalExtra::class, 'APPLICATION_ID');
    }

    public function cr_oder()
    {
        return $this->hasOne(M_CrOrder::class, 'APPLICATION_ID');
    }

    public function cr_guarantor()
    {
        return $this->hasOne(M_CrApplicationGuarantor::class, 'APPLICATION_ID');
    }

    public function cr_guarantors()
    {
        return $this->hasMany(M_CrApplicationGuarantor::class, 'APPLICATION_ID', 'ID');
    }

    public function cr_spouse()
    {
        return $this->hasOne(M_CrApplicationSpouse::class, 'APPLICATION_ID');
    }

    public function approval()
    {
        return $this->hasOne(M_ApplicationApproval::class, 'cr_application_id');
    }

    public function credit()
    {
        return $this->hasOne(M_Credit::class, 'ORDER_NUMBER', 'ORDER_NUMBER');
    }

    public function credits()
    {
        return $this->hasMany(M_Credit::class, 'ORDER_NUMBER', 'ORDER_NUMBER');
    }

    public function guarantee_vehicles()
    {
        return $this->hasMany(M_CrGuaranteVehicle::class, 'CR_SURVEY_ID', 'CR_SURVEY_ID')
            ->where(function ($query) {
                $query->whereNull('DELETED_AT')->orWhere('DELETED_AT', '');
            });
    }

    public function guarantee_certifications()
    {
        return $this->hasMany(M_CrGuaranteSertification::class, 'CR_SURVEY_ID', 'CR_SURVEY_ID')
            ->where(function ($query) {
                $query->whereNull('DELETED_AT')->orWhere('DELETED_AT', '');
            });
    }

    public function cr_survey_document()
    {
        return $this->hasMany(M_CrSurveyDocument::class, 'CR_SURVEY_ID', 'CR_SURVEY_ID');
    }

    // public static function fpkListData($request, ...$params)
    // {
    //     $getPosition = $request->user()->position;
    //     $getBranch = $request->user()->branch_id;

    //     $query = DB::table('cr_application as t1')
    //         ->join('cr_survey as t2', 't2.id', '=', 't1.CR_SURVEY_ID')
    //         ->join('branch as t3', 't3.ID', '=', 't1.BRANCH')
    //         ->join('users as t4', 't4.id', '=', 't2.created_by')
    //         // ->join('application_approval as t6', 't6.cr_application_id', '=', 't1.ID')
    //         ->join('cr_personal as t7', 't7.APPLICATION_ID', '=', 't1.ID')
    //         ->join('survey_approval as t8', 't8.CR_SURVEY_ID', '=', 't2.id');

    //     if ($getPosition !== 'HO') {
    //         $query->where('t1.BRANCH', $getBranch);
    //     }

    //     if (!empty($params)) {
    //         $statuses = [];
    //         foreach ($params as $param) {
    //             $statuses[] = $param;
    //         }
    //         $query->whereIn('t8.CODE', $statuses);
    //     }

    //     $query->groupBy(
    //         't1.id',
    //         't1.ORDER_NUMBER',
    //         't3.NAME',
    //         't4.fullname',
    //         DB::raw('COALESCE(t1.INSTALLMENT_TYPE, t2.jenis_angsuran)'),
    //         DB::raw('COALESCE(t7.NAME, t2.nama)'),
    //         DB::raw('COALESCE(t1.SUBMISSION_VALUE, t2.plafond)'),
    //         DB::raw('COALESCE(t1.tenor, t2.tenor)'),
    //         't8.APPROVAL_RESULT',
    //         't8.CODE',
    //         't1.CREATE_DATE'
    //     )
    //         ->orderBy('t1.CREATE_DATE', 'desc')
    //         ->select(
    //             't1.id',
    //             't1.ORDER_NUMBER as order_number',
    //             't3.NAME as cabang',
    //             't4.fullname as nama_ao',
    //         DB::raw("CASE LOWER(COALESCE(t1.INSTALLMENT_TYPE, t2.jenis_angsuran))
    //                         WHEN 'bunga_menurun' THEN 'BUNGA MENURUN'
    //                         WHEN 'bulanan' THEN 'BULANAN'
    //                         WHEN 'musiman' THEN 'MUSIMAN'
    //                         ELSE COALESCE(t1.INSTALLMENT_TYPE, t2.jenis_angsuran)
    //                     END as jenis_angsuran
    //                 "),
    //         DB::raw('COALESCE(t7.NAME, t2.nama) as nama_debitur'),
    //             DB::raw('COALESCE(t1.SUBMISSION_VALUE, t2.plafond) as plafond'),
    //             DB::raw('COALESCE(t1.tenor, t2.tenor) as tenor'),
    //             't8.APPROVAL_RESULT as status',
    //             't8.CODE as status_code'
    //         );

    //     return $query->get();
    // }

    public static function fpkListData($request, ...$params)
    {
        $user = $request->user();

        $now = now();

        $query = DB::table('cr_application as t1')
            ->join('cr_survey as t2', 't2.id', '=', 't1.CR_SURVEY_ID')
            ->join('branch as t3', 't3.ID', '=', 't1.BRANCH')
            ->join('users as t4', 't4.id', '=', 't2.created_by')
            ->join('cr_personal as t7', 't7.APPLICATION_ID', '=', 't1.ID')
            ->join('survey_approval as t8', 't8.CR_SURVEY_ID', '=', 't2.id')

            // Maksimal 3 bulan terakhir
            ->whereBetween('t1.CREATE_DATE', [
                $now->copy()->subMonthsNoOverflow(3)->startOfDay(),
                $now,
            ])

            // Filter cabang selain HO
            ->when($user->position !== 'HO', function ($query) use ($user) {
                $query->where('t1.BRANCH', $user->branch_id);
            })

            // Filter status approval
            ->when(!empty($params), function ($query) use ($params) {
                $query->whereIn('t8.CODE', $params);
            })

            ->select(
                't1.id',
                't1.ORDER_NUMBER as order_number',
                't3.NAME as cabang',
                't4.fullname as nama_ao',

                DB::raw("
                    CASE LOWER(COALESCE(t1.INSTALLMENT_TYPE, t2.jenis_angsuran))
                        WHEN 'bunga_menurun' THEN 'BUNGA MENURUN'
                        WHEN 'bulanan' THEN 'BULANAN'
                        WHEN 'musiman' THEN 'MUSIMAN'
                        ELSE COALESCE(t1.INSTALLMENT_TYPE, t2.jenis_angsuran)
                    END as jenis_angsuran
                "),

                DB::raw('COALESCE(t7.NAME, t2.nama) as nama_debitur'),
                DB::raw('COALESCE(t1.SUBMISSION_VALUE, t2.plafond) as plafond'),
                DB::raw('COALESCE(t1.tenor, t2.tenor) as tenor'),

                't8.APPROVAL_RESULT as status',
                't8.CODE as status_code'
            )

            ->groupBy(
                't1.id',
                't1.ORDER_NUMBER',
                't3.NAME',
                't4.fullname',
                DB::raw('COALESCE(t1.INSTALLMENT_TYPE, t2.jenis_angsuran)'),
                DB::raw('COALESCE(t7.NAME, t2.nama)'),
                DB::raw('COALESCE(t1.SUBMISSION_VALUE, t2.plafond)'),
                DB::raw('COALESCE(t1.tenor, t2.tenor)'),
                't8.APPROVAL_RESULT',
                't8.CODE',
                't1.CREATE_DATE'
            )

            ->orderByDesc('t1.CREATE_DATE');

        return $query->get();
    }
}
