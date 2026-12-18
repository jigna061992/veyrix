<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VeyrixAdminLog;
use App\Services\Veyrix\MockUsdtService;
use App\Services\Veyrix\VeyrixPoolService;
use App\Services\Veyrix\VeyrixSettingsService;
use App\Services\Veyrix\VeyrixSlotService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Veyrix admin actions. Every action is written to veyrix_admin_logs.
 * All forms post back and redirect with a flash message (vx_ok / vx_error).
 */
class VeyrixAdminActionController extends Controller
{
    /** Demo: add Mock USDT to a member's demo wallet. */
    public function creditMock(Request $request, int $id)
    {
        return $this->run(function () use ($request, $id) {
            $mock = app(MockUsdtService::class);
            if (!$mock->isDemoMode()) {
                throw new \RuntimeException('Mock USDT is only used in demo mode.');
            }
            $member = User::findOrFail($id);
            $amount = round((float) $request->input('amount'), 2);
            if ($amount <= 0 || $amount > 1000000) {
                throw new \RuntimeException('Enter an amount between 0.01 and 1,000,000.');
            }
            $note = trim((string) $request->input('note', ''));
            DB::transaction(fn () => $mock->credit($member->id, $amount, 'admin_credit', null, 'Admin credit'.($note !== '' ? ' — '.$note : '')));
            $this->log('mock_credit', $member->id, number_format($amount, 2).' Mock USDT'.($note !== '' ? ' — '.$note : ''));

            return number_format($amount, 2).' Mock USDT added to member '.($member->system_id ?: $member->id).'.';
        });
    }

    /**
     * Demo: activate the member's next slot. The admin pays — the slot price is
     * credited to the member's Mock USDT wallet and spent in the same transaction,
     * so the member's own demo balance does not change.
     */
    public function activateSlot(int $id)
    {
        return $this->run(function () use ($id) {
            $mock = app(MockUsdtService::class);
            if (!$mock->isDemoMode()) {
                throw new \RuntimeException('Manual activation is only available in demo mode.');
            }
            $slots = app(VeyrixSlotService::class);
            $member = User::findOrFail($id);
            $next = (int) $slots->slotProgress($member)['next_slot'];
            if ($next <= 0) {
                throw new \RuntimeException('This member already has every slot.');
            }
            $amount = (float) $slots->slotAmount($next);

            $result = DB::transaction(function () use ($mock, $slots, $member, $next, $amount) {
                $mock->credit($member->id, $amount, 'admin_credit', null, 'Admin paid Slot '.$next.' activation');

                return $slots->purchaseWithMockUsdt($member, $next);
            });
            $this->log('activate_slot', $member->id, 'Slot '.$next.' ($'.number_format($amount, 2).') — admin paid'.($result['rebirths'] ? ', '.$result['rebirths'].' rebirth(s)' : ''));

            return 'Slot '.$next.' ($'.number_format($amount, 2).') activated for member '.($member->system_id ?: $member->id).'.'
                .($result['rebirths'] ? ' It also created '.$result['rebirths'].' rebirth ID(s).' : '');
        });
    }

    /** Pay Weekly Salary, Weekly Reward and Lottery for a week. */
    public function closeWeek(Request $request)
    {
        return $this->run(function () use ($request) {
            $current = $request->input('which') === 'current';
            $day = $request->filled('week') ? Carbon::parse($request->input('week')) : ($current ? now() : now()->subWeek());
            $report = app(VeyrixPoolService::class)->closeWeek($day, $current);
            $this->log('close_week', null, $report['week'].' — business $'.number_format($report['business'], 2).($current ? ' (closed early)' : ''));

            $skipped = count(array_filter((array) $report['salary'], fn ($v) => $v === 'already paid'))
                + ($report['weekly_reward'] === 'already paid' ? 1 : 0) + ($report['lottery'] === 'already paid' ? 1 : 0);

            return 'Week '.$report['week'].' closed. Business $'.number_format($report['business'], 2).'.'
                .($skipped ? ' '.$skipped.' pool(s) were already paid for this week and were skipped.' : ' Salary, Reward and Lottery pools paid.');
        });
    }

    /** Pay the One Stroke pool for a day. */
    public function closeDay(Request $request)
    {
        return $this->run(function () use ($request) {
            $today = $request->input('which') === 'today';
            $day = $request->filled('date') ? Carbon::parse($request->input('date')) : ($today ? now() : now()->subDay());
            $report = app(VeyrixPoolService::class)->closeDay($day, $today);
            if (($report['one_stroke'] ?? null) === 'already paid') {
                return 'One Stroke for '.$report['day'].' was already paid — nothing changed.';
            }
            $this->log('close_day', null, 'One Stroke '.$report['day'].' — turnover $'.number_format($report['turnover'], 2).', pool $'.number_format($report['pool'], 2).', members '.$report['members']);

            return 'One Stroke for '.$report['day'].' paid: pool $'.number_format($report['pool'], 2).' shared by '.$report['members'].' member(s).';
        });
    }

    public function saveSettings(Request $request, VeyrixSettingsService $settings)
    {
        return $this->run(function () use ($request, $settings) {
            $changes = $settings->save($request->all(), Auth::guard('admin')->id());
            if (empty($changes)) {
                return 'No change.';
            }
            $this->log('settings', null, implode('; ', $changes));

            return 'Settings saved: '.implode(', ', $changes).'.';
        });
    }

    public function resetSettings(VeyrixSettingsService $settings)
    {
        return $this->run(function () use ($settings) {
            $settings->resetAll();
            $this->log('settings', null, 'All settings reset to config/veyrix.php defaults');

            return 'All settings are back to the defaults.';
        });
    }

    // ----------------------------------------------------------------- internals

    protected function run(callable $action)
    {
        if (config('veyrix.payment_mode') === 'chain') {
            // The VeyrixCore contract has no admin: it decides and pays everything itself.
            return back()->with('vx_error', 'Chain mode: the Veyrix contract decides and pays everything itself, so admin changes (demo USDT, manual slots, closing weeks/days, % settings) are off. See Admin > Blockchain.');
        }

        try {
            return back()->with('vx_ok', $action());
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('vx_error', $e->getMessage());
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return back()->with('vx_error', 'Member not found.');
        } catch (\Throwable $e) {
            Log::error('VeyrixAdminActionController: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return back()->with('vx_error', 'Something went wrong — nothing was changed. See the log for details.');
        }
    }

    protected function log(string $action, ?int $userId, string $details): void
    {
        VeyrixAdminLog::create([
            'admin_id' => Auth::guard('admin')->id(),
            'action' => $action,
            'user_id' => $userId,
            'details' => mb_substr($details, 0, 2000),
        ]);
    }
}
