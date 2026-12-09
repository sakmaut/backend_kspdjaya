<?php

namespace App\Http\Master\MsRateSchemes;

use App\Http\Master\MsRateRanges\M_MsRateRanges;
use App\Http\Master\MsRateSchemeFees\M_MsRateSchemeFees;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class M_MsRateSchemes extends Model
{
    protected $table = 'ms_rate_schemes';
    protected $fillable = [
        'id',
        'ms_rate_range_id',
        'tenor',
        'period',
        'bunga',
        'is_active',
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

    public function range()
    {
        return $this->belongsTo(M_MsRateRanges::class, 'ms_rate_range_id', 'id');
    }

    public function fees()
    {
        return $this->hasMany(M_MsRateSchemeFees::class, 'ms_rate_scheme_id', 'id');
    }
}
