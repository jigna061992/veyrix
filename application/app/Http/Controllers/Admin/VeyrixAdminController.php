<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EarningWallet;
use App\Models\User;
use App\Models\VeyrixAdminLog;
use App\Models\VeyrixCommission;
use App\Models\VeyrixMockUsdtLedger;
use App\Models\VeyrixOneStroke;
use App\Models\VeyrixPoolPayout;
use App\Models\VeyrixPoolRun;
use App\Models\VeyrixSlotNode;
use App\Models\VeyrixSlotPurchase;
use App\Models\VeyrixWithdrawal;
use App\Services\Veyrix\MockUsdtService;
use App\Services\Veyrix\VeyrixAdminReportService;
use App\Services\Veyrix\VeyrixPoolService;
use App\Services\Veyrix\VeyrixSettingsService;
use App\Services\Veyrix\VeyrixSlotService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Veyrix admin panel — read pages (docs/veyrix-admin-modules.md).
 * Actions (credit, manual activation, pool close, settings) are in
 * VeyrixAdminActionController.
 */
class VeyrixAdminController extends Controller
{
    public function __construct(
        protected VeyrixSlotService $slots,
        protected VeyrixPoolService $pools,
        protected VeyrixAdminReportService $reports
    ) {
    }

    // ------------------------------------------------------- Member Management

    public function members(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $purchased = DB::table('veyrix_slot_purchases')->select('user_id');

        $members = User::query()
            ->select('users.id', 'users.username', 'users.system_id', 'users.referral_id', 'users.current_slot', 'users.self_investment', 'users.created_at', 'users.activation_date')
            ->selectSub(DB::table('users as d')->whereColumn('d.referral_id', 'users.id')->selectRaw('COUNT(*)'), 'directs')
            ->selectSub(DB::table('ewallet_logs')->whereColumn('member_id', 'users.id')->where('txn_type', 1)->selectRaw('COALESCE(SUM(amount), 0)'), 'income')
            ->selectSub(DB::table('ewallet_logs')->whereColumn('member_id', 'users.id')->where('txn_type', 2)->selectRaw('COALESCE(SUM(amount), 0)'), 'debits')
            ->with(['referral' => fn ($r) => $r->select('id', 'system_id', 'username')])
            ->when($q !== '', function ($w) use ($q) {
                $w->where(function ($x) use ($q) {
                    $x->where('users.username', 'like', '%'.$q.'%')->orWhere('users.system_id', $q)->orWhere('users.id', ctype_digit($q) ? (int) $q : -1);
                });
            })
            ->when($status === 'active', fn ($w) => $w->whereIn('users.id', $purchased))
            ->when($status === 'inactive', fn ($w) => $w->whereNotIn('users.id', $purchased))
            ->orderBy('users.id', 'desc')
            ->paginate(50)->withQueryString();

        return view('admin.veyrix.members', [
            'title' => 'Member Management',
            'members' => $members,
            'q' => $q,
            'status' => $status,
            'counts' => (object) [
                'all' => User::count(),
                'active' => (int) VeyrixSlotPurchase::distinct()->count('user_id'),
            ],
        ]);
    }

