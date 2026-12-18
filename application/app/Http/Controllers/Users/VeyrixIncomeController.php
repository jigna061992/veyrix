<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Models\EarningWallet;
use App\Models\User;
use App\Models\VeyrixOneStroke;
use App\Models\VeyrixPoolPayout;
use App\Models\VeyrixPoolRun;
use App\Models\VeyrixSlotNode;
use App\Models\VeyrixWithdrawal;
use App\Services\Veyrix\MockUsdtService;
use App\Services\Veyrix\VeyrixPoolService;
use App\Services\Veyrix\VeyrixSlotService;
use App\Services\Veyrix\VeyrixWithdrawalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Veyrix user pages beyond slot purchase: Rebirth, One Stroke, Weekly Salary,
 * Weekly Reward, Weekly Lottery, Wallet & Transactions, Withdrawal.
 * Rules: config/veyrix.php, docs/veyrix-income-modules.md.
 */
class VeyrixIncomeController extends Controller
{
    public function __construct(
        protected VeyrixSlotService $slots,
        protected VeyrixPoolService $pools,
        protected VeyrixWithdrawalService $withdrawals
    ) {
    }

    // ---------------------------------------------------------------- Rebirth

    public function rebirth()
    {
        if (!$this->slots->enabled()) {
            return redirect('/dashboard');
        }

        $member = Auth::user();
        $from = (int) config('veyrix.rebirth.from_position', 12);
        $last = $this->slots->lastLevelCapacity();
        $needed = $last - $from + 1;

        $nodes = VeyrixSlotNode::where('user_id', $member->id)->orderBy('slot_number')->orderBy('cycle')->get()
            ->map(function ($n) use ($from, $needed) {
                $n->rebirth_progress = max(0, min($needed, (int) $n->level4_count - ($from - 1)));

                return $n;
            });

        return view('users.veyrix.rebirth', [
            'page_titel' => 'Rebirth',
            'nodes' => $nodes,
            'bySlot' => $nodes->groupBy('slot_number'),
            'rebirthIds' => $nodes->where('source', VeyrixSlotNode::SOURCE_REBIRTH)->count(),
            'completed' => $nodes->where('status', VeyrixSlotNode::STATUS_COMPLETED)->count(),
            'fundTotal' => (float) $nodes->sum('rebirth_fund'),
            'needed' => $needed,
            'from' => $from,
            'last' => $last,
            'capacity' => $this->slots->treeCapacity(),
        ]);
    }

    // ------------------------------------------------------------- One Stroke

    public function oneStroke()
    {
        if (!$this->slots->enabled()) {
            return redirect('/dashboard');
        }

        $member = Auth::user();
        $mock = app(MockUsdtService::class);
        $progress = $this->slots->slotProgress($member);
        $record = VeyrixOneStroke::where('user_id', $member->id)->first();
        [$chainMode, $chainBalance] = $this->chainWallet($member);

        $todayTurnover = $this->pools->business(now()->startOfDay(), now());
        $percent = (float) config('veyrix.one_stroke.pool_percent', 2.5);
        $todayPool = round($todayTurnover * $percent / 100, 4);
        $activeMembers = VeyrixOneStroke::where('status', VeyrixOneStroke::STATUS_ACTIVE)->count();

        return view('users.veyrix.one-stroke', [
            'page_titel' => 'One Stroke',
            'bundle' => $this->slots->oneStrokeBundle(),
            'slotAmounts' => $this->slots->slots(),
            'record' => $record,
            'canBuy' => $record === null && (int) $progress['current_slot'] === 0,
            'progress' => $progress,
            'demoMode' => $mock->isDemoMode(),
            'chainMode' => $chainMode,
            'memberWallet' => strtolower(explode('-', (string) $member->username)[0]),
            'mockBalance' => $chainMode ? $chainBalance : $mock->balance((int) $member->id),
            'faucetMax' => $chainMode ? (float) config('veyrix.chain.faucet_max', 10000) : (float) config('veyrix.mock_usdt.faucet_max_per_request', 10000),
            'percent' => $percent,
            'capMultiplier' => (float) config('veyrix.one_stroke.cap_multiplier', 2),
            'todayTurnover' => $todayTurnover,
            'todayPool' => $todayPool,
            'activeMembers' => $activeMembers,
            'history' => VeyrixPoolPayout::where('user_id', $member->id)->where('type', VeyrixPoolRun::TYPE_ONE_STROKE)
                ->with('run')->orderBy('id', 'desc')->paginate(30),
        ]);
    }

