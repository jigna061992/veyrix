# Veyrix admin panel modules

The admin side of the Veyrix slot module. Everything runs in demo mode with Mock USDT; no real USDT moves.

Related documents: `veyrix-slot-module.md` (slots, tree, commissions) and `veyrix-income-modules.md` (salary, One Stroke, reward, lottery, withdrawal).

## Install

Run the SQL file once. Both tables are new; no existing table changes.

```
database/sql/2026_12_17_veyrix_admin.sql
```

| Table | Purpose |
|---|---|
| `veyrix_settings` | Commission and pool values changed by an admin. Only values that differ from `config/veyrix.php` are stored. |
| `veyrix_admin_logs` | One row per admin action: credit, manual activation, pool close, settings change. |

`AppServiceProvider::boot` applies the saved settings over `config('veyrix.*')` on every request. If the table is missing, nothing happens and the config file values are used.

## Menu

| Sidebar item | URL | What it shows |
|---|---|---|
| Dashboard | `/admin/home` | Totals for members, business, income and withdrawals, plus a 7-day business chart and pool totals. It shows Veyrix data when `VEYRIX_SLOTS_ENABLED=true`. |
| Member Management → All / Active / Inactive | `/admin/veyrix-members` | Search by System ID, ID or wallet. Each row shows sponsor, directs, current slot, income and balance. |
| (member row) | `/admin/veyrix-member/{id}` | Profile, slots, income, purchases, directs, commissions, pool payouts, withdrawals, demo wallet and admin log. |
| Slot Management → Slots Overview | `/admin/veyrix-slots` | Per slot: holders, purchases, IDs, rebirth IDs, trees and business. |
| Slot Management → Tree Viewer | `/admin/veyrix-tree?member=&slot=` | Any member's 2×4 tree, using the same grid as the user page. Each position links to that member. |
| Payment & Stake → Slot Purchases | `/admin/veyrix-purchases` | Every slot payment, with filters for slot, mode, member and date. |
| Payment & Stake → Mock USDT Ledger | `/admin/veyrix-mock-ledger` | Every demo wallet movement and the total in wallets. |
| Commission Settings → Settings | `/admin/veyrix-settings` | Edit the percentages and limits listed below. |
| Commission Settings → Commission Report | `/admin/veyrix-commissions` | Direct, level, rebirth fund and company splits. |
| Rebirth & Auto Upgrade | `/admin/veyrix-rebirth` | Trees closest to a rebirth and the rebirth history. |
| Weekly Royalty | `/admin/veyrix-royalty` | This week's pools, close week/day buttons, the last 8 weeks, salary achievers, One Stroke members and pool runs. |
| (pool run) | `/admin/veyrix-pool-run/{id}` | Who was paid from one pool. |
| Withdrawal Management | `/admin/veyrix-withdrawals` | Gross, fee and net totals, and unwithdrawn income. |
| Reports | `/admin/veyrix-reports?from=&to=` | Daily business chart, income by type, company income, top earners and sponsors, admin activity. |

## Admin actions

All actions are POST requests with a CSRF token, and every one is written to `veyrix_admin_logs`. Errors come back as a red message at the top of the page.

| Action | Where | Route | Rules |
|---|---|---|---|
| Add demo USDT | Member page | `veyrix-member/{id}/credit-mock` | Amount from 0.01 to 1,000,000; optional note. Demo mode only. |
| Manual slot activation | Member page | `veyrix-member/{id}/activate-slot` | Activates the member's next slot. The admin pays the price in Mock USDT, credited and spent in one transaction. Tree placement, commissions and rebirth run exactly as for a member purchase. |
| Close week | Weekly Royalty | `veyrix-close-week` | Pays Weekly Salary, Weekly Reward and Lottery for the week of the chosen date. A pool already paid is skipped, so closing twice is safe. "Close running week now" is for demo testing. |
| Close day | Weekly Royalty | `veyrix-close-day` | Pays One Stroke for the chosen day. It is paid only once per day. |
| Save settings | Settings | `veyrix-settings` | See below. |
| Reset settings | Settings | `veyrix-settings/reset` | Deletes every override, so the `config/veyrix.php` values apply again. |
| Login as member | Member page | existing `process-back-login` | Opens the member's dashboard in a new tab. |

The scheduler still closes the week every Monday at 00:10 and the day at 00:15. The buttons are for manual or demo use.

## Settings that can be edited

| Group | Fields |
|---|---|
| Slot commission | Direct %, Level 1–4 % |
| Weekly Salary | Pool % per stage, max weeks per stage, directs for stages 1–4 |
| One Stroke | Daily pool %, cap multiplier |
| Weekly Reward | Minimum directs, 1st / 2nd / 3rd winner % |
| Weekly Lottery | Pool % |
| Withdrawal | Fee %, minimum amount |
| Demo | Faucet maximum per click |

Validation:

- Direct + Level 1–4 cannot exceed 100%.
- Salary stages must go up: each stage needs more directs than the one before.
- Every field has a minimum and maximum, shown on the form.

These stay in `config/veyrix.php` and cannot be edited in the panel, because changing them would break existing trees: slot prices, tree width and depth, and the rebirth position.

New values apply to purchases and pool closings made after saving. Past commissions are not recalculated.

## Files

```
app/Http/Controllers/Admin/VeyrixAdminController.php        read pages
app/Http/Controllers/Admin/VeyrixAdminActionController.php  actions
app/Http/Controllers/Admin/DashboardController.php          (edited) Veyrix figures when enabled
app/Services/Veyrix/VeyrixAdminReportService.php            totals, charts, top lists
app/Services/Veyrix/VeyrixSettingsService.php               editable settings
app/Models/VeyrixSetting.php, VeyrixAdminLog.php
app/Providers/AppServiceProvider.php                        (edited) applies settings
routes/admin.php                                            (edited) veyrix-* routes
resources/views/admin/master.blade.php                      (edited) sidebar
resources/views/admin/dashboard.blade.php                   (edited) live commission %, pools, links
resources/views/admin/veyrix/*.blade.php                    13 pages
resources/views/admin/veyrix/partials/                      styles, flash, member link
resources/views/users/veyrix/partials/tree-grid.blade.php   tree grid shared with the user page
database/sql/2026_12_17_veyrix_admin.sql
```

## Old modules removed (2026-12-16)

The old Finex / stake / ROI / reward / DMC / BMYT / tourism / swap-admin modules were removed. Only Veyrix, login, profile, team reports and support tickets remain.

- Backup of every removed file, with its original path: `C:\Users\vision\veyrix-file-backups\removed-old-modules-2026-12-16\` (list in `REMOVED-FILES.txt`). The same backup as a zip: `veyrix-removed-old-modules-2026-12-16.zip`.
- Full snapshot before the cleanup: `veyrix-full-snapshot-before-old-module-cleanup-2026-12-16.zip`.
- Database tables were not dropped. The old tables (stake, ROI, rewards, swap, etc.) are still in the database, unused.
- `blockchain/` keeps only `abi/`, which `config/blockchain.php` reads. The Hardhat contract project and its node_modules are in the backup.
