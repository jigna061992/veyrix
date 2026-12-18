// 05 — Weekly Salary (4 stages, equal split, 16 payouts), Weekly Reward (top 3 by NEW
//      directs of the week, min 2, tie = reached first), Weekly Lottery, Monday 00:00 UTC weeks.
const h = require('../lib/helpers');

module.exports = async function () {
  console.log('\n=== 05 weekly pools ===');
  const ctx = await h.deploy();
  const { core, company } = ctx;

  // week boundary: Sunday 23:59:59 vs Monday 00:00:00 UTC
  const now = Number((await h.ethers.provider.getBlock('latest')).timestamp);
  const w = Math.floor((now - 4 * h.DAY) / h.WEEK);
  const monday = (w + 1) * h.WEEK + 4 * h.DAY;
  await h.hre.network.provider.send('evm_setNextBlockTimestamp', [monday - 1]);
  await h.hre.network.provider.send('evm_mine', []);
  const wa = await core.weekIndex();
  await h.hre.network.provider.send('evm_setNextBlockTimestamp', [monday]);
  await h.hre.network.provider.send('evm_mine', []);
  const wb = await core.weekIndex();
  h.ok(wb === wa + 1n && new Date(monday * 1000).getUTCDay() === 1, 'week changes exactly at Monday 00:00 UTC', new Date(monday * 1000).toISOString());

  // ---------------- week 0
  const W0 = await core.weekIndex();
  const S = await h.join(ctx, company, 'S');
  const T = await h.join(ctx, company, 'T');
  const M1 = await h.join(ctx, company, 'M1', 2); // lottery entrant (Slot 1 + 2)
  const M2 = await h.join(ctx, company, 'M2');
  for (let i = 0; i < 10; i++) await h.join(ctx, S, 's' + i);
  for (let i = 0; i < 30; i++) await h.join(ctx, T, 't' + i);
  h.ok((await core.stageActive(1)) === 2n && (await core.stageActive(2)) === 1n, 'stage 1: S (10) + T (30); stage 2: T (30 directs)');
  const [top0, cnt0] = await core.topOfWeek(W0);
  console.log('  week 0 top 3: ' + top0.map((a, i) => h.name(ctx, a) + '=' + cnt0[i]).join(', '));
  h.ok(top0[0] === T.address && top0[1] === S.address && top0[2] === company.address, 'week 0 top 3 by new directs: T 30, S 10, company 4');

  const B0 = await core.weekBusiness(W0);
  await h.toNextWeek(60);
  const rc0 = await (await core.run(500)).wait();
  await h.drain(ctx);
  const p0 = h.payouts(ctx, rc0);
  const sal1 = p0.filter((x) => x.kind === 3 && x.level === 1);
  const sal2 = p0.filter((x) => x.kind === 3 && x.level === 2);
  const pct = (bps) => (B0 * BigInt(bps)) / 10000n;
  h.ok(sal1.length === 2 && sal1.every((x) => x.gross === pct(100) / 2n), 'salary stage 1: 1% split equally between S and T', h.fmt(ctx, pct(100) / 2n) + ' each');
  h.ok(sal2.length === 1 && sal2[0].to === T.address && sal2[0].gross === pct(100), 'salary stage 2: T alone gets the full 1%');
  h.ok(sal1.every((x) => x.net === (x.gross * 95n) / 100n), 'members receive 95% (5% fee to company)');
  const rw = p0.filter((x) => x.kind === 5);
  h.ok(rw.length === 3 && rw[0].to === T.address && rw[0].gross === pct(100) && rw[1].gross === pct(60) && rw[2].to === company.address && rw[2].gross === pct(40) && rw[2].net === rw[2].gross,
    'reward: T 1%, S 0.6%, company 0.4% (company: no fee)');
  const lot = p0.filter((x) => x.kind === 6);
  h.ok(lot.length === 1 && lot[0].to === M1.address && lot[0].gross === pct(100), 'lottery: the only Slot 1+2 holder (M1) wins the 1%');
  await h.solvent(ctx, 'after week 0 close');

  // ---------------- week 1: tie rule
  const W1 = await core.weekIndex();
  const P = await h.join(ctx, company, 'P');
  const Q = await h.join(ctx, company, 'Q');
  const R = await h.join(ctx, company, 'R');
  for (let i = 0; i < 3; i++) await h.join(ctx, R, 'r' + i);
  for (let i = 0; i < 2; i++) await h.join(ctx, P, 'p' + i);
  for (let i = 0; i < 2; i++) await h.join(ctx, Q, 'q' + i);
  const [top1, cnt1] = await core.topOfWeek(W1);
  console.log('  week 1 top 3: ' + top1.map((a, i) => h.name(ctx, a) + '=' + cnt1[i]).join(', ') + ' (Q has 2, reached later than P)');
  h.ok(top1[0] === company.address && top1[1] === R.address && top1[2] === P.address, 'tie: company 3 (reached first) > R 3; P 2 (first) > Q 2');
  h.ok((await core.weekDirects(W1, S.address)) === 0n, 'S has 0 NEW directs in week 1 (lifetime 10 does not count)');

  // ---------------- 16 salary payouts, then stop
  for (let wk = 2; wk <= 17; wk++) {
    await h.toNextWeek(60);
    await h.drain(ctx);
    const buyer = wk <= 14 ? M1 : M2;
    const next = Number((await core.members(buyer.address)).maxSlot) + 1;
    await h.buy(ctx, buyer, next); // some business every week
  }
  await h.toNextWeek(60);
  await h.drain(ctx);
  const sS = await core.salary(1, S.address);
  const sT1 = await core.salary(1, T.address);
  const sT2 = await core.salary(2, T.address);
  h.ok(sS.paid === 16n && sS.done, 'S stage 1: paid 16 weeks, then done', 'paid ' + sS.paid);
  h.ok(sT1.paid === 16n && sT2.paid === 16n, 'T: 16 weeks in stage 1 AND 16 weeks in stage 2');
  h.ok((await core.stageActive(1)) === 0n && (await core.stageActive(2)) === 0n, 'stages empty after 16 weeks');

  // week after: salary pools go to company
  const c0 = await h.bal(ctx, company);
  await h.buy(ctx, M2, Number((await core.members(M2.address)).maxSlot) + 1);
  const Wlast = await core.weekIndex();
  const Blast = await core.weekBusiness(Wlast);
  await h.toNextWeek(60);
  const rcl = await (await core.run(500)).wait();
  h.ok(h.payouts(ctx, rcl).filter((x) => x.kind === 3).length === 0, 'no salary after 16 weeks; 4% goes to company');
  h.ok((await h.bal(ctx, company)) > c0, 'company received the unused pools', h.fmt(ctx, Blast));

  // everything closed + queue empty -> balance == rebirth funds only
  await h.drain(ctx);
  await h.solvent(ctx, 'end of 05');
  const balance = await ctx.usdt.balanceOf(await core.getAddress());
  h.ok(balance === (await core.totalFunds()), 'all periods closed: contract holds only the rebirth funds', h.fmt(ctx, balance));
  void Q;
};
