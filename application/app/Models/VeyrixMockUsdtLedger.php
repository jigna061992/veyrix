<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Veyrix demo mode — one movement in a member's Mock USDT wallet.
 */
class VeyrixMockUsdtLedger extends Model
{
    public const CREDIT = 'credit';
    public const DEBIT = 'debit';

    protected $table = 'veyrix_mock_usdt_ledger';

    protected $fillable = [
        'user_id', 'direction', 'reason', 'amount', 'balance_after', 'reference', 'description',
    ];
}
