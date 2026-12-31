<?php

namespace App\Http\Report\Listban;

use Illuminate\Database\Eloquent\Model;

class M_ListbanSnapshot extends Model
{
    protected $table = 'list_ban_snapshots';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'periode',
        'branch_id',
        'no_kontrak',
        'arr_count',
        'cycle_awal',
        'branch_name',
        'credit_created_at',
        'payload',
    ];

    protected $casts = [
        'payload' => 'array',
    ];
}
