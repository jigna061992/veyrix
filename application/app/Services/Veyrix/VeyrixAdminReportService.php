<?php

namespace App\Services\Veyrix;

use App\Models\EarningWallet;
use App\Models\User;
use App\Models\VeyrixCommission;
use App\Models\VeyrixOneStroke;
use App\Models\VeyrixPoolRun;
use App\Models\VeyrixSlotNode;
use App\Models\VeyrixSlotPurchase;
use App\Models\VeyrixWithdrawal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Read-only figures for the Veyrix admin panel (dashboard, slot / commission /
 * pool reports). Business = value of slot IDs created (paid + rebirth).
 */
class VeyrixAdminReportService
{
    public function __construct(protected VeyrixSlotService $slots)
    {
    }

    public function overview(): object
    {
        $today = now()->toDateString();
        $types = (array) config('veyrix.earning_types', []);
        $incomeByType = EarningWallet::where('txn_type', 1)->whereIn('earning_type', array_values($types))
            ->selectRaw('earning_type, SUM(amount) AS t')->groupBy('earning_type')->pluck('t', 'earning_type');
        $income = [];
        foreach ($types as $key => $code) {
            $income[$key] = (float) ($incomeByType[$code] ?? 0);
        }

        $company = $this->companyIncome();

        return (object) [
            'members' => User::count(),
            'members_today' => User::whereDate('created_at', $today)->count(),
            'active' => (int) VeyrixSlotPurchase::distinct()->count('user_id'),
            'active_today' => (int) DB::table('veyrix_slot_purchases')
                ->selectRaw('user_id, MIN(created_at) AS f')->groupBy('user_id')->havingRaw('DATE(f) = ?', [$today])->get()->count(),
            'business_today' => $this->business(now()->startOfDay(), now()->endOfDay()),
            'business_week' => $this->business(now()->startOfWeek(Carbon::MONDAY), now()->endOfWeek(Carbon::SUNDAY)),
            'business_month' => $this->business(now()->startOfMonth(), now()->endOfMonth()),
            'business_total' => (float) VeyrixSlotNode::sum('amount'),
            'paid_business' => (float) VeyrixSlotPurchase::sum('amount'),
            'purchases' => VeyrixSlotPurchase::count(),
            'rebirth_ids' => VeyrixSlotNode::where('source', VeyrixSlotNode::SOURCE_REBIRTH)->count(),
            'completed_trees' => VeyrixSlotNode::where('status', VeyrixSlotNode::STATUS_COMPLETED)->count(),
            'income' => $income,
            'income_total' => array_sum($income),
            'rebirth_fund' => (float) VeyrixCommission::where('commission_type', VeyrixCommission::TYPE_REBIRTH)->sum('amount'),
            'withdrawn' => (float) VeyrixWithdrawal::sum('amount'),
            'withdrawn_net' => (float) VeyrixWithdrawal::sum('net_amount'),
            'withdraw_fee' => (float) VeyrixWithdrawal::sum('fee'),
            'withdrawals_today' => (float) VeyrixWithdrawal::whereDate('created_at', $today)->sum('amount'),
            'balance_outstanding' => (float) EarningWallet::where('txn_type', 1)->sum('amount') - (float) EarningWallet::where('txn_type', 2)->sum('amount'),
            'company' => $company,
            'one_stroke_members' => VeyrixOneStroke::count(),
            'one_stroke_active' => VeyrixOneStroke::where('status', VeyrixOneStroke::STATUS_ACTIVE)->count(),
            'mock_in_wallets' => (float) DB::table('veyrix_mock_usdt_ledger as l')
                ->joinSub(DB::table('veyrix_mock_usdt_ledger')->selectRaw('MAX(id) AS id')->groupBy('user_id'), 'm', 'm.id', '=', 'l.id')
                ->sum('l.balance_after'),
        ];
    }

    /** Company share of slots + unpaid pool money + withdrawal fees. */
    public function companyIncome(?Carbon $from = null, ?Carbon $to = null): object
    {
        $c = VeyrixCommission::where('commission_type', VeyrixCommission::TYPE_COMPANY);
        $p = VeyrixPoolRun::query();
        $w = VeyrixWithdrawal::query();
        if ($from && $to) {
            $c->whereBetween('created_at', [$from, $to]);
            $p->whereBetween('period_start', [$from->toDateString(), $to->toDateString()]);
            $w->whereBetween('created_at', [$from, $to]);
        }
        $slotShare = (float) $c->sum('amount');
        $poolLeft = (float) $p->sum('company_amount');
        $fees = (float) $w->sum('fee');

        // Chain mode: the company rows are the USDT the contract really sent to the
        // company, which already includes the unpaid pool money (and 5% payout fees).
        // Split it instead of adding the pool money a second time.
        if (config('veyrix.payment_mode') === 'chain') {
            // 5% of every member payout (direct, level, pools) -> company
            $e = EarningWallet::where('txn_type', 1)->whereIn('earning_type', array_values((array) config('veyrix.earning_types', [])));
            if ($from && $to) {
                $e->whereBetween('created_at', [$from, $to]);
            }
            $payoutFee = (float) $e->sum('admin_charge');

            return (object) ['slot_share' => $slotShare - $poolLeft - $payoutFee, 'pool_left' => $poolLeft, 'payout_fee' => $payoutFee, 'withdraw_fee' => $fees, 'total' => $slotShare + $fees];
        }

        return (object) ['slot_share' => $slotShare, 'pool_left' => $poolLeft, 'payout_fee' => 0.0, 'withdraw_fee' => $fees, 'total' => $slotShare + $poolLeft + $fees];
    }

