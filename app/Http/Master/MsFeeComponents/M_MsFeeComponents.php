<?php

namespace App\Http\Master\MsFeeComponents;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class M_MsFeeComponents extends Model
{
    protected $table = 'ms_fee_components';
    protected $fillable = [
        'id',
        'kode',
        'nama',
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

    public function schemeFees()
    {
        return $this->hasMany(\App\Http\Master\MsRateSchemeFees\M_MsRateSchemeFees::class, 'fee_component_id', 'id');
    }
}