    public function oneStrokeSubmit(Request $request)
    {
        try {
            if (!$this->slots->enabled()) {
                return response()->json(['success' => false, 'error' => 'Slot module is not enabled.']);
            }
            // Chain mode: buyOneStroke() was paid from MetaMask; read it in.
            if (app(\App\Services\Veyrix\Chain\VeyrixChain::class)->enabled()) {
                try {
                    app(\App\Services\Veyrix\Chain\VeyrixChainSync::class)->sync();
                } catch (\Throwable $e) {
                    Log::warning('Veyrix chain sync after One Stroke: '.$e->getMessage());
                }
                $ok = VeyrixOneStroke::where('user_id', Auth::id())->exists();

                return response()->json($ok
                    ? ['success' => true, 'message' => 'One Stroke done on chain! Slots 1–7 are active. You now share the daily One Stroke pool up to 2x.']
                    : ['success' => false, 'error' => 'Paid on chain; the panel has not read it yet. Reload in a minute.']);
            }
            if (!app(MockUsdtService::class)->isDemoMode()) {
                return response()->json(['success' => false, 'error' => 'One Stroke is available in demo mode only in this build.']);
            }

            $member = Auth::user();
            $result = $this->slots->purchaseOneStrokeWithMockUsdt($member);

            return response()->json([
                'success' => true,
                'message' => 'One Stroke done! Slots 1–7 activated ($'.number_format($result['total'], 2).'). You now share the daily One Stroke pool up to 2x.',
                'balance' => app(MockUsdtService::class)->balance((int) $member->id),
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('VeyrixIncomeController@oneStrokeSubmit: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json(['success' => false, 'error' => 'One Stroke failed. Nothing was charged.']);
        }
    }

    // ---------------------------------------------------------- Weekly Salary

    public function salary()
    {
        if (!$this->slots->enabled()) {
            return redirect('/dashboard');
        }

        $member = Auth::user();
        $week = $this->pools->currentWeek();
        $counts = $this->pools->activeDirectCounts(now());
        $active = array_flip($this->pools->activeMemberIds(now()));
        $directs = (int) ($counts[$member->id] ?? 0);
        $paid = $this->pools->salaryWeeksPaid((int) $member->id);
        $maxWeeks = (int) config('veyrix.salary.max_weeks', 16);

        $stages = [];
        foreach ((array) config('veyrix.salary.stages', []) as $stage => $need) {
            $eligibleNow = 0;
            foreach ($counts as $uid => $c) {
                if ($c >= (int) $need && isset($active[(int) $uid])) {
                    $eligibleNow++;
                }
            }
            $weeksPaid = (int) ($paid[$stage] ?? 0);
            $reached = $directs >= (int) $need && isset($active[(int) $member->id]);
            $stages[] = (object) [
                'stage' => (int) $stage,
                'need' => (int) $need,
                'reached' => $reached,
                'weeks_paid' => $weeksPaid,
                'weeks_left' => max(0, $maxWeeks - $weeksPaid),
                'eligible_now' => $eligibleNow,
                'estimate' => ($reached && $weeksPaid < $maxWeeks && $eligibleNow > 0) ? $week->salary_pool / $eligibleNow : 0,
            ];
        }

        return view('users.veyrix.weekly-salary', [
            'page_titel' => 'Weekly Salary',
            'week' => $week,
            'directs' => $directs,
            'stage' => $this->pools->salaryStageFor($directs),
            'stages' => $stages,
            'maxWeeks' => $maxWeeks,
            'percent' => (float) config('veyrix.salary.pool_percent', 1),
            'total' => $this->pools->payoutTotals((int) $member->id)[VeyrixPoolRun::TYPE_SALARY],
            'history' => VeyrixPoolPayout::where('user_id', $member->id)->where('type', VeyrixPoolRun::TYPE_SALARY)
                ->with('run')->orderBy('id', 'desc')->paginate(30),
        ]);
    }

    // ---------------------------------------------------- Weekly Reward / Lottery

    public function weeklyReward()
    {
        if (!$this->slots->enabled()) {
            return redirect('/dashboard');
        }

        $member = Auth::user();
        $summary = $this->pools->dashboardSummary($member);
        // Live ranking: most directs first (same order the week close pays in)
        $ranking = $this->pools->weeklyRewardRanking(now());
        $eligibleCount = count($ranking);
        $myRank = null;
        foreach ($ranking as $i => $row) {
            if ($row->user_id === (int) $member->id) {
                $myRank = $i + 1;
                break;
            }
        }
        $leaders = array_slice($ranking, 0, 10);
        $names = User::whereIn('id', array_map(fn ($r) => $r->user_id, $leaders))->pluck('system_id', 'id');
        foreach ($leaders as $row) {
            $row->system_id = $names[$row->user_id] ?? null;
        }

        return view('users.veyrix.weekly-reward', [
            'page_titel' => 'Weekly Reward',
            'week' => $this->pools->currentWeek(),
            'summary' => $summary,
            'ranks' => (array) config('veyrix.weekly_reward.ranks', []),
            'eligibleCount' => $eligibleCount,
            'leaders' => $leaders,
            'myRank' => $myRank,
            'results' => $this->resultsFor(VeyrixPoolRun::TYPE_WEEKLY_REWARD),
            'myWins' => VeyrixPoolPayout::where('user_id', $member->id)->where('type', VeyrixPoolRun::TYPE_WEEKLY_REWARD)
                ->with('run')->orderBy('id', 'desc')->get(),
        ]);
    }

    public function lottery()
    {
        if (!$this->slots->enabled()) {
            return redirect('/dashboard');
        }

        $member = Auth::user();
        $slots = (array) config('veyrix.lottery.required_slots', [1, 2]);

        return view('users.veyrix.weekly-lottery', [
            'page_titel' => 'Weekly Lottery',
            'week' => $this->pools->currentWeek(),
            'summary' => $this->pools->dashboardSummary($member),
            'requiredSlots' => $slots,
            'slotAmounts' => $this->slots->slots(),
            'entries' => count($this->pools->ownersOfSlots($slots, now())),
            'percent' => (float) config('veyrix.lottery.pool_percent', 1),
            'results' => $this->resultsFor(VeyrixPoolRun::TYPE_LOTTERY),
            'myWins' => VeyrixPoolPayout::where('user_id', $member->id)->where('type', VeyrixPoolRun::TYPE_LOTTERY)
                ->with('run')->orderBy('id', 'desc')->get(),
        ]);
    }

    // ------------------------------------------------- Wallet & Transactions

    public function wallet()
    {
        if (!$this->slots->enabled()) {
            return redirect('/dashboard');
        }

        $member = Auth::user();
        $types = (array) config('veyrix.earning_types', []);
        $sums = EarningWallet::where('member_id', $member->id)->where('txn_type', 1)
            ->selectRaw('earning_type, SUM(amount) AS t')->groupBy('earning_type')->pluck('t', 'earning_type');

        $labels = [
            'direct' => 'Direct Commission', 'level' => 'Level Commission', 'salary' => 'Weekly Salary',
            'one_stroke' => 'One Stroke Reward', 'weekly_reward' => 'Weekly Reward', 'lottery' => 'Weekly Lottery',
        ];
        $breakdown = [];
        foreach ($labels as $key => $label) {
            $breakdown[] = (object) ['label' => $label, 'amount' => (float) ($sums[$types[$key] ?? -1] ?? 0)];
        }

        $mock = app(MockUsdtService::class);
        [$chainMode, $chainBalance] = $this->chainWallet($member);

        return view('users.veyrix.wallet', [
            'chainMode' => $chainMode,
            'chainBalance' => $chainBalance,
            'totalFee' => (float) EarningWallet::where('member_id', $member->id)->where('txn_type', 1)->sum('admin_charge'),
            'page_titel' => 'Wallet & Transactions',
            'balance' => $this->withdrawals->balance((int) $member->id),
            'totalIncome' => (float) EarningWallet::where('member_id', $member->id)->where('txn_type', 1)->sum('amount'),
            'totalWithdrawn' => (float) VeyrixWithdrawal::where('user_id', $member->id)->sum('amount'),
            'breakdown' => $breakdown,
            'typeNames' => array_flip($types),
            'labels' => $labels,
            'demoMode' => $mock->isDemoMode(),
            'mockBalance' => $mock->balance((int) $member->id),
            'logs' => EarningWallet::where('member_id', $member->id)->orderBy('id', 'desc')->paginate(30),
        ]);
    }

    // -------------------------------------------------------------- Withdraw

    public function withdraw()
    {
        if (!$this->slots->enabled()) {
            return redirect('/dashboard');
        }

        $member = Auth::user();
        $mock = app(MockUsdtService::class);

        return view('users.veyrix.withdraw', [
            'chainMode' => app(\App\Services\Veyrix\Chain\VeyrixChain::class)->enabled(),
            'page_titel' => 'Withdraw',
            'balance' => $this->withdrawals->balance((int) $member->id),
            'feePercent' => $this->withdrawals->feePercent(),
            'minAmount' => $this->withdrawals->minAmount(),
            'demoMode' => $mock->isDemoMode(),
            'mockBalance' => $mock->balance((int) $member->id),
            'history' => VeyrixWithdrawal::where('user_id', $member->id)->orderBy('id', 'desc')->paginate(30),
            'totalWithdrawn' => (float) VeyrixWithdrawal::where('user_id', $member->id)->sum('amount'),
            'totalFee' => (float) VeyrixWithdrawal::where('user_id', $member->id)->sum('fee'),
        ]);
    }

    public function withdrawSubmit(Request $request)
    {
        try {
            if (!$this->slots->enabled()) {
                return response()->json(['success' => false, 'error' => 'Module is not enabled.']);
            }
            $amount = (float) $request->input('amount');
            if ($amount <= 0) {
                return response()->json(['success' => false, 'error' => 'Enter an amount to withdraw.']);
            }

            $w = $this->withdrawals->withdraw(Auth::user(), $amount);

            return response()->json([
                'success' => true,
                'message' => 'Withdrawal done: $'.number_format($w->amount, 2).' − '.rtrim(rtrim(number_format($w->fee_percent, 2), '0'), '.').'% fee ($'
                    .number_format($w->fee, 2).') = $'.number_format($w->net_amount, 2).' sent to your demo wallet.',
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('VeyrixIncomeController@withdrawSubmit: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return response()->json(['success' => false, 'error' => 'Withdrawal failed. Nothing was deducted.']);
        }
    }

    // ------------------------------------------------------------- internals

    /** Chain mode: [true, the member's Mock USDT balance on chain]; else [false, 0]. */
    protected function chainWallet($member): array
    {
        $chain = app(\App\Services\Veyrix\Chain\VeyrixChain::class);
        if (!$chain->enabled()) {
            return [false, 0.0];
        }
        try {
            return [true, (float) $chain->usdtBalance($chain->normalize($member->username))];
        } catch (\Throwable $e) {
            Log::warning('Veyrix chain balance: '.$e->getMessage());

            return [true, 0.0];
        }
    }

    /** Last 10 runs of a draw with their winners (shown as System ID). */
    protected function resultsFor(string $type)
    {
        return VeyrixPoolRun::where('type', $type)->orderBy('period_start', 'desc')->limit(10)
            ->with(['payouts' => fn ($q) => $q->orderBy('rank'), 'payouts.user' => fn ($q) => $q->select('id', 'system_id', 'username')])
            ->get();
    }
}
