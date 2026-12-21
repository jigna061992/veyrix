# VEYRIX on-chain core (BSC Testnet)

Aa folder ma VEYRIX nu aakhu business logic **ek smart contract** (`VeyrixCore.sol`) ma chhe.
Te BSC Testnet (chainId 97) par **Mock USDT** sathe chale chhe. **Real USDT ke real paisa nathi.**

- Koi admin, owner, pause, upgrade ke emergency-withdraw nathi. Deploy pachhi koi niyam badli shakato nathi.
- Koi "claim" button nathi. Darek income **automatic** member na wallet ma USDT tarike jay chhe.
- Hardhat fakt dev/deploy tool chhe. Laravel app ma aa folder no koi code nathi jato.
- Private key fakt `veyrix-chain/.env` ma rahe chhe. Laravel teni sathe kai lagtu-valgatu nathi.

---

## 1. Files

| File | Shu chhe |
|---|---|
| `contracts/VeyrixCore.sol` | Aakhu logic: register, slots, tree, commission, rebirth, pools, queue |
| `contracts/MockUSDT.sol` | **Fakt local test** mate. Testnet par juno Mock USDT vaprase |
| `scripts/deploy.js` | Testnet par deploy. Address + ABI + deployBlock lakhe chhe |
| `scripts/company-buy.js` | (Optional) Company wallet potana slots khareede |
| `scripts/run-queue.js` | Koi kharidi na kare tyare `run()` call kare: divas/week close + payouts |
| `scripts/sim/*.js` | Local simulations (badha niyam tapasva) |
| `.env.example` | `.env` banavva no namuno |

Deploy pachhi aa 2 files bane chhe (Laravel integration pachhi aa vaprase):
- `application/blockchain/abi/VeyrixCore.json`
- `application/storage/app/blockchain/VeyrixCore.json`

---

## 2. Setup (ek j vaar)

```bash
cd application/blockchain/veyrix-chain
npm install
copy .env.example .env        # Windows (Mac/Linux: cp .env.example .env)
```

`.env` ma bharo:

| Key | Shu |
|---|---|
| `DEPLOYER_PRIVATE_KEY` | Deploy karnar wallet ni key (thodu testnet BNB joie) |
| `COMPANY_ADDRESS` | Company wallet (member id 1, badhi sponsor chain ni root) |
| `USDT_ADDRESS` | Mock USDT: `0x65100813fEB38174Fd26457BbD13dc75D5E5D74c` (default) |
| `COMPANY_PRIVATE_KEY` | Optional, fakt `company-buy.js` mate |

Testnet BNB: https://testnet.bnbchain.org/faucet-smart

---

## 3. Local test (koi network nahi, koi paisa nahi)

```bash
npx hardhat compile
npx hardhat run scripts/sim/run-all.js
```

Chhelle `TOTAL: 109 pass, 0 fail` aavvu joie. Ek simulation alag chalavvu hoy to:

```bash
set SIM=03-rebirth&& npx hardhat run scripts/sim/run-one.js      (Windows cmd)
SIM=03-rebirth npx hardhat run scripts/sim/run-one.js             (Git Bash)
```

| Simulation | Shu tapase |
|---|---|
| 01-register-buy | Register, slot kram, 40% direct, levels, 5% fee, company share |
| 02-own-tree | Potanu tree (khali potana directs + spillover), direct ne 40% + level %, tree ni upar na place ne niche na level, spillover ma 40% Company |
| 03-rebirth | Koi pan 30 places, places 26–30 nu fund, e j ID nu rebirth (round 2, tree fari Level 1 thi), 40% original sponsor ne, unlimited |
| 04-one-stroke | Slot 1–7 ek saathe, daily 2.5%, 2x cap (gross) |
| 05-weekly-pools | Salary (4 stage, 16 weeks), Reward (week na nava directs, top 3), Lottery, Monday UTC |
| 06-unpaid-retry | Transfer fail thay to `unpaid`, `payUnpaid()`, return-value vagar no token |
| 07-solvency | 520 random steps: darek step par balance = hisab, ante fakt rebirth funds |

---

## 3b. Laravel sathe local chain par chalavo (chain mode)

Laravel `.env` ma `VEYRIX_PAYMENT_MODE=chain` ane `VEYRIX_CHAIN_NETWORK=localhost` che.
Laravel fakt contract na events vanche che; te koi private key rakhtu nathi ane koi tx mokaltu nathi.
Darek payment member potana MetaMask thi kare che.

1. **Terminal 1** (khullu rakho): `npx hardhat node`
   - Aa local chain RAM ma che: node bandh karo etle chain nu badhu jatu rahe.
