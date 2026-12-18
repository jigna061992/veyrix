# Veyrix Slot Module

Source of rules: `Veyrix_Project_Report.pdf` §2–§5 and §12. Built on top of the existing project. The old Finex slot flow was removed on 2026-12-16 (see `veyrix-admin-modules.md`, section "Old modules removed"), so Veyrix is now the only slot system.

## Demo mode (current setting)

For now the whole project runs with **Mock USDT only**. Nothing touches a blockchain and no real money moves.

- Every member has a **Demo Wallet** (table `veyrix_mock_usdt_ledger`), shown at the top of Activate Slot.
- **Get Demo USDT** adds Mock USDT to it. The limit is 10,000 per click, the same as `MockUSDT.sol` `faucet()`.
- **Activate** pays the slot price from the Demo Wallet. The debit and the slot activation happen in one DB transaction, so either both happen or neither does. Tree placement, commissions and rebirth run exactly as in the real flow.
- Each demo purchase gets a random `0x…` reference, stored with `payment_mode = demo`.

`config/veyrix.php` → `payment_mode`: `demo` (default) or `onchain` (real BEP20 transfer + on-chain verification, kept for later).

**Warning:** the local `.env` points at **BSC Mainnet with real USDT** (`BSC_CHAIN_ID=56`, `BLOCKCHAIN_USDT_ADDRESS=0x55d3…7955`) and contains an operator key. The Veyrix module ignores it in demo mode. In chain mode it is used only to verify USDT transfers (PersonalVaultService::verifyDirectTransfer).

## Rules implemented (from the PDF)

| PDF | Rule | Where |
|---|---|---|
| §2 | 15 slots: $10, 20, 40, 80, 150, 300, 600, 1,200, 2,500, 5,000, 10,000, 20,000, 30,000, 40,000, 50,000. Slot 16 Open-End shown as "Coming soon". | `config/veyrix.php` → `slots` |
| §2 / §7 | Slots are bought in order (Slot N only after Slot N-1). Each slot can be paid once; more IDs of a slot only come from rebirth. | `VeyrixSlotService::slotProgress()` |
| §3 | Every member has their **own tree per slot that holds only their own direct referrals** (client decision 2026-12-17). 2 under each, max 4 levels (2 + 4 + 8 + 16 = 30 places), filled level by level, left to right: places 1–2 = L1, 3–6 = L2, 7–14 = L3, 15–30 = L4. A direct of B sits only in B's tree, even though B sits in A's tree. Stored as `parent_node_id` = the tree's ID, `position` = 1..30. Example from the PDF: the 3rd direct goes to place 3, under Person 1 (Level 2). | `findPlacement()` |
| §4 | On every purchase and every rebirth: **40%** Direct Commission to the sponsor, plus **2.5% / 5% / 10% / 20%** to the 1st / 2nd / 3rd / 4th upline of the place: the place above it in the tree, …, the tree owner, then on from the owner's own place in their sponsor's tree. The tree owner always gets exactly the % of the level where the ID is placed (PDF: "Level 2 par placed direct buy kare to aapko 40% + 5%"). **Total 77.5% on every purchase** while 4 uplines exist; a missing upline's % goes to the company (client decision 2026-12-17). | `placeAndDistribute()` / `levelReceivers()` |
| §5 | Rebirth: the 20% Level-4 commission of the **last 5 Level-4 IDs** (Level-4 places 12–16 = tree places 26–30) is kept as a rebirth fund (5 × 20% = 1 slot). The **30th own direct** completes the tree, and a new ID of the same slot is created for the owner automatically. It is placed in the owner's sponsor's tree (40% to that sponsor) and becomes the owner's new tree: the **31st direct** goes there. Unlimited. | `createNodeWithRebirths()` |
| §5 | Sponsor income always goes to the original sponsor, also on rebirth IDs. | `placeAndDistribute()` |
| §12 | Payment flow: wallet connect → slot select → USDT (BEP20) payment → on-chain verification → slot record → commission calculation. | `VeyrixSlotController::submit()` + `assets/js/users/veyrix-slot.0.1.js` |

