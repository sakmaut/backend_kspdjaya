<?php

namespace App\Http\Master\MsRateSchemeFees;

use App\Http\Master\MsFeeComponents\M_MsFeeComponents;
use App\Http\Master\MsRateSchemes\M_MsRateSchemes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class M_MsRateSchemeFees extends Model
{
    protected $table = 'ms_rate_scheme_fees';
    protected $fillable = [
        'id',
        'ms_rate_scheme_id',
        'fee_component_id',
        'nominal',
    ];

    public $incrementing = false;
    protected $keyType = 'string';
    protected $primaryKey = 'id';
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

    public function rateScheme()
    {
        return $this->belongsTo(M_MsRateSchemes::class, 'ms_rate_scheme_id', 'id');
    }

    public function feeComponent()
    {
        return $this->belongsTo(M_MsFeeComponents::class, 'fee_component_id', 'id');
    }
}