    public function member(int $id)
    {
        $member = User::with(['referral' => fn ($r) => $r->select('id', 'system_id', 'username')])->findOrFail($id);
        $mock = app(MockUsdtService::class);
        $credit = (float) EarningWallet::where('member_id', $id)->where('txn_type', 1)->sum('amount');
        $debit = (float) EarningWallet::where('member_id', $id)->where('txn_type', 2)->sum('amount');

        return view('admin.veyrix.member', [
            'title' => 'Member '.($member->system_id ?: $member->id),
            'member' => $member,
            'progress' => $this->slots->slotProgress($member),
            'directs' => User::where('referral_id', $id)->select('id', 'system_id', 'username', 'current_slot', 'created_at')->orderBy('id')->get(),
            'activeDirects' => $this->pools->activeDirectCount($id),
            'income' => $this->slots->incomeTotals($id),
            'poolTotals' => $this->pools->payoutTotals($id),
            'balance' => $credit - $debit,
            'incomeTotal' => $credit,
            'mockBalance' => $mock->balance($id),
            'demoMode' => $mock->isDemoMode(),
            'oneStroke' => VeyrixOneStroke::where('user_id', $id)->first(),
            'purchases' => VeyrixSlotPurchase::where('user_id', $id)->orderBy('id', 'desc')->get(),
            'commissions' => VeyrixCommission::where('receiver_id', $id)->with(['fromUser' => fn ($u) => $u->select('id', 'system_id', 'username')])->orderBy('id', 'desc')->limit(30)->get(),
            'payouts' => VeyrixPoolPayout::where('user_id', $id)->with('run')->orderBy('id', 'desc')->limit(30)->get(),
            'withdrawals' => VeyrixWithdrawal::where('user_id', $id)->orderBy('id', 'desc')->limit(30)->get(),
            'ledger' => VeyrixMockUsdtLedger::where('user_id', $id)->orderBy('id', 'desc')->limit(20)->get(),
            'logs' => VeyrixAdminLog::where('user_id', $id)->orderBy('id', 'desc')->limit(20)->get(),
            'faucetMax' => (float) config('veyrix.mock_usdt.faucet_max_per_request', 10000),
        ]);
    }

    // --------------------------------------------------------- Slot Management

    public function slots()
    {
        return view('admin.veyrix.slots', [
            'title' => 'Slot Management',
            'stats' => $this->reports->slotStats(),
            'openEnd' => (int) config('veyrix.open_end_slot', 16),
            'capacity' => $this->slots->treeCapacity(),
            'tree' => (array) config('veyrix.tree', []),
        ]);
    }

    public function tree(Request $request)
    {
        $q = trim((string) $request->query('member', ''));
        $member = null;
        if ($q !== '') {
            $member = User::where('system_id', $q)->orWhere('username', $q)->orWhere('id', ctype_digit($q) ? (int) $q : -1)->first();
        }
        $slotNumber = max(1, (int) $request->query('slot', 1));
        $nodes = collect();
        $root = null;
        if ($member) {
            $nodes = VeyrixSlotNode::where('user_id', $member->id)->where('slot_number', $slotNumber)->orderBy('cycle')->get();
            $nodeId = (int) $request->query('id', 0);
            $root = $nodeId > 0 ? $nodes->firstWhere('id', $nodeId) : null;
            $root = $root ?? $nodes->firstWhere('status', VeyrixSlotNode::STATUS_ACTIVE) ?? $nodes->last();
        }

        return view('admin.veyrix.tree', [
            'title' => 'Slot Tree Viewer',
            'q' => $q,
            'member' => $member,
            'slotNumber' => $slotNumber,
            'slotAmounts' => $this->slots->slots(),
            'nodes' => $nodes,
            'root' => $root,
            'levels' => $root ? $this->slots->treeLevels($root) : [],
            'capacity' => $this->slots->treeCapacity(),
            'lastLevelCapacity' => $this->slots->lastLevelCapacity(),
            'rebirthFrom' => (int) config('veyrix.rebirth.from_position', 12),
            'levelPercents' => (array) config('veyrix.level_percents', []),
            'slotAmount' => $this->slots->slotAmount($slotNumber),
        ]);
    }

    // ------------------------------------------------ Payment & Stake Management

    public function purchases(Request $request)
    {
        [$from, $to] = $this->range($request, 3650);
        $rows = VeyrixSlotPurchase::query()
            ->with(['user' => fn ($u) => $u->select('id', 'system_id', 'username')])
            ->when($request->filled('slot'), fn ($w) => $w->where('slot_number', (int) $request->query('slot')))
            ->when($request->filled('mode'), fn ($w) => $w->where('payment_mode', $request->query('mode')))
            ->when($request->filled('q'), fn ($w) => $w->whereIn('user_id', $this->memberIds($request->query('q'))))
            ->whereBetween('created_at', [$from, $to]);

        $totals = (clone $rows)->selectRaw('COUNT(*) AS c, COALESCE(SUM(amount), 0) AS t')->first();

        return view('admin.veyrix.purchases', [
            'title' => 'Slot Purchases',
            'rows' => $rows->orderBy('id', 'desc')->paginate(50)->withQueryString(),
            'totals' => $totals,
            'slotAmounts' => $this->slots->slots(),
            'from' => $from, 'to' => $to,
            'explorer' => (string) config('blockchain.explorer_tx_url', 'https://bscscan.com/tx/'),
        ]);
    }