## Assumptions where the PDF is not explicit

1. **Where the money goes.** Demo mode: the slot price is debited from the buyer's Mock USDT wallet. Onchain mode: the buyer pays the full slot price to one wallet, `VEYRIX_RECEIVE_WALLET`, which defaults to the company `DEPOSIT_WALLET`. Laravel verifies the transfer on-chain, then credits commissions to the members' **income wallet** (`ewallet_logs`, earning type 13 = Direct, 14 = Level). Members withdraw from there. A smart contract that splits the payment on-chain was not built, because the PDF says the rules are not final yet.
2. **"Last 5 IDs" of Level 4** = the 12th to 16th Level-4 positions in the order they are filled. The 20% from positions 1–11 is paid as cash.
3. **Sponsor without that slot** (client confirmed 2026-12-17). The new ID is placed in the tree of the nearest upline in the sponsor chain who has an active ID in that slot. That upline gets the level %. The 40% still goes to the real sponsor, because PDF §4 says "jisne buyer ko refer kiya". If nobody in the chain has the slot, the ID starts at the top (no parent) and its level commissions go to the company.
4. **Rebirth placement.** A rebirth ID is placed like a new purchase by the same member, in the tree of their sponsor chain. After the rebirth, that member's new directs fill the new tree.
5. **Company share.** The remaining 22.5%, plus any level/direct commission that has no receiver, is recorded as `company` in `veyrix_commissions`. The PDF's pools (Weekly Salary, One Stroke, Weekly Reward, Lottery) are calculated on weekly business, and are not taken from this share.
6. **Weekly business (§10)** = the value of all IDs created in the week (paid + rebirth): `VeyrixSlotService::businessBetween()`. Ready for the weekly modules.

## Files

New:
- `config/veyrix.php`: slots, percentages, rebirth rule, receive wallet, on/off switch
- `database/sql/2026_12_16_veyrix_slot_module.sql`: 3 new tables (no existing table changed)
- `app/Models/VeyrixSlotPurchase.php`, `VeyrixSlotNode.php`, `VeyrixCommission.php`
- `app/Services/Veyrix/VeyrixSlotService.php`: all business rules
- `app/Http/Controllers/Users/VeyrixSlotController.php`: pages + payment verification
- `resources/views/users/veyrix/slots.blade.php`: Activate Slot (15 cards + Slot 16, purchase history)
- `resources/views/users/veyrix/slot-tree.blade.php`: 4-level tree, fill count, rebirth progress, ID/rebirth tabs
- `resources/views/users/veyrix/slot-income.blade.php`: Direct / Level / Rebirth totals + history
- `resources/views/users/veyrix/partials/styles.blade.php`
- `app/Models/VeyrixMockUsdtLedger.php`, `app/Services/Veyrix/MockUsdtService.php`: demo Mock USDT wallet
- `../assets/js/users/veyrix-slot.0.1.js`: demo mode (faucet + activate, no MetaMask); onchain mode (MetaMask USDT transfer + verification retry)

Changed (small, only active when the module is on):
- `routes/web.php`: 5 routes: `GET /slots`, `POST /process-veyrix-slot-purchase`, `POST /process-veyrix-mock-usdt-faucet`, `GET /slot-tree`, `GET /slot-income`
- `app/Http/Controllers/Users/StakeController.php`: `buyRobo()` shows the Veyrix page when enabled (3 lines)
- `resources/views/users/master.blade.php`: "My Slots" menu shows Activate Slot / Slot Tree / Slot Income when enabled

## Tables

| Table | Purpose |
|---|---|
| `veyrix_slot_purchases` | One row per verified on-chain payment (unique `tx_hash`) |
| `veyrix_slot_nodes` | One row per tree ID (purchase or rebirth): parent, left/right, filled count, Level-4 count, rebirth fund, status |
| `veyrix_commissions` | Every part of every ID's value: direct / level / rebirth / company |
| `veyrix_mock_usdt_ledger` | Demo mode: each member's Mock USDT wallet (faucet credits, slot purchase debits, balance after each row) |