    public function business(Carbon $from, Carbon $to): float
    {
        return (float) VeyrixSlotNode::whereBetween('created_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')])->sum('amount');
    }

    /** [['label' => 'Mon', 'date' => 'Y-m-d', 'amount' => float], ...] oldest first */
    public function dailyBusiness(int $days = 7, ?Carbon $end = null): array
    {
        $end = ($end ?? now())->copy()->endOfDay();
        $start = $end->copy()->subDays($days - 1)->startOfDay();
        $rows = VeyrixSlotNode::whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) AS d, SUM(amount) AS t, COUNT(*) AS c')->groupBy('d')->get()->keyBy('d');

        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $key = $d->toDateString();
            $out[] = ['label' => $d->format($days <= 7 ? 'D' : 'd M'), 'date' => $key, 'amount' => (float) ($rows[$key]->t ?? 0), 'ids' => (int) ($rows[$key]->c ?? 0)];
        }

        return $out;
    }

    /** Last $weeks weeks (Monday start), newest first. */
    public function weeklyBusiness(int $weeks = 12): array
    {
        $out = [];
        $start = now()->startOfWeek(Carbon::MONDAY);
        for ($i = 0; $i < $weeks; $i++) {
            $s = $start->copy()->subWeeks($i);
            $e = $s->copy()->endOfWeek(Carbon::SUNDAY);
            $runs = VeyrixPoolRun::where('period_start', $s->toDateString())
                ->whereIn('type', [VeyrixPoolRun::TYPE_SALARY, VeyrixPoolRun::TYPE_WEEKLY_REWARD, VeyrixPoolRun::TYPE_LOTTERY])->get();
            $out[] = (object) [
                'start' => $s, 'end' => $e,
                'business' => $this->business($s, $e),
                'closed' => $runs->isNotEmpty(),
                'paid' => (float) $runs->sum('paid_amount'),
                'company' => (float) $runs->sum('company_amount'),
                'running' => $i === 0,
            ];
        }

        return $out;
    }

    /** Per slot: holders, IDs, business, trees. */
    public function slotStats(): array
    {
        $purchases = VeyrixSlotPurchase::selectRaw('slot_number, COUNT(DISTINCT user_id) AS holders, COUNT(*) AS c, SUM(amount) AS t')
            ->groupBy('slot_number')->get()->keyBy('slot_number');
        $nodes = VeyrixSlotNode::selectRaw("slot_number, SUM(source = 'rebirth') AS rebirths, SUM(status = 'active') AS active, SUM(status = 'completed') AS completed, SUM(amount) AS t, COUNT(*) AS c")
            ->groupBy('slot_number')->get()->keyBy('slot_number');

        $out = [];
        foreach ($this->slots->slots() as $n => $amount) {
            $out[] = (object) [
                'slot' => $n,
                'amount' => $amount,
                'holders' => (int) ($purchases[$n]->holders ?? 0),
                'purchases' => (int) ($purchases[$n]->c ?? 0),
                'paid' => (float) ($purchases[$n]->t ?? 0),
                'ids' => (int) ($nodes[$n]->c ?? 0),
                'rebirths' => (int) ($nodes[$n]->rebirths ?? 0),
                'active_trees' => (int) ($nodes[$n]->active ?? 0),
                'completed_trees' => (int) ($nodes[$n]->completed ?? 0),
                'business' => (float) ($nodes[$n]->t ?? 0),
            ];
        }

        return $out;
    }

    /** Members with the most income (credits). */
    public function topEarners(int $limit = 10)
    {
        return EarningWallet::where('txn_type', 1)->selectRaw('member_id, SUM(amount) AS t')->groupBy('member_id')
            ->orderByDesc('t')->limit($limit)->get()
            ->map(function ($r) {
                $r->user = User::select('id', 'system_id', 'username')->find($r->member_id);

                return $r;
            });
    }

    /**
     * How many members have received each reward income (all time), from
     * veyrix_pool_payouts — filled by both the Laravel pool runs and the chain sync.
     *
     * @return array<string, object{members:int, payouts:int, amount:float}>
     */
    public function rewardWinners(): array
    {
        $rows = DB::table('veyrix_pool_payouts')
            ->selectRaw('type, COUNT(DISTINCT user_id) AS members, COUNT(*) AS payouts, COALESCE(SUM(amount), 0) AS amount')
            ->groupBy('type')->get()->keyBy('type');

        $out = [];
        foreach (['one_stroke', 'weekly_reward', 'lottery', 'salary'] as $type) {
            $r = $rows->get($type);
            $out[$type] = (object) [
                'members' => (int) ($r->members ?? 0),
                'payouts' => (int) ($r->payouts ?? 0),
                'amount' => (float) ($r->amount ?? 0),
            ];
        }

        return $out;
    }

    /** Members with the most active directs. */
    public function topSponsors(int $limit = 10)
    {
        $first = DB::table('veyrix_slot_purchases')->selectRaw('DISTINCT user_id');

        return DB::table('users as u')->joinSub($first, 'p', 'p.user_id', '=', 'u.id')
            ->where('u.referral_id', '>', 0)->groupBy('u.referral_id')
            ->selectRaw('u.referral_id AS sponsor_id, COUNT(*) AS c')->orderByDesc('c')->limit($limit)->get()
            ->map(function ($r) {
                $r->user = User::select('id', 'system_id', 'username')->find($r->sponsor_id);

                return $r;
            });
    }
}
