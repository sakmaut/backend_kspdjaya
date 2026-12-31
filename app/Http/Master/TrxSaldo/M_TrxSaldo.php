<?php

namespace App\Http\Master\TrxSaldo;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class M_TrxSaldo extends Model
{
    protected $table = 'trx_saldo';
    protected $fillable = [
        'id',
        'branch_id',
        'branch_name',
        'balance',
        'updated_by',
        'updated_at',
    ];

    protected $casts = ['balance' => 'float'];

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
}
