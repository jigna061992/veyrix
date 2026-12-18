<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Models\EarningWallet;
use App\Models\LevelReferral;
use App\Models\User;
use App\Models\VeyrixSlotPurchase;
use App\Models\VeyrixWithdrawal;
use App\Services\Veyrix\Chain\VeyrixChain;
use App\Services\Veyrix\MockUsdtService;
use App\Services\Veyrix\VeyrixPoolService;
use App\Services\Veyrix\VeyrixSlotService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Member dashboard — Veyrix slot module figures only
 * (slots, income, team, Weekly Reward / Lottery cards).
 */
class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $page_titel = 'Dashboard';
        $fx = $this->buildDashboardStats($user, true);
        $object = $this->referralSummary($user);

        return view('users.dashboard', compact('page_titel', 'fx', 'object'));
    }

    /** Active directs (own at least one Veyrix slot) for the dashboard cards. */
    public function referralSummary(User $user): Dashboarddata
    {
        $active = app(VeyrixPoolService::class)->activeDirectCount((int) $user->id);
        $object = new Dashboarddata;
        $object->qualified_active_directs = $active;
        $object->total_a_referral = $active;

        return $object;
    }

    /**
     * Every figure the dashboard shows, for any member. $syncProgress writes
     * current_slot / next_slot back to the users row — only for the logged-in
     * member's own dashboard, never for the public read-only view.
     */
    public function buildDashboardStats(User $user, bool $syncProgress): object
    {
        $userId = (int) $user->id;
        $progress = app(VeyrixSlotService::class)->slotProgress($user);

        if ($syncProgress && ((int) ($user->current_slot ?? -1) !== (int) $progress['current_slot']
            || (int) ($user->next_slot ?? -1) !== (int) $progress['next_slot'])) {
            $user->current_slot = $progress['current_slot'];
            $user->next_slot = $progress['next_slot'];
            $user->save();
        }

        $income = (float) EarningWallet::where('member_id', $userId)->where('txn_type', 1)->sum('amount');
        $debits = (float) EarningWallet::where('member_id', $userId)->where('txn_type', 2)->sum('amount');

        // Total team = every level of LevelReferral.downlines (filled at sign-up)
        DB::statement('SET SESSION group_concat_max_len = 10000000');
        $downlineIds = (string) (LevelReferral::where('member_id', $userId)->select(DB::raw('group_concat(downlines) as downlines'))->value('downlines') ?? '');
        $ids = array_filter(array_map('intval', explode(',', $downlineIds)));
        $totalTeamCount = $ids ? User::whereIn('id', array_unique($ids))->count() : 0;

        $sponsor = (int) ($user->referral_id ?? 0) > 0 ? User::select('id', 'username')->find($user->referral_id) : null;

        $mock = app(MockUsdtService::class);
        $withdrawn = VeyrixWithdrawal::where('user_id', $userId);

        $fx = (object) [
            'current_slot' => $progress['current_slot'],
            'next_slot' => $progress['next_slot'],
            'next_slot_amount' => (float) $progress['next_slot_amount'],
            'activation_status' => $progress['current_slot'] > 0 ? 'active' : 'registered',
            'available_wallet' => $income - $debits,
            'withdrawable_wallet' => $income - $debits,
            'total_income' => $income,
            'total_withdrawn' => (float) (clone $withdrawn)->sum('amount'),
            'total_received_direct' => (float) (clone $withdrawn)->sum('net_amount'),
            'direct_referral_count' => User::where('referral_id', $userId)->count(),
            'total_team_count' => $totalTeamCount,
            'system_id' => $user->system_id,
            'invited_by_username' => $sponsor->username ?? null,
            'invited_by_user_id' => $sponsor->id ?? null,
            'demo_mode' => $mock->isDemoMode(),
            'mock_balance' => $mock->isDemoMode() ? (float) $mock->balance($userId) : 0.0,
            // chain mode: wallet card shows the live USDT balance (loaded by JS) and how it was reached
            'chain_mode' => app(VeyrixChain::class)->enabled(),
            'slots_spent' => (float) VeyrixSlotPurchase::where('user_id', $userId)->sum('amount'),
            'wallet_address' => explode('-', (string) $user->username)[0],
        ];

        try {
            $fx->veyrix = app(VeyrixPoolService::class)->dashboardSummary($user);
        } catch (\Throwable $e) {
            Log::warning('Dashboard veyrix summary: '.$e->getMessage());
        }

        return $fx;
    }
}

class Dashboarddata
{
}
