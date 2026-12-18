<?php

namespace App\Services\Veyrix;

use App\Models\User;
use App\Models\VeyrixOneStroke;
use App\Models\VeyrixPoolPayout;
use App\Models\VeyrixPoolRun;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Veyrix pool incomes (docs/veyrix-income-modules.md):
 *
 *  Weekly (run once per Monday–Sunday week, by `php artisan veyrix:close-week`)
 *   - Weekly Salary (Royalty): 4 stages (10 / 30 / 60 / 100 directs), each a
 *     1% pool of the weekly business shared equally; max 16 payouts per stage.
 *   - Weekly Reward: the 3 members with the MOST directs (min 2 directs) win:
 *     1st 1%, 2nd 0.6%, 3rd 0.4% of the weekly business. Equal direct counts:
 *     whoever reached that count first ranks higher (then the older member).
 *   - Weekly Lottery: members holding Slot 1 + Slot 2 enter; 1 random winner
 *     takes the 1% pool.
 *  Daily (by `php artisan veyrix:close-day`)
 *   - One Stroke: 2.5% of the day's turnover shared equally by One Stroke
 *     members until each reaches 2x.
 *
 * "Business" = value of every slot ID (paid + rebirth) created in the period.
 * "Direct" = a direct referral who has activated at least one Veyrix slot.
 * Anything not paid out (no eligible member, rounding, cap) stays with the
 * company and is recorded in veyrix_pool_runs.company_amount.
 */
class VeyrixPoolService
{
    protected const LOCK_NAME = 'veyrix_pools';

    public function __construct(protected VeyrixSlotService $slots)
    {
    }

    // ------------------------------------------------------------------
    // Periods & counts
    // ------------------------------------------------------------------

    /** @return array{0: Carbon, 1: Carbon} Monday 00:00:00 .. Sunday 23:59:59 */
    public function weekBounds(?Carbon $anyDay = null): array
    {
        $day = ($anyDay ?? now())->copy();

        // Chain mode: the contract's week starts Monday 00:00 UTC (05:30 IST)
        if (config('veyrix.payment_mode') === 'chain') {
            $tz = $day->getTimezone();
            $u = $day->copy()->utc();

            return [$u->copy()->startOfWeek(Carbon::MONDAY)->startOfDay()->setTimezone($tz), $u->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay()->setTimezone($tz)];
        }

        return [$day->copy()->startOfWeek(Carbon::MONDAY)->startOfDay(), $day->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay()];
    }

