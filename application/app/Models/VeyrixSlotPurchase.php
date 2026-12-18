<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Veyrix Slot Module — one verified on-chain slot payment.
 */
class VeyrixSlotPurchase extends Model
{
    protected $table = 'veyrix_slot_purchases';

    protected $fillable = [
        'user_id', 'slot_number', 'amount', 'tx_hash', 'payment_mode', 'from_wallet', 'to_wallet', 'node_id',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function node()
    {
        return $this->belongsTo(VeyrixSlotNode::class, 'node_id');
    }
}