    public function mockLedger(Request $request)
    {
        $rows = VeyrixMockUsdtLedger::query()
            ->when($request->filled('q'), fn ($w) => $w->whereIn('user_id', $this->memberIds($request->query('q'))))
            ->when($request->filled('reason'), fn ($w) => $w->where('reason', $request->query('reason')));

        $users = User::whereIn('id', (clone $rows)->select('user_id'))->select('id', 'system_id', 'username')->get()->keyBy('id');

        return view('admin.veyrix.mock-ledger', [
            'title' => 'Mock USDT Ledger',
            'rows' => $rows->orderBy('id', 'desc')->paginate(50)->withQueryString(),
            'users' => $users,
            'reasons' => VeyrixMockUsdtLedger::distinct()->pluck('reason'),
            'demoMode' => app(MockUsdtService::class)->isDemoMode(),
            'totals' => (object) [
                'credit' => (float) VeyrixMockUsdtLedger::where('direction', 'credit')->sum('amount'),
                'debit' => (float) VeyrixMockUsdtLedger::where('direction', 'debit')->sum('amount'),
                'in_wallets' => $this->reports->overview()->mock_in_wallets,
            ],
        ]);
    }

    // ------------------------------------------------------- Commission Settings

    public function settings(VeyrixSettingsService $settings)
    {
        return view('admin.veyrix.settings', [
            'title' => 'Commission Settings',
            'groups' => $settings->grouped(),
            'slotAmounts' => $this->slots->slots(),
            'tree' => (array) config('veyrix.tree', []),
            'rebirth' => (array) config('veyrix.rebirth', []),
            'mode' => (string) config('veyrix.payment_mode', 'demo'),
            'chainMode' => config('veyrix.payment_mode') === 'chain',
            'enabled' => (bool) config('veyrix.enabled', false),
            'logs' => VeyrixAdminLog::where('action', 'settings')->orderBy('id', 'desc')->limit(15)->get(),
        ]);
    }

    public function commissions(Request $request)
    {
        [$from, $to] = $this->range($request, 3650);
        $type = (string) $request->query('type', '');
        $base = VeyrixCommission::query()
            ->when($type !== '', fn ($w) => $w->where('commission_type', $type))
            ->when($request->filled('slot'), fn ($w) => $w->where('slot_number', (int) $request->query('slot')))
            ->when($request->filled('q'), fn ($w) => $w->whereIn('receiver_id', $this->memberIds($request->query('q'))))
            ->whereBetween('created_at', [$from, $to]);

        $byType = (clone $base)->selectRaw('commission_type, SUM(amount) AS t, COUNT(*) AS c')->groupBy('commission_type')->get()->keyBy('commission_type');
        // 5% payout fee the company kept from these members' commissions
        $feeTotal = (float) \App\Models\EarningWallet::whereIn('id', (clone $base)->whereNotNull('ewallet_log_id')->select('ewallet_log_id'))->sum('admin_charge');

        return view('admin.veyrix.commissions', [
            'title' => 'Commission Report',
            'rows' => $base->with([
                'receiver' => fn ($u) => $u->select('id', 'system_id', 'username'),
                'fromUser' => fn ($u) => $u->select('id', 'system_id', 'username'),
                'ewalletLog' => fn ($q) => $q->select('id', 'gross_amount', 'admin_charge', 'amount'),
            ])->orderBy('id', 'desc')->paginate(50)->withQueryString(),
            'byType' => $byType,
            'feeTotal' => $feeTotal,
            'type' => $type,
            'slotAmounts' => $this->slots->slots(),
            'from' => $from, 'to' => $to,
        ]);
    }

