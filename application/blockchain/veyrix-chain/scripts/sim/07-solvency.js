// 07 — random activity for several weeks; after EVERY transaction:
//      balance == rebirth funds + open pool reserves + queued + unpaid.
//      At the end (all closed, queue empty): balance == rebirth funds only.
const h = require('../lib/helpers');

function rng(seed) {
  let s = seed >>> 0;
  return () => ((s = (s * 1664525 + 1013904223) >>> 0) / 4294967296);
}

module.exports = async function () {
  console.log('\n=== 07 solvency under random activity ===');
  const ctx = await h.deploy(6); // a 6-decimals token this time (decimals >= 4 is enough)
  const { core, company, usdt } = ctx;
  ctx.decimals = 6;
  const rand = rng(20261217);
  const pick = (arr) => arr[Math.floor(rand() * arr.length)];

  await h.buyUpTo(ctx, company, 3);
  const members = [company];
  let steps = 0;
  let bad = 0;
  const check = async () => {
    steps++;
    const s = await h.solventQuiet(ctx);
    if (!s.ok) {
      bad++;
      console.log('  !! not solvent at step ' + steps + ': balance ' + h.fmt(ctx, s.b) + ' accounted ' + h.fmt(ctx, s.a));
    }
  };

  for (let i = 0; i < 520; i++) {
    const r = rand();
    if (r < 0.45 || members.length < 5) {
      // new member under a random (often the same) sponsor, buys Slot 1 or One Stroke
      // most new members join under a few leaders so trees fill up and rebirths happen
      const sponsor = rand() < 0.8 ? members[Math.min(members.length - 1, Math.floor(rand() * 3))] : pick(members);
      const w = await h.register(ctx, sponsor, 'm' + i);
      if (rand() < 0.06) await h.buyOneStroke(ctx, w);
      else await h.buy(ctx, w, 1);
      members.push(w);
    } else if (r < 0.75) {
      // an existing member buys the next slot (small slots more often)
      const w = pick(members);
      const next = Number((await core.members(w.address)).maxSlot) + 1;
      if (next <= 6 || (next <= 15 && rand() < 0.15)) await h.buy(ctx, w, next);
    } else if (r < 0.85) {
      await (await core.run(1 + Math.floor(rand() * 20))).wait();
    } else if (r < 0.92) {
      await h.travel(Math.floor(rand() * 20 * 3600)); // up to 20 hours
    } else if (r < 0.96) {
      await h.toNextDay(Math.floor(rand() * 3600));
    } else {
      await h.toNextWeek(Math.floor(rand() * 3600));
    }
    if (rand() < 0.03) {
      // a member's wallet refuses transfers for a while
      const w = pick(members);
      await (await usdt.setBlocked(w.address, true)).wait();
      await h.join(ctx, w, 'x' + i);
      await (await usdt.setBlocked(w.address, false)).wait();
      await (await core.payUnpaid(w.address)).wait();
    }
    await check();
  }

  const ids = await core.idCount();
  const rebirths = (await core.queryFilter(core.filters.IdCreated())).filter((e) => e.args.cycle > 1n).length;
  console.log('  members ' + members.length + ', IDs ' + ids + ', rebirth IDs ' + rebirths + ', checks ' + steps);
  h.ok(bad === 0, 'solvent after every one of ' + steps + ' steps');
  h.ok(rebirths > 0, 'rebirths happened during the run', rebirths);

  // close everything
  await h.toNextWeek(120);
  await h.drain(ctx);
  await h.toNextWeek(120);
  await h.drain(ctx);
  const balance = await usdt.balanceOf(await core.getAddress());
  h.ok((await core.reservedOpen()) === 0n && (await core.queued()) === 0n && (await core.totalUnpaid()) === 0n, 'all periods closed, queue empty, nothing unpaid');
  h.ok(balance === (await core.totalFunds()), 'contract balance == rebirth funds held only', h.fmt(ctx, balance));

  // money check: everything that came in went out or is held
  const paidIn = (await core.queryFilter(core.filters.IdCreated())).filter((e) => e.args.cycle === 1n).reduce((s, e) => s + e.args.value, 0n);
  const held = balance;
  const outLogs = await usdt.queryFilter(usdt.filters.Transfer(await core.getAddress()));
  const paidOut = outLogs.reduce((s, e) => s + e.args.value, 0n);
  h.ok(paidIn === paidOut + held, 'USDT in (purchases) = USDT out + rebirth funds held', h.fmt(ctx, paidIn) + ' = ' + h.fmt(ctx, paidOut) + ' + ' + h.fmt(ctx, held));
};
