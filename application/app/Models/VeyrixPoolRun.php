<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Veyrix — one pool distribution (Weekly Salary stage, Weekly Reward,
 * Weekly Lottery or a One Stroke day). Unique per (type, period_start, stage).
 */
class VeyrixPoolRun extends Model
{
    public const TYPE_SALARY = 'salary';
    public const TYPE_WEEKLY_REWARD = 'weekly_reward';
    public const TYPE_LOTTERY = 'lottery';
    public const TYPE_ONE_STROKE = 'one_stroke';

    protected $table = 'veyrix_pool_runs';

    protected $fillable = [
        'type', 'period_start', 'period_end', 'stage', 'business', 'pool_percent', 'pool_amount',
        'eligible_count', 'paid_amount', 'company_amount',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
    ];

    public function payouts()
    {
        return $this->hasMany(VeyrixPoolPayout::class, 'run_id');
    }
}
