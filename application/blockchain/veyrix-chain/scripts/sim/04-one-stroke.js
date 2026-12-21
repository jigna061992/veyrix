// 04 — One Stroke: Slots 1..7 together, daily 2.5% of the day's business, equal split, 2x cap (gross).
const h = require('../lib/helpers');

module.exports = async function () {
  console.log('\n=== 04 One Stroke ===');
  const ctx = await h.deploy();
  const { core, company } = ctx;
  // start on a Monday so the days below never cross a week close (lottery would pay X too)
  await h.toNextWeek(60);

  const X = await h.register(ctx, company, 'X');
  const rc = await h.buyOneStroke(ctx, X);
  h.ok(h.events(ctx, rc, 'IdCreated').length === 7, 'One Stroke creates 7 IDs (Slots 1..7) in one tx');
  h.ok((await core.members(X.address)).maxSlot === 7n, 'X now holds Slots 1..7');
  h.ok((await core.oneStroke(X.address)).active && (await core.strokeActive()) === 1n, 'X is an active One Stroke member');
  h.ok((await core.members(company.address)).directs === 1n, 'company directs +1 (counted once)');
  h.ok((await core.lotteryCount()) === 1n, 'X entered the lottery (Slot 1 + 2)');
  await h.expectRevert(() => core.connect(X).buyOneStroke(), 'One Stroke twice refused', 'WrongSlot');
  const Y = await h.join(ctx, company, 'Y');
  await h.expectRevert(() => core.connect(Y).buyOneStroke(), 'member with a slot cannot buy One Stroke', 'WrongSlot');

  const day1 = await core.dayIndex();
  const biz1 = await core.dayBusiness(day1);
  h.ok(biz1 === h.usd(ctx, 1210), 'day business = 1,200 + 10');

  // next day: anyone calls run() -> day closed, X paid 2.5% (only member), 95% net
  await h.toNextDay(60);
  const x0 = await h.bal(ctx, X);
  await h.drain(ctx);
  const gross1 = (biz1 * 250n) / 10000n;
  h.ok((await h.bal(ctx, X)) - x0 === (gross1 * 95n) / 100n, 'X received 95% of the 2.5% day pool', h.fmt(ctx, gross1) + ' gross');
  h.ok((await core.oneStroke(X.address)).earned === gross1, 'earned counted gross');
  await h.solvent(ctx, 'after day 1');

  // day 2: Z joins One Stroke; whales make a huge day -> X and Z hit the 2x cap (2,400 gross)
  const Z = await h.register(ctx, company, 'Z');
  await h.buyOneStroke(ctx, Z);
  const W1 = await h.join(ctx, company, 'W1', 15);
  const W2 = await h.join(ctx, company, 'W2', 15);
  await h.toNextDay(60);
  const c0 = await h.bal(ctx, company);
  await h.drain(ctx);
  const sx = await core.oneStroke(X.address);
  const sz = await core.oneStroke(Z.address);
  h.ok(sx.earned === h.usd(ctx, 2400) && !sx.active, 'X stopped exactly at 2x = 2,400 gross', h.fmt(ctx, sx.earned));
  h.ok(sz.earned === h.usd(ctx, 2400) && !sz.active, 'Z (joined on day 2) also capped at 2,400', h.fmt(ctx, sz.earned));
  h.ok((await core.strokeActive()) === 0n, 'no active One Stroke members left');
  h.ok((await h.bal(ctx, company)) > c0, 'pool above the caps went to company');
  await h.solvent(ctx, 'after cap');

  // late joiner is not paid for a day that closed before it joined
  const L = await h.register(ctx, company, 'L');
  await h.buyOneStroke(ctx, L); // joins day 3 (day 2 was closed by the drain above)
  const day3 = await core.dayIndex();
  h.ok((await core.oneStroke(L.address)).day === day3, 'L qualified on day 3');
  await h.toNextDay(60);
  await h.drain(ctx);
  const sl = await core.oneStroke(L.address);
  h.ok(sl.earned === ((await core.dayBusiness(day3)) * 250n) / 10000n, 'L gets only day 3 pool (alone)', h.fmt(ctx, sl.earned));
  void W1; void W2; void Y;
  await h.solvent(ctx, 'end of 04');
};
