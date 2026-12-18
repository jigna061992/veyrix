<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Veyrix — what one member received from one pool run. */
class VeyrixPoolPayout extends Model
{
    protected $table = 'veyrix_pool_payouts';

    protected $fillable = [
        'run_id', 'type', 'user_id', 'stage', 'rank', 'amount', 'ewallet_log_id', 'description',
    ];

    public function run()
    {
        return $this->belongsTo(VeyrixPoolRun::class, 'run_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
