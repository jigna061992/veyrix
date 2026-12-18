# Veyrix — User Panel Modules

Source: `Veyrix_Project_Report.pdf` (Draft for discussion). Aa list PDF na rules parthi banavi chhe.
"Current menu ma" column fakt user sidebar menu (`resources/views/users/master.blade.php`) na naam parthi chhe; e pages nu code check nathi karyu.

## Platform ek najar ma

- Completely decentralized (smart contract), **BNB Smart Chain (BEP20)**, payment stablecoin ma (token haju nakki nathi).
- 15 slots **$10 → $50,000** + Slot 16 Open-End (future). Badha slots par algorithm same.
- Tree: **2 wide, 4 levels, 30 positions**, left thi right bharay.
- Commission: **40% direct + 2.5 / 5 / 10 / 20% levels = 77.5%**.
- **Weekly business** = Monday thi Sunday vachhe thayela badha slot purchases (nava + rebirth banne). Weekly Salary, Weekly Reward ane Weekly Lottery tranne aa j aakda par gananu thay (client confirmed).

## Slot packages

| Slot | Value | Slot | Value |
|---|---|---|---|
| 1 | $10 | 9 | $2,500 |
| 2 | $20 | 10 | $5,000 |
| 3 | $40 | 11 | $10,000 |
| 4 | $80 | 12 | $20,000 |
| 5 | $150 | 13 | $30,000 |
| 6 | $300 | 14 | $40,000 |
| 7 | $600 | 15 | $50,000 |
| 8 | $1,200 | 16 | Open-End (future) |

## User modules

| # | Module | Shu aavse | Current menu ma |
|---|---|---|---|
| 1 | **Wallet Connect / Sign-up** | BEP20 wallet thi login, sponsor ni referral link thi join | Login / Sign-up chhe |
| 2 | **Dashboard** | Slots, directs/team, commission, rebirth, royalty ane One Stroke status, balance, withdrawals, transaction links | Chhe |
| 3 | **Slot Purchase** | 15 slots + Slot 16 (future). Slot pasand karo → blockchain payment → on-chain verification → slot record → commission calculation | "Slot Activation" |
| 4 | **My Slots** | Kharidela slots, darek slot nu status ane tx hash | Chhe |
| 5 | **Slot Tree** | Darek slot nu alag tree: 2 wide, 4 levels, 30 positions, left thi right. Bharayeli ane khali positions dekhay | "Team Tree" (darek slot nu alag chhe ke nahi e check karvu) |
| 6 | **My Team** | Direct referrals, Level 1–4 ni team, referral link | Direct Referrals, Team Level, Slot Wise Team |
| 7 | **Direct Commission (40%)** | Refer karela member na slot purchase par 40% ni history | Nathi dekhatu |
| 8 | **Level Commission** | L1 2.5%, L2 5%, L3 10%, L4 20% (tree position pramane) ni history | Nathi dekhatu |
| 9 | **Rebirth** | Level 4 ni chhelli 5 IDs na 20% thi automatic navo slot. Rebirth IDs ni list, count, aagla rebirth no progress (x/5) | "Auto Upgrade" / "Retopup Income" kadach (confirm karvu) |
| 10 | **Weekly Salary (Royalty)** | 4 stages, darek nu alag 1% pool, fakt 16 weeks. Current stage, baaki weeks, payout history | Nathi |
| 11 | **One Stroke Reward (Daily)** | Company turnover nu 2.5% daily pool. Shart: 1 thi 7 slots ek saathe. Max 2x. Eligibility, 2x progress, daily history | Nathi |
| 12 | **Weekly Reward** | Weekly business nu 2% pool, sauthi vadhare directs vala top 3 members (random nahi), shart: ochha ma ochha 2 directs. Eligibility, pool, winners history | Dashboard card chhe; pool ane winners haju jodayela nathi |
| 13 | **Weekly Lottery** | $10 + $20 banne slots hoy te enter thay. Weekly business nu 1% pool, 1 winner ne aakhu pool. Entry status, winners history | Dashboard card chhe; pool haju jodayelu nathi |
| 14 | **Wallet / Balance** | Badhi income no total ane available balance | Dashboard ma "My Income" |
| 15 | **Withdrawal** | Request, 5% deduction nu preview ($100 → $95), history, tx link | "Withdraw History" |
| 16 | **Transaction History** | Badhi on-chain transactions, BscScan links sathe | "Vault History" kadach |

PDF ma nathi pan project ma pehle thi chhe: **My Profile**, **Support Tickets**.

