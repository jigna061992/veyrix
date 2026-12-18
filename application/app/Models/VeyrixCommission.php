<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Veyrix Slot Module — where each part of a node's value went.
 * receiver_id NULL = company share.
 */
class VeyrixCommission extends Model
{
    public const TYPE_DIRECT = 'direct';
    public const TYPE_LEVEL = 'level';
    public const TYPE_REBIRTH = 'rebirth';
    public const TYPE_COMPANY = 'company';

    protected $table = 'veyrix_commissions';

    protected $fillable = [
        'receiver_id', 'from_user_id', 'from_node_id', 'receiver_node_id', 'slot_number',
        'commission_type', 'level', 'percent', 'amount', 'ewallet_log_id', 'description',
    ];

    public function receiver()
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    public function fromUser()
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    /** The income-wallet credit of this commission: gross_amount, admin_charge (5% fee), amount (net). */
    public function ewalletLog()
    {
        return $this->belongsTo(EarningWallet::class, 'ewallet_log_id');
    }
}