2. **Terminal 2**: contract deploy karo ane tamara MetaMask wallet ne test ETH (gas) + 10,000 Mock USDT aapo:
   ```powershell
   $env:FUND="0xTamaruWallet"
   npx hardhat run scripts/local/deploy-local.js --network localhost
   ```
   - Company wallet = Hardhat test account #1 (`0x7099…79C8`, public test key, fakt local).
   - Addresses `application/storage/app/blockchain/VeyrixCore.localhost.json` ma lakhay che; Laravel tyathi vanche che.
3. **Laravel** (`application` folder ma):
   ```powershell
   php artisan veyrix:chain-reset --force   # node restart / navu deploy pachi j
   php artisan veyrix:chain-sync
   ```
4. **MetaMask**: site khulta j "Veyrix Local (Hardhat)" network (RPC `http://127.0.0.1:8545`, chain id 31337) umeravanu puchhse.
5. Sign in (wallet signature farjiyat) → banner "Join on chain" → Activate Slot (approve + buySlot).

Biji madad:
- Bija wallet ne funds: `$env:FUND="0x..."; npx hardhat run scripts/local/fund.js --network localhost`
- Company na slots: `npx hardhat run scripts/company-buy.js --network localhost`
- Week/day close test karva samay aagal karo: `$env:DAYS="7"; npx hardhat run scripts/local/time.js --network localhost`
  - pachi Admin → Blockchain → "Run contract queue" (ke `scripts/run-queue.js --network localhost`).
- Laravel auto sync: `php artisan schedule:run` dar minute (Windows Task Scheduler). Member page darek tx pachi ane Admin → Blockchain → "Sync now" pan sync kare che.

## 4. Testnet par deploy

```bash
npx hardhat run scripts/deploy.js --network bscTestnet
```

Script batavse: deployer, USDT (decimals), company, tx hash, contract address. Pachhi
`abi/VeyrixCore.json` ane `storage/app/blockchain/VeyrixCore.json` lakhse.

Company na slots (optional, MetaMask thi pan thai shake):

```bash
npx hardhat run scripts/company-buy.js --network bscTestnet
```

---

## 5. Manual BSC Testnet checklist

1. **MetaMask ma network umervu:** BSC Testnet, RPC `https://data-seed-prebsc-1-s1.bnbchain.org:8545`, chainId `97`, symbol `tBNB`, explorer `https://testnet.bscscan.com`.
2. **Mock USDT token umervu:** "Import token" ma `0x65100813fEB38174Fd26457BbD13dc75D5E5D74c` (18 decimals).
3. **Gas mate tBNB:** faucet thi company ane test wallets ma thodu tBNB.
4. **Faucet:** BscScan par Mock USDT → *Write Contract* → `faucet(amount)` (max 10,000 USDT ek vaar; 18 decimals etle 100 USDT = `100000000000000000000`).
5. **Company slots:** company wallet thi `approve(VeyrixCore, price)` ane pachhi `buySlot(1)`, `buySlot(2)`, … (athva `company-buy.js`).
6. **Register:** navo wallet → VeyrixCore `register(sponsor)`. Pehlo user `register(COMPANY_ADDRESS)`.
7. **Approve:** Mock USDT `approve(VeyrixCore, price(1))` (Slot 1 = 10 USDT = `10000000000000000000`).
8. **Buy:** VeyrixCore `buySlot(1)`.
9. **Wallets tapaso:**
   - Sponsor ne 40% × 95% = **3.80 USDT** (Slot 1 par).
   - Level % (2.5 / 5 / 10 / 20) fakt tree na maalik ne × 95%; uper ni jagya vala ne kai nahi.
   - Company ne baki bhaag, fee vagar.
   - Contract ma 9.5% pool anamat (`reservedOpen`).
10. **Bijo direct:** e j sponsor heth bijo wallet → Level 1 2.5% sponsor ne (tree maalik).
11. **One Stroke:** slot vagar no navo wallet → `approve(VeyrixCore, 1200 USDT)` → `buyOneStroke()`.
12. **Pools:** biji divas/week pachhi koi pan kharidi athva `run(40)` (`scripts/run-queue.js`). BscScan *Events* ma `Payout` (kind 3 salary, 4 one stroke, 5 reward, 6 lottery).
13. **Hisab:** `accounted()` == Mock USDT `balanceOf(VeyrixCore)`.

`Payout` event no `kind`: 1 direct, 2 level (level = 1..4), 3 salary (level = stage), 4 one stroke, 5 reward (level = rank), 6 lottery, 7 unpaid retry.

---

## 6. Paisa kevi rite vahenchay (darek ID, value V)

| Bhaag | % | Kone |
|---|---|---|
| Direct | 40% | Buyer no sponsor (original sponsor, rebirth par pan) |
| Level 1 / 2 / 3 / 4 | 2.5 / 5 / 10 / 20% | Khali e ek tree ni andar: upar no place (Level 1), …, tree maalik ne e place na level no %. Tree maalik thi upar koi ne nahi (Company) |
| Pool anamat | 9.5% | Salary 4×1% + Reward 2% + Lottery 1% (weekly) + One Stroke 2.5% (daily) |
| Company | baki (13% jo 4 upline hoy) | Company wallet. Na vaprayelu pool pan close vakhte company ne |