## Turning it on

1. Run `database/sql/2026_12_16_veyrix_slot_module.sql` in phpMyAdmin (already done on the local DB `ginance_admin`).
2. In `.env` (already added locally):
   ```env
   VEYRIX_SLOTS_ENABLED=true
   VEYRIX_PAYMENT_MODE=demo
   ```
   Later, for real payments: `VEYRIX_PAYMENT_MODE=onchain` and `VEYRIX_RECEIVE_WALLET=0x...`.
3. `php artisan config:clear`

Keep `VEYRIX_SLOTS_ENABLED=true`. The old flow has been removed, so switching the module off only sends members back to the dashboard.

## Tested (local DB, all data rolled back)

Simulation with a root member and 31 directs on Slot 1, a second level of referrals, and Slot 2:

- Root tree completes at 30 positions (Level 4 = 16/16); exactly one rebirth is created; rebirth fund = $10.
- The 31st direct lands in the root's rebirth tree, Level 1.
- The 3rd direct is placed under the 1st direct, left side (PDF example).
- Root income: Direct $124 (31 × $4), Level $32.75, Rebirth fund $10, and the income wallet is credited $156.75.
- Sponsor without Slot 2: the ID is placed in the nearest upline's Slot 2 tree, and the 40% still goes to the real sponsor.
- Slot 3 before Slot 2 is refused; the same tx hash twice creates no second ID.
- For all 37 IDs created, 100% of each ID's value is accounted for, and no parent has more than 2 children.

Demo mode:
- With 0 Mock USDT, a purchase is refused and no ID is created. The faucet refuses more than 10,000 per click.
- With 25 Mock USDT: Slot 1 activates and the balance becomes 15. The sponsor gets $4 (40%).
- With 15 Mock USDT, Slot 2 ($20) is refused, and so is Slot 3 (out of order). The balance stays 15 in both cases.
- Through the controller endpoints: faucet → Activate works for 2 members. The page shows the demo banner and balance, and the root's income is $4.25 ($4 direct + $0.25 Level 1).

Not tested: the `onchain` mode with a real wallet.

## Not in this module (next PDF modules)

- Withdrawal with the 5% deduction (§11). In demo mode it should move income-wallet balance into the member's Mock USDT wallet minus 5% ($100 → $95). The current withdrawal page is built for the old vault flow (on-chain), so it should not be used for Veyrix income.
- Weekly Salary (§6), One Stroke (§7), Weekly Reward (§8), Weekly Lottery (§9).
- Dashboard cards and admin reports for the Veyrix tables.

## User flow — how a member activates a slot (UI)

Sidebar → **My Slots → Activate Slot** (`/buy-robo`, same page as `/slots`). Mobile bottom tab "My Slots" opens `/slot-tree`.

1. **Get Demo USDT** — demo wallet card: type an amount or pick 100 / 1,000 / 5,000 / 10,000 → "Get Demo USDT" (max 10,000 per click).
2. **Click "Activate Slot N"** — only the glowing "Next" slot has the button; others show "Activate Slot N-1 first".
3. **Confirm & pay popup** — price, balance now / after, sponsor, and the split (Direct 40% → sponsor, Level 1–4 → the 4 uplines of the place, each by name, rest → company / rebirth fund). If the balance is short, the popup shows "Add X Demo USDT" which tops up the exact shortfall without leaving the popup.
4. **Success popup** — "Slot N Activated!" with View Slot Tree / Slot Income / Continue.

The page also shows: Active Slots, Next Slot price, Total Invested, Slot Income, and a 4-step guide that highlights the step the member is on.

Sidebar fix: the layouts load `assets/js/pcoded.0.1.js`, which did not exist (only `pcoded.js`), so no sidebar dropdown opened. `pcoded.0.1.js` is now a copy of `pcoded.js` with a click handler that works on the icon, text and arrow of a menu item.