    // ------------------------------------------------------ Rebirth & Auto Upgrade

    public function rebirth()
    {
        $from = (int) config('veyrix.rebirth.from_position', 12);
        $last = $this->slots->lastLevelCapacity();

        return view('admin.veyrix.rebirth', [
            'title' => 'Rebirth',
            'needed' => $last - $from + 1,
            'from' => $from,
            'last' => $last,
            'capacity' => $this->slots->treeCapacity(),
            'totals' => (object) [
                'rebirth_ids' => VeyrixSlotNode::where('source', VeyrixSlotNode::SOURCE_REBIRTH)->count(),
                'completed' => VeyrixSlotNode::where('status', VeyrixSlotNode::STATUS_COMPLETED)->count(),
                'fund' => (float) VeyrixCommission::where('commission_type', VeyrixCommission::TYPE_REBIRTH)->sum('amount'),
                'near' => VeyrixSlotNode::where('status', VeyrixSlotNode::STATUS_ACTIVE)->where('level4_count', '>=', $from - 1)->count(),
            ],
            'near' => VeyrixSlotNode::where('status', VeyrixSlotNode::STATUS_ACTIVE)->where('filled_count', '>', 0)
                ->with(['user' => fn ($u) => $u->select('id', 'system_id', 'username')])
                ->orderByDesc('filled_count')->limit(25)->get(),
            'rebirths' => VeyrixSlotNode::where('source', VeyrixSlotNode::SOURCE_REBIRTH)
                ->with(['user' => fn ($u) => $u->select('id', 'system_id', 'username')])
                ->orderBy('id', 'desc')->paginate(30),
        ]);
    }

    // ------------------------------------------------------------ Weekly Royalty

    public function royalty(Request $request)
    {
        $type = (string) $request->query('type', '');
        $counts = $this->pools->activeDirectCounts(now());
        $active = array_flip($this->pools->activeMemberIds(now()));
        $stages = (array) config('veyrix.salary.stages', []);
        $achievers = [];
        foreach ($counts as $uid => $c) {
            $stage = $this->pools->salaryStageFor((int) $c);
            if ($stage > 0 && isset($active[(int) $uid])) {
                $achievers[] = (object) ['user_id' => (int) $uid, 'directs' => (int) $c, 'stage' => $stage];
            }
        }
        usort($achievers, fn ($a, $b) => $b->directs <=> $a->directs);
        // Weekly Reward live ranking (most directs first, top 10 shown)
        $rewardRanking = array_slice($this->pools->weeklyRewardRanking(now()), 0, 10);
        $users = User::whereIn('id', array_merge(array_map(fn ($a) => $a->user_id, $achievers), array_map(fn ($r) => $r->user_id, $rewardRanking)))
            ->select('id', 'system_id', 'username')->get()->keyBy('id');

        return view('admin.veyrix.royalty', [
            'title' => 'Weekly Royalty & Pools',
            'week' => $this->pools->currentWeek(),
            'weeks' => $this->reports->weeklyBusiness(8),
            'type' => $type,
            'runs' => VeyrixPoolRun::when($type !== '', fn ($w) => $w->where('type', $type))
                ->orderBy('period_start', 'desc')->orderBy('type')->orderBy('stage')->paginate(30)->withQueryString(),
            'achievers' => $achievers,
            'rewardRanking' => $rewardRanking,
            'rewardRanks' => (array) config('veyrix.weekly_reward.ranks', []),
            'users' => $users,
            'stages' => $stages,
            'oneStroke' => VeyrixOneStroke::with(['user' => fn ($u) => $u->select('id', 'system_id', 'username')])->orderBy('id', 'desc')->get(),
            'poolTotals' => VeyrixPoolRun::selectRaw('type, SUM(pool_amount) AS pool, SUM(paid_amount) AS paid, SUM(company_amount) AS company')->groupBy('type')->get()->keyBy('type'),
            'lastWeek' => now()->subWeek(),
        ]);
    }

