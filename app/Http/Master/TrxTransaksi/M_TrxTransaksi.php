<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class M_TrxTransaksi extends Model
{
    protected $table = 'trx_transaksi';
    protected $fillable = [
        'id',
        'branch_id',
        'no_transaksi',
        'type',
        'value',
        'descr',
        'created_by',
        'created_at',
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
}
