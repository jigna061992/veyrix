# Veyrix — Income modules (user panel)

Source: `Veyrix_Project_Report.pdf`. Builds on the slot module (`docs/veyrix-slot-module.md`).
Everything runs in **demo mode** (Mock USDT, no blockchain) while `VEYRIX_PAYMENT_MODE=demo`.

## Status of the user modules

| # | Module | Page | Status |
|---|---|---|---|
| 1 | Wallet connect / Sign-up | `/sign-up?ref=<wallet>` | existing |
| 2 | Dashboard | `/dashboard` | Weekly Reward + Lottery cards, Total Income, Withdraw button now wired to Veyrix |
| 3 | Slot purchase | `/buy-robo` | done (slot module) |
| 4 | One Stroke purchase (Slots 1–7) | `/one-stroke` | **new** |
| 5 | Slot Tree | `/slot-tree` | done (slot module) |
| 6 | Rebirth | `/slot-rebirth` | **new** |
| 7 | My Team | `/my-referral`, `/downline-report/A`, `/team-tree` | existing |
| 8 | Direct Commission history | `/slot-income?type=direct` | **new filter** |
| 9 | Level Commission history | `/slot-income?type=level` | **new filter** |
| 10 | Weekly Salary (Royalty) | `/weekly-salary` | **new** |
| 11 | One Stroke Reward (daily) | `/one-stroke` | **new** |
| 12 | Weekly Reward (top 3 by directs) | `/weekly-reward` | **new** |
| 13 | Weekly Lottery | `/weekly-lottery` | **new** |
| 14 | Wallet & Transactions | `/veyrix-wallet` | **new** |
| 15 | Withdrawal (5% deduction) | `/veyrix-withdraw` | **new** |

## Definitions used by every pool

- **Weekly business** = value of every slot ID (paid + rebirth) created Monday 00:00 → Sunday 23:59:59.
- **Daily turnover** = the same, for one day.
- **Direct** = a direct referral who has activated at least one Veyrix slot.
- A member must have at least one slot to receive Salary or Weekly Reward.
- Anything not paid (no eligible member, empty rank, 2x cap, rounding) stays with the company and is recorded in `veyrix_pool_runs.company_amount`.

## Rules

| Income | Rule | earning_type |
|---|---|---|
| Weekly Salary | Stages 10 / 30 / 60 / 100 directs. Each stage its own **1%** pool of weekly business, split equally. Stages add up (100 directs = all 4 pools). Max **16 payouts per stage**. | 15 |
| One Stroke | Slots 1–7 bought **together** ($1,200, one payment, only for a member with no slot yet). Daily pool **2.5%** of the day's turnover, split equally, until each member reaches **2x** ($2,400). | 16 |
| Weekly Reward | Members with **≥ 2 directs**, ranked by direct count (not random). Most directs = **1st 1%**, next **2nd 0.6%**, next **3rd 0.4%** of weekly business. Tie: whoever reached that count first, then the older member ID. | 17 |
| Weekly Lottery | Members holding **Slot 1 + Slot 2**, one entry each. 1 random winner gets the **1%** pool. | 18 |
| Withdrawal | **5%** deduction ($100 → $95), minimum $10. Demo: net amount goes to the Mock USDT wallet. Debit in `ewallet_logs` (txn_type 2). | – |

Lottery pick uses `random_int` (Fisher–Yates); Weekly Reward is a ranking (`VeyrixPoolService::weeklyRewardRanking`). Rules and numbers are in `config/veyrix.php`.

## Assumptions (PDF not explicit — change in config/code if the client decides otherwise)

1. Salary stages are cumulative; the 16 weeks count separately for each stage.
2. "Directs" for Salary / Reward = directs with an active slot, counted at the end of the week.
3. One Stroke = Slots 1–7 in one payment by a member with no slot; base = daily turnover; 2x of $1,200.
4. Weekly Reward / Lottery: one entry per member; draw at week close (Sunday night). Unfilled ranks go to the company.
5. The 5% withdrawal fee stays with the company. On-chain withdrawal is not built (demo only).

## Paying the pools

Pools are paid by artisan commands (scheduled in `app/Console/Kernel.php`; needs the Laravel scheduler / cron `php artisan schedule:run`):

```
php artisan veyrix:close-week                    # last finished week — scheduled Monday 00:10
php artisan veyrix:close-week --week=2026-12-14  # the week containing that date
php artisan veyrix:close-week --current          # DEMO/TEST: close the running week now
php artisan veyrix:close-day                     # yesterday's One Stroke pool — scheduled 00:15
php artisan veyrix:close-day --today             # DEMO/TEST: today so far
```

Each pool runs **once** per period (unique key on `veyrix_pool_runs`), so re-running never pays twice.
Careful: `--current` / `--today` close the period early — business that comes in later in that period is not paid again.

## Files

- Config: `config/veyrix.php` (salary, one_stroke, weekly_reward, lottery, withdrawal, earning_types)
- SQL: `database/sql/2026_12_17_veyrix_income_modules.sql` → tables `veyrix_pool_runs`, `veyrix_pool_payouts`, `veyrix_one_stroke`, `veyrix_withdrawals`
- Models: `VeyrixPoolRun`, `VeyrixPoolPayout`, `VeyrixOneStroke`, `VeyrixWithdrawal`
- Services: `VeyrixPoolService` (pools), `VeyrixWithdrawalService`, `VeyrixSlotService::purchaseOneStrokeWithMockUsdt()`
- Commands: `VeyrixCloseWeek`, `VeyrixCloseDay`
- Controller: `VeyrixIncomeController` (+ `VeyrixSlotController::income()` type filter)
- Views: `resources/views/users/veyrix/` `rebirth`, `one-stroke`, `weekly-salary`, `weekly-reward`, `weekly-lottery`, `wallet`, `withdraw`
- JS: `assets/js/users/veyrix-income.0.1.js`
- Changed: `routes/web.php`, `users/master.blade.php` (sidebar + mobile tab), `users/dashboard.blade.php`, `DashboardController`, `Console/Kernel.php`

## Not included

- Admin panel reports for pools / withdrawals.
- On-chain (real USDT) withdrawal and One Stroke.
