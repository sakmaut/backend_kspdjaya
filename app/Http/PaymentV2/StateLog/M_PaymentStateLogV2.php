<?php

namespace App\Http\PaymentV2\StateLog;

use Illuminate\Database\Eloquent\Model;

class M_PaymentStateLogV2 extends Model
{
    protected $table = 'payment_state_logs';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'no_invoice',
        'loan_number',
        'payment_type',
        'before_state',
        'status',
        'created_by',
        'created_at',
        'reverted_at',
    ];

    protected $casts = [
        'before_state' => 'array',
    ];
}
