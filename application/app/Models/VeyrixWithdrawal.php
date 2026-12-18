<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Veyrix — withdrawal from the income wallet (5% deduction). */
class VeyrixWithdrawal extends Model
{
    protected $table = 'veyrix_withdrawals';

    protected $fillable = [
        'user_id', 'amount', 'fee_percent', 'fee', 'net_amount', 'payment_mode', 'status',
        'to_wallet', 'tx_hash', 'ewallet_log_id',
    ];
}
