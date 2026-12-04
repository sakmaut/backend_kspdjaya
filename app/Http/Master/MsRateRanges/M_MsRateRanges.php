<?php

namespace App\Http\Master\MsRateRanges;

use App\Http\Master\MsFeeComponents\M_MsFeeComponents;
use App\Http\Master\MsRateSchemeFees\M_MsRateSchemeFees;
use App\Http\Master\MsRateSchemes\M_MsRateSchemes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class M_MsRateRanges extends Model
{
    protected $table = 'ms_rate_ranges';
    protected $fillable = [
        'id',
        'kategori',
        'label_rentang',
        'min_nominal',
        'max_nominal',
        'is_active',
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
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

    public function schemes()
    {
        return $this->hasMany(M_MsRateSchemes::class, 'ms_rate_range_id', 'id');
    }

    public function fees()
    {
        return $this->hasMany(M_MsRateSchemeFees::class, 'ms_rate_scheme_id', 'id');
    }

    public function component()
    {
        return $this->belongsTo(M_MsFeeComponents::class, 'fee_component_id', 'id');
    }
}