    public function poolRun(int $id)
    {
        $run = VeyrixPoolRun::findOrFail($id);

        return view('admin.veyrix.pool-run', [
            'title' => 'Pool Run #'.$run->id,
            'run' => $run,
            'payouts' => VeyrixPoolPayout::where('run_id', $id)->with(['user' => fn ($u) => $u->select('id', 'system_id', 'username')])
                ->orderBy('rank')->orderBy('id')->get(),
        ]);
    }

    // ----------------------------------------------------- Withdrawal Management

    public function withdrawals(Request $request)
    {
        [$from, $to] = $this->range($request, 3650);
        $base = VeyrixWithdrawal::query()
            ->when($request->filled('q'), fn ($w) => $w->whereIn('user_id', $this->memberIds($request->query('q'))))
            ->whereBetween('created_at', [$from, $to]);
        $totals = (clone $base)->selectRaw('COUNT(*) AS c, COALESCE(SUM(amount),0) AS a, COALESCE(SUM(fee),0) AS f, COALESCE(SUM(net_amount),0) AS n')->first();
        $users = User::whereIn('id', (clone $base)->select('user_id'))->select('id', 'system_id', 'username')->get()->keyBy('id');

        return view('admin.veyrix.withdrawals', [
            'title' => 'Withdrawal Management',
            'rows' => $base->orderBy('id', 'desc')->paginate(50)->withQueryString(),
            'users' => $users,
            'totals' => $totals,
            'outstanding' => $this->reports->overview()->balance_outstanding,
            'feePercent' => (float) config('veyrix.withdrawal.fee_percent', 5),
            'from' => $from, 'to' => $to,
        ]);
    }

    // ------------------------------------------------------------------- Reports

    public function reports(Request $request)
    {
        [$from, $to] = $this->range($request, 30);
        $days = max(1, (int) $from->diffInDays($to) + 1);
        $types = (array) config('veyrix.earning_types', []);
        $incomeByType = EarningWallet::where('txn_type', 1)->whereIn('earning_type', array_values($types))
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('earning_type, SUM(amount) AS t')->groupBy('earning_type')->pluck('t', 'earning_type');

        return view('admin.veyrix.reports', [
            'title' => 'Reports',
            'from' => $from, 'to' => $to,
            'daily' => $this->reports->dailyBusiness(min($days, 92), $to),
            'business' => $this->reports->business($from, $to),
            'company' => $this->reports->companyIncome($from, $to),
            'types' => $types,
            'incomeByType' => $incomeByType,
            'joined' => User::whereBetween('created_at', [$from, $to])->count(),
            'withdrawn' => (float) VeyrixWithdrawal::whereBetween('created_at', [$from, $to])->sum('amount'),
            'topEarners' => $this->reports->topEarners(),
            'topSponsors' => $this->reports->topSponsors(),
            'logs' => VeyrixAdminLog::with(['user' => fn ($u) => $u->select('id', 'system_id', 'username')])->orderBy('id', 'desc')->limit(30)->get(),
        ]);
    }

    // ----------------------------------------------------------------- internals

    /** @return array{0: Carbon, 1: Carbon} from ?from=&to= (Y-m-d), default last $defaultDays days */
    protected function range(Request $request, int $defaultDays): array
    {
        try {
            $from = $request->filled('from') ? Carbon::parse($request->query('from'))->startOfDay() : now()->subDays($defaultDays - 1)->startOfDay();
            $to = $request->filled('to') ? Carbon::parse($request->query('to'))->endOfDay() : now()->endOfDay();
        } catch (\Throwable $e) {
            $from = now()->subDays($defaultDays - 1)->startOfDay();
            $to = now()->endOfDay();
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }

    /** Member ids matching a System ID, id or (part of) a wallet. */
    protected function memberIds(string $q): array
    {
        $q = trim($q);

        return User::where('system_id', $q)->orWhere('username', 'like', '%'.$q.'%')
            ->orWhere('id', ctype_digit($q) ? (int) $q : -1)->pluck('id')->all() ?: [-1];
    }
}