- **Payout fee:** member ne jati darek rakam par 5% company ne (`PAYOUT_FEE_BPS = 500`), member ne 95%. Company ni potani income par fee nathi. **Aa 5% no niyam confirm karjo** (pehla aa withdraw vakhte hato, have withdraw nathi).
- **Tree (2026-12-19):** dar member ni dar slot ma EK ID ane enu potanu tree (30 places, dabe thi jamne). Navo member sponsor na tree ma bese ane sponsor ne 40% + level % madse. Sponsor pase e slot na hoy to upar na upline na tree ma bese (spillover): 40% koi member ne nahi (Company), khali level %.
- **Rebirth:** tree maalik nu 20% places 26–30 parthi fund ma jay (5 × 20% = 1 slot). 30mi place bharay etle **e j ID** nu rebirth: tree khali thai fari Level 1 thi bharay (round 2, 3, …). Fund kharidi ni jem vahenchay: 40% original sponsor ne, 9.5% pool, baki Company ne.
- **Week:** Monday 00:00 UTC thi (IST Monday 5:30 AM). **Divas:** 00:00 UTC.

---

## 7. Function list

| Function | Kon | Shu |
|---|---|---|
| `register(sponsor)` | Navo member | Sponsor farajiyat ane registered |
| `buySlot(slot)` | Member | Aagla slot ni kharidi (pehla `approve`) |
| `buyOneStroke()` | Slot vagar no member | Slot 1–7 ek saathe, 1,200 USDT |
| `run(maxSteps)` | Koi pan | Divas/week close + queue payouts |
| `payUnpaid(address)` | Koi pan | Atkelu payment fari mokle |
| Views | — | `members`, `getId`, `treeOf(id, round)`, `activeNode`, `price`, `weekBusiness`, `dayBusiness`, `topOfWeek`, `stageMembers`, `oneStroke`, `pending`, `accounted`, `unpaid` |

---

## 8. Nirnay baki, dharana ane maryada

**Confirm karvana nirnay**
1. `PAYOUT_FEE_BPS = 500`: member ne jati **darek** rakam (direct, level, pools) par 5% company ne.
2. Lottery draw time: week close vakhte (Monday 00:00 UTC pachhi ni pehli transaction). PDF ma "draw time abhi tay nahi" chhe.
3. Pools ma koi eligible na hoy, ke bhaag pada pachhi kai vadhe, te company ne.
4. One Stroke nu "company turnover" = te divas ni badhi IDs ni value (paid + rebirth), Laravel jevu.

**Dharana (client confirm 2026-12-17 mujab)**
- Pools company na 22.5% mathi anamat (9.5%), company ne turant 13%.
- Company = member id 1, normal member jem slots **khareede** (muft slots nahi), pools ma bhaag le, fee nahi.
- "Direct" = jene ochha ma ochho 1 slot lidho. Pehli kharidi vakhte ganay (lifetime ane te week na nava directs banne). Rebirth ID direct nathi.
- Weekly Reward: te week na nava directs, top 3, ochha ma ochha 2, sarkha hoy to je pehla pahochyo te aagal.
- Salary: stage (10/30/60/100 lifetime directs) e week ma ke pehla pahochyo hoy to te week no pagar male. Darek stage ma 16 vaar.
- Slots kram ma, darek ek j vaar. Sponsor pase slot na hoy to ID upar na slot vala na tree ma, 40% original sponsor ne.

**Maryada (known limits)**
- Lottery winner `blockhash` thi chunay chhe. Validator thodu prabhav pado shake, etle real paisa mate Chainlink VRF jevu joie.
- Week/divas UTC pramane.
- Koi kharidi na kare to divas/week close nahi thay. Koi e `run()` call karvu pade (`scripts/run-queue.js`).
- Darek kharidi queue na 6 payouts ane 3 rebirth j kare chhe. Baki aagli transaction ke `run()` ma thay. Rebirth queue ma hoy tyare owner na nava directs upar na tree ma jay.
- Sponsor chain ma slot vala ne shodhva mate max 256 step. Tethi uper na hoy to ID top par rahe ane levels company ne jay.
- Salary stage ni list ma 16 week pura karela members rahe chhe (skip thay). Lambe gaale queue nu gas thodu vadhe.
- Queue 1 week thi vadhu pachhal hoy to salary bhaag ma thoda paisa company ne jai shake.
- Gas (local mapan): `register` ~79k, `buySlot` ~306k, `buyOneStroke` ~778k, week + divas close ~310k. Week ni pehli kharidi karnar close no gas bhare.
- Token na decimals ochha ma ochha 4 hova joie (badha % chokkas rahe te mate).
- Laravel no juno demo data contract ma nathi. Contract navethi sharu thay chhe.
