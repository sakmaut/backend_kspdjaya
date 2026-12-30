<?php

namespace App\Http\Master\TrxTransaksi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use App\Models\User;
use App\Http\Master\TrxSaldo\M_TrxSaldo;

class M_TrxTransaksi extends Model
{
    protected $table = 'trx_transaksi';
    protected $fillable = [
        'id',
        'branch_id',
        'branch_name',
        'no_transaksi',
        'no_kontrak',
        'nama_customer',
        'tipe_angsuran',
        'ket_dana',
        'type',
        'value',
        'balance',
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

    public function user()
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function saldo()
    {
        return $this->hasOne(M_TrxSaldo::class, 'branch_id', 'branch_id');
    }
}