    public function business(Carbon $from, Carbon $to): float
    {
        return $this->slots->businessBetween($from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s'));
    }

    /** user_id => number of directs who had activated a slot by $asOf. */
    public function activeDirectCounts(Carbon $asOf): array
    {
        $first = DB::table('veyrix_slot_purchases')->selectRaw('user_id, MIN(created_at) AS first_at')->groupBy('user_id');

        return DB::table('users as u')
            ->joinSub($first, 'f', 'f.user_id', '=', 'u.id')
            ->where('f.first_at', '<=', $asOf->format('Y-m-d H:i:s'))
            ->where('u.referral_id', '>', 0)
            ->groupBy('u.referral_id')
            ->selectRaw('u.referral_id AS rid, COUNT(*) AS c')
            ->pluck('c', 'rid')
            ->map(fn ($c) => (int) $c)
            ->all();
    }

    /**
     * Weekly Reward ranking of the week that contains $asOf (same rule as the
     * VeyrixCore contract): NEW directs of that week only — a direct counts in
     * the week of their first slot purchase. Most new directs = 1st (1%), then
     * 2nd (0.6%), 3rd (0.4%); at least min_directs. Equal count: the member
     * who reached it first ranks higher, then the lower user id.
     * @return object[] {user_id, directs, reached_at}
     */
    public function weeklyRewardRanking(Carbon $asOf): array
    {
        $minDirects = max(0, (int) config('veyrix.weekly_reward.min_directs', 2));
        [$weekStart] = $this->weekBounds($asOf);
        $from = $weekStart->format('Y-m-d H:i:s');
        $at = $asOf->format('Y-m-d H:i:s');
        $first = DB::table('veyrix_slot_purchases')
            ->selectRaw('user_id, MIN(created_at) AS first_at')->groupBy('user_id');

        return DB::table('users as u')
            ->joinSub($first, 'f', 'f.user_id', '=', 'u.id')
            ->where('u.referral_id', '>', 0)
            ->whereBetween('f.first_at', [$from, $at])
            ->groupBy('u.referral_id')
            ->havingRaw('COUNT(*) >= ?', [$minDirects])
            ->selectRaw('u.referral_id AS user_id, COUNT(*) AS directs, MAX(f.first_at) AS reached_at')
            ->orderByDesc('directs')->orderBy('reached_at')->orderBy('u.referral_id')
            ->get()
            ->map(fn ($r) => (object) ['user_id' => (int) $r->user_id, 'directs' => (int) $r->directs, 'reached_at' => $r->reached_at])
            ->all();
    }

    /** New directs of $userId in the week that contains $asOf (first slot bought that week). */
    public function weekDirectCount(int $userId, ?Carbon $asOf = null): int
    {
        $asOf = $asOf ?? now();
        [$weekStart] = $this->weekBounds($asOf);
        $first = DB::table('veyrix_slot_purchases')->selectRaw('user_id, MIN(created_at) AS first_at')->groupBy('user_id');

        return (int) DB::table('users as u')
            ->joinSub($first, 'f', 'f.user_id', '=', 'u.id')
            ->where('u.referral_id', $userId)
            ->whereBetween('f.first_at', [$weekStart->format('Y-m-d H:i:s'), $asOf->format('Y-m-d H:i:s')])
            ->count();
    }

    public function activeDirectCount(int $userId, ?Carbon $asOf = null): int
    {
        return (int) ($this->activeDirectCounts($asOf ?? now())[$userId] ?? 0);
    }

    /** Members with at least one Veyrix slot by $asOf. @return int[] */
    public function activeMemberIds(Carbon $asOf): array
    {
        return DB::table('veyrix_slot_purchases')
            ->where('created_at', '<=', $asOf->format('Y-m-d H:i:s'))
            ->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Members who own every slot in $slotNumbers by $asOf. @return int[] */
    public function ownersOfSlots(array $slotNumbers, Carbon $asOf): array
    {
        $slotNumbers = array_values(array_unique(array_map('intval', $slotNumbers)));

        return DB::table('veyrix_slot_purchases')
            ->whereIn('slot_number', $slotNumbers)
            ->where('created_at', '<=', $asOf->format('Y-m-d H:i:s'))
            ->groupBy('user_id')
            ->havingRaw('COUNT(DISTINCT slot_number) = ?', [count($slotNumbers)])
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Highest salary stage reached with $directs (0 = none). */
    public function salaryStageFor(int $directs): int
    {
        $stage = 0;
        foreach ((array) config('veyrix.salary.stages', []) as $s => $need) {
            if ($directs >= (int) $need) {
                $stage = max($stage, (int) $s);
            }
        }

        return $stage;
    }

    /** stage => weeks already paid to $userId */
    public function salaryWeeksPaid(int $userId): array
    {
        return VeyrixPoolPayout::where('user_id', $userId)->where('type', VeyrixPoolRun::TYPE_SALARY)
            ->selectRaw('stage, COUNT(*) AS c')->groupBy('stage')->pluck('c', 'stage')
            ->map(fn ($c) => (int) $c)->all();
    }

    // ------------------------------------------------------------------
    // Weekly close
    // ------------------------------------------------------------------

    /**
     * Pays Weekly Salary, Weekly Reward and Weekly Lottery for the week that
     * contains $anyDay. Each pool runs once per week (re-running skips it).
     * A week that has not ended yet is refused unless $allowOpen (demo/testing).
     */
    public function closeWeek(Carbon $anyDay, bool $allowOpen = false): array
    {
        if (config('veyrix.payment_mode') === 'chain') {
            throw new RuntimeException('Chain mode: the VeyrixCore contract closes days/weeks and pays the pools itself (run()). Laravel only syncs them.');
        }
        [$start, $end] = $this->weekBounds($anyDay);
        if (!$allowOpen && $end->isFuture()) {
            throw new RuntimeException('Week '.$start->toDateString().' – '.$end->toDateString().' has not ended yet.');
        }

        return $this->withPoolLock(function () use ($start, $end) {
            return DB::transaction(function () use ($start, $end) {
                $business = $this->business($start, $end);

                return [
                    'week' => $start->toDateString().' – '.$end->toDateString(),
                    'business' => $business,
                    'salary' => $this->runSalary($start, $end, $business),
                    'weekly_reward' => $this->runWeeklyReward($start, $end, $business),
                    'lottery' => $this->runLottery($start, $end, $business),
                ];
            });
        });
    }

    protected function runSalary(Carbon $start, Carbon $end, float $business): array
    {
        $percent = (float) config('veyrix.salary.pool_percent', 1);
        $maxWeeks = (int) config('veyrix.salary.max_weeks', 16);
        $directs = $this->activeDirectCounts($end);
        $active = array_flip($this->activeMemberIds($end));
        $report = [];

        foreach ((array) config('veyrix.salary.stages', []) as $stage => $need) {
            $stage = (int) $stage;
            if ($this->runExists(VeyrixPoolRun::TYPE_SALARY, $start, $stage)) {
                $report[$stage] = 'already paid';
                continue;
            }

            $paidWeeks = VeyrixPoolPayout::where('type', VeyrixPoolRun::TYPE_SALARY)->where('stage', $stage)
                ->selectRaw('user_id, COUNT(*) AS c')->groupBy('user_id')->pluck('c', 'user_id');

            $eligible = [];
            foreach ($directs as $userId => $count) {
                if ($count >= (int) $need && isset($active[(int) $userId]) && (int) ($paidWeeks[$userId] ?? 0) < $maxWeeks) {
                    $eligible[] = (int) $userId;
                }
            }

            $pool = $this->percentOf($business, $percent);
            $share = count($eligible) > 0 ? floor($pool / count($eligible) * 10000) / 10000 : 0.0;
            $run = $this->createRun(VeyrixPoolRun::TYPE_SALARY, $start, $end, $stage, $business, $percent, $pool, count($eligible));

            $paid = 0.0;
            foreach ($eligible as $userId) {
                $week = (int) ($paidWeeks[$userId] ?? 0) + 1;
                $paid += $this->pay($run, $userId, $share, $stage, null,
                    'Weekly Salary Stage '.$stage.' ('.$this->pct($percent).' pool, week '.$week.'/'.$maxWeeks.') — '.$this->weekLabel($start, $end));
            }
            $this->finishRun($run, $paid);
            $report[$stage] = ['eligible' => count($eligible), 'pool' => $pool, 'each' => $share];
        }

        return $report;
    }

    protected function runWeeklyReward(Carbon $start, Carbon $end, float $business)
    {
        if ($this->runExists(VeyrixPoolRun::TYPE_WEEKLY_REWARD, $start, 0)) {
            return 'already paid';
        }

        $ranks = (array) config('veyrix.weekly_reward.ranks', [1 => 1, 2 => 0.6, 3 => 0.4]);
        ksort($ranks);
        $eligible = $this->weeklyRewardRanking($end);

        $totalPercent = array_sum(array_map('floatval', $ranks));
        $pool = $this->percentOf($business, $totalPercent);
        $run = $this->createRun(VeyrixPoolRun::TYPE_WEEKLY_REWARD, $start, $end, 0, $business, $totalPercent, $pool, count($eligible));

        // Top members by direct count (not random): 1st = most directs
        $winners = array_slice(array_map(fn ($r) => $r->user_id, $eligible), 0, count($ranks));
        $directsOf = array_column(array_map(fn ($r) => (array) $r, $eligible), 'directs', 'user_id');
        $paid = 0.0;
        $out = [];
        $i = 0;
        foreach ($ranks as $rank => $percent) {
            if (!isset($winners[$i])) {
                break;
            }
            $amount = $this->percentOf($business, (float) $percent);
            $paid += $this->pay($run, $winners[$i], $amount, null, (int) $rank,
                'Weekly Reward — '.$this->ordinal((int) $rank).' place, '.$directsOf[$winners[$i]].' directs ('.$this->pct((float) $percent).' of weekly business) — '.$this->weekLabel($start, $end));
            $out[(int) $rank] = ['user_id' => $winners[$i], 'directs' => $directsOf[$winners[$i]], 'amount' => $amount];
            $i++;
        }
        $this->finishRun($run, $paid);

        return ['eligible' => count($eligible), 'pool' => $pool, 'winners' => $out];
    }

    protected function runLottery(Carbon $start, Carbon $end, float $business)
    {
        if ($this->runExists(VeyrixPoolRun::TYPE_LOTTERY, $start, 0)) {
            return 'already paid';
        }

        $percent = (float) config('veyrix.lottery.pool_percent', 1);
        $entries = $this->ownersOfSlots((array) config('veyrix.lottery.required_slots', [1, 2]), $end);
        $pool = $this->percentOf($business, $percent);
        $run = $this->createRun(VeyrixPoolRun::TYPE_LOTTERY, $start, $end, 0, $business, $percent, $pool, count($entries));

        $winner = $this->pickRandom($entries, 1)[0] ?? null;
        $paid = 0.0;
        if ($winner !== null) {
            $paid = $this->pay($run, $winner, $pool, null, 1,
                'Weekly Lottery winner ('.$this->pct($percent).' pool, '.count($entries).' entries) — '.$this->weekLabel($start, $end));
        }
        $this->finishRun($run, $paid);

        return ['entries' => count($entries), 'pool' => $pool, 'winner' => $winner];
    }

    // ------------------------------------------------------------------
    // Daily close — One Stroke
    // ------------------------------------------------------------------

    public function closeDay(Carbon $day, bool $allowOpen = false): array
    {
        if (config('veyrix.payment_mode') === 'chain') {
            throw new RuntimeException('Chain mode: the VeyrixCore contract closes days/weeks and pays the pools itself (run()). Laravel only syncs them.');
        }
        $start = $day->copy()->startOfDay();
        $end = $day->copy()->endOfDay();
        if (!$allowOpen && $end->isFuture()) {
            throw new RuntimeException('Day '.$start->toDateString().' has not ended yet.');
        }

        return $this->withPoolLock(function () use ($start, $end) {
            return DB::transaction(function () use ($start, $end) {
                if ($this->runExists(VeyrixPoolRun::TYPE_ONE_STROKE, $start, 0)) {
                    return ['day' => $start->toDateString(), 'one_stroke' => 'already paid'];
                }

                $percent = (float) config('veyrix.one_stroke.pool_percent', 2.5);
                $turnover = $this->business($start, $end);
                $pool = $this->percentOf($turnover, $percent);

                $members = VeyrixOneStroke::where('status', VeyrixOneStroke::STATUS_ACTIVE)
                    ->where('qualified_at', '<=', $end->format('Y-m-d H:i:s'))
                    ->lockForUpdate()->orderBy('id')->get();

                $run = $this->createRun(VeyrixPoolRun::TYPE_ONE_STROKE, $start, $end, 0, $turnover, $percent, $pool, $members->count());
                $share = $members->count() > 0 ? floor($pool / $members->count() * 10000) / 10000 : 0.0;

                $paid = 0.0;
                foreach ($members as $m) {
                    $left = max(0, round((float) $m->cap - (float) $m->earned, 4));
                    $amount = min($share, $left);
                    if ($amount <= 0) {
                        continue;
                    }
                    $paid += $this->pay($run, (int) $m->user_id, $amount, null, null,
                        'One Stroke Reward ('.$this->pct($percent).' of '.$start->format('d M Y').' turnover) — earned '
                        .number_format((float) $m->earned + $amount, 2).' / '.number_format((float) $m->cap, 2));
                    $m->earned = round((float) $m->earned + $amount, 4);
                    if ((float) $m->earned + 0.0001 >= (float) $m->cap) {
                        $m->status = VeyrixOneStroke::STATUS_COMPLETED;
                        $m->completed_at = now();
                    }
                    $m->save();
                }
                $this->finishRun($run, $paid);

                return ['day' => $start->toDateString(), 'turnover' => $turnover, 'pool' => $pool, 'members' => $members->count(), 'each' => $share];
            });
        });
    }

    // ------------------------------------------------------------------
    // Read helpers for pages
    // ------------------------------------------------------------------

    /** type => total received by $userId */
    public function payoutTotals(int $userId): array
    {
        $rows = VeyrixPoolPayout::where('user_id', $userId)->selectRaw('type, SUM(amount) AS t')->groupBy('type')->pluck('t', 'type');

        return [
            VeyrixPoolRun::TYPE_SALARY => (float) ($rows[VeyrixPoolRun::TYPE_SALARY] ?? 0),
            VeyrixPoolRun::TYPE_ONE_STROKE => (float) ($rows[VeyrixPoolRun::TYPE_ONE_STROKE] ?? 0),
            VeyrixPoolRun::TYPE_WEEKLY_REWARD => (float) ($rows[VeyrixPoolRun::TYPE_WEEKLY_REWARD] ?? 0),
            VeyrixPoolRun::TYPE_LOTTERY => (float) ($rows[VeyrixPoolRun::TYPE_LOTTERY] ?? 0),
        ];
    }

    /** Running week: dates, business so far, and the pools it would make now. */
    public function currentWeek(): object
    {
        [$start, $end] = $this->weekBounds();
        $business = $this->business($start, now());
        $rankTotal = array_sum(array_map('floatval', (array) config('veyrix.weekly_reward.ranks', [])));

        return (object) [
            'start' => $start,
            'end' => $end,
            'business' => $business,
            'salary_pool' => $this->percentOf($business, (float) config('veyrix.salary.pool_percent', 1)),
            'reward_pool' => $this->percentOf($business, $rankTotal),
            'lottery_pool' => $this->percentOf($business, (float) config('veyrix.lottery.pool_percent', 1)),
        ];
    }

    /** Weekly Reward + Lottery figures for the dashboard cards. */
    public function dashboardSummary(User $user): object
    {
        $week = $this->currentWeek();
        $totals = $this->payoutTotals((int) $user->id);
        $directs = $this->activeDirectCount((int) $user->id);
        $weekDirects = $this->weekDirectCount((int) $user->id);
        $lotterySlots = (array) config('veyrix.lottery.required_slots', [1, 2]);

        return (object) [
            'week_end' => $week->end,
            'directs' => $directs,
            'week_directs' => $weekDirects, // new directs this week (Weekly Reward)
            'reward_required' => (int) config('veyrix.weekly_reward.min_directs', 2),
            'reward_eligible' => $weekDirects >= (int) config('veyrix.weekly_reward.min_directs', 2),
            'reward_pool' => $week->reward_pool,
            'reward_won' => $totals[VeyrixPoolRun::TYPE_WEEKLY_REWARD],
            'lottery_eligible' => in_array((int) $user->id, $this->ownersOfSlots($lotterySlots, now()), true),
            'lottery_pool' => $week->lottery_pool,
            'lottery_won' => $totals[VeyrixPoolRun::TYPE_LOTTERY],
            'payout_totals' => $totals,
        ];
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    protected function runExists(string $type, Carbon $start, int $stage): bool
    {
        return VeyrixPoolRun::where('type', $type)->where('period_start', $start->toDateString())->where('stage', $stage)->exists();
    }

    protected function createRun(string $type, Carbon $start, Carbon $end, int $stage, float $business, float $percent, float $pool, int $eligible): VeyrixPoolRun
    {
        return VeyrixPoolRun::create([
            'type' => $type,
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'stage' => $stage,
            'business' => $business,
            'pool_percent' => $percent,
            'pool_amount' => $pool,
            'eligible_count' => $eligible,
        ]);
    }

    protected function finishRun(VeyrixPoolRun $run, float $paid): void
    {
        $run->paid_amount = round($paid, 4);
        $run->company_amount = max(0, round((float) $run->pool_amount - $paid, 4));
        $run->save();
    }

    /** Credits the income wallet and records the payout. Returns the amount paid. */
    protected function pay(VeyrixPoolRun $run, int $userId, float $amount, ?int $stage, ?int $rank, string $description): float
    {
        $amount = round($amount, 4);
        if ($amount <= 0) {
            return 0.0;
        }

        $earningType = (int) config('veyrix.earning_types.'.$run->type, 0);
        $log = app('App\Http\Controllers\Users\EarningWalletController')->addearningwalletlog(
            $userId, 1, $earningType, $description, $amount, 0, 0, date('Y-m-d H:i:s')
        );

        VeyrixPoolPayout::create([
            'run_id' => $run->id,
            'type' => $run->type,
            'user_id' => $userId,
            'stage' => $stage,
            'rank' => $rank,
            'amount' => $amount,
            'ewallet_log_id' => $log->id ?? null,
            'description' => mb_substr($description, 0, 255),
        ]);

        return $amount;
    }

    /** Up to $n distinct random picks (Fisher–Yates with random_int). @return int[] */
    protected function pickRandom(array $ids, int $n): array
    {
        $ids = array_values($ids);
        for ($i = count($ids) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        }

        return array_slice($ids, 0, max(0, $n));
    }

    protected function withPoolLock(callable $callback)
    {
        $got = DB::selectOne('SELECT GET_LOCK(?, 60) AS l', [self::LOCK_NAME]);
        if ((int) ($got->l ?? 0) !== 1) {
            throw new RuntimeException('Another pool payout is running, try again shortly.');
        }
        try {
            return $callback();
        } finally {
            DB::select('SELECT RELEASE_LOCK(?)', [self::LOCK_NAME]);
        }
    }

    protected function percentOf(float $amount, float $percent): float
    {
        return round($amount * $percent / 100, 4);
    }

    protected function pct(float $p): string
    {
        return rtrim(rtrim(number_format($p, 3), '0'), '.').'%';
    }

    protected function ordinal(int $n): string
    {
        return $n.([1 => 'st', 2 => 'nd', 3 => 'rd'][$n] ?? 'th');
    }

    protected function weekLabel(Carbon $start, Carbon $end): string
    {
        return 'week '.$start->format('d M').' – '.$end->format('d M Y');
    }
}