## Income details

### Commission (darek slot purchase ane rebirth par)

| Type | Rate | Kone male |
|---|---|---|
| Direct Commission | 40% | Sponsor (jene buyer ne refer karyo) |
| Level 1 | 2.5% | Place ni upar no 1lo upline |
| Level 2 | 5% | 2jo upline |
| Level 3 | 10% | 3jo upline |
| Level 4 | 20% | 4tho upline |
| **Total** | **77.5%** | Darek purchase par (4 upline hoy tyare) |

Upline = tree ma place ni upar no place, ..., tree no maalik, pachhi maalik na potana place thi upar (sponsor na tree ma). Tree maalik ne hamesha te level nu % male jya teno direct betho: Level 1 par 2.5%, Level 2 par 5%, Level 3 par 10%, Level 4 par 20% (places 26–30 nu 20% rebirth fund ma).

Darek member nu tree fakt tena potana directs nu j hoy (2026-12-17 thi). B, A na tree ma beslo hoy to pan B na directs fakt B na potana tree ma jay. 30 directs thi tree puru thay, rebirth thay, ane 31mo direct navi tree ma jay.

Udaharan: Level 1 par mukayelo potano direct kharide to 40% + 2.5% male; Level 2 par mukayelo direct kharide to 40% + 5%.

### Rebirth

- Level 4 ni chhelli 5 IDs × 20% = 1 slot ni puri value → navo slot automatic.
- Rebirth unlimited.
- Rebirth ID par pan sponsor income hamesha original sponsor ne j male.

| Slot | 1 ID thi 20% | 5 IDs no total | Navo slot |
|---|---|---|---|
| $10 | $2 | $10 | $10 |
| $80 | $16 | $80 | $80 |
| $5,000 | $1,000 | $5,000 | $5,000 |

### Weekly Salary (Royalty)

Weekly business nu 1% pool darek stage mate, eligible members ma sarkhe bhage. Fakt 16 weeks.

| Total directs | Extra directs | Pool |
|---|---|---|
| 10 | 10 | 1% |
| 30 | +20 | 1% |
| 60 | +30 | 1% |
| 100 | +40 | 1% |

### Weekly Reward (top 3 by directs)

Sauthi vadhare direct referral vala member 1st, pachhi 2nd, pachhi 3rd. Udaharan: A=10, B=6, C=8 directs → A 1st (1%), C 2nd (0.6%), B 3rd (0.4%). Sarkha directs hoy to je pehla e sankhya par pahochyo te aagal.

| Winner | Weekly business no hisso |
|---|---|
| 1st | 1% |
| 2nd | 0.6% |
| 3rd | 0.4% |
| **Total** | **2%** |

### Udaharan (weekly business = $10,000)

- Weekly Salary: $100 darek stage (max $400), 16 weeks sudhi
- Weekly Reward: $200 (1st $100, 2nd $60, 3rd $40)
- Weekly Lottery: $100 (1 winner)

## Payout summary

| Item | Hisso |
|---|---|
| Direct + 4 level commissions | 77.5% |
| Weekly Salary pools | 4% sudhi |
| One Stroke pool | 2.5% |
| Weekly Reward | 2% |
| Weekly Lottery | 1% |
| **Total** | **87% sudhi** |

Withdrawal par 5% deduction aa uparant lage chhe.

## Khulla prashno (client sathe nakki karva)

1. **Stablecoin:** kayo token vaparvo (USDT ke biju)?
2. **Rebirth:** Level 4 ma 16 positions chhe. Kai "chhelli 5" rebirth ma jay, ane baaki 11 nu 20% user ne cash male? Rebirth no navo slot aej tree ma mukay ke navu tree bane?
3. **Weekly Salary:** stage cumulative chhe (100 directs hoy to 4 pool mathi hisso)? 16 weeks darek stage mate alag gani chhe ke ek j vaar?
4. **One Stroke:** "1 se 7 slots ek saath" no arth shu (Slot 1 thi 7 badha ek transaction ma)? "2x" kona upar (kharidela amount)? "Company turnover" no base daily turnover chhe ke weekly business?
5. **Weekly Lottery:** draw no samay ane entries no niyam (darek member ni ek entry ke vadhare)?
6. **Withdrawal:** 5% deduction kya jase (admin wallet, pool ke burn)?
7. **Pool base:** PDF kahe chhe pools "turnover" par bani shake; final base (turnover vs weekly business) define karvo jaruri.
