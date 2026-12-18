// 01 — registration, slot order, 40% direct, levels to the uplines, 5% fee, company share.
const h = require('../lib/helpers');

module.exports = async function () {
  console.log('\n=== 01 register / buy / commission / 5% fee ===');
  const ctx = await h.deploy();
  const { core, company, unit } = ctx;

  h.ok((await core.memberCount()) === 1n && (await core.memberById(1)) === company.address, 'company is member id 1');
  h.ok((await core.unit()) === unit, 'unit = 10 ** decimals() of the token');
  const prices = [10, 20, 40, 80, 150, 300, 600, 1200, 2500, 5000, 10000, 20000, 30000, 40000, 50000];
  let okPrices = true;
  for (let s = 1; s <= 15; s++) if ((await core.price(s)) !== BigInt(prices[s - 1]) * unit) okPrices = false;
  h.ok(okPrices, 'slot prices 10 .. 50,000 USDT');
  await h.expectRevert(() => core.price(16), 'slot 16 (Open-End) is not for sale', 'WrongSlot');
  h.ok((await core.oneStrokePrice()) === 1200n * unit, 'One Stroke bundle = 1,200 USDT');

  // registration rules
  const stranger = await h.wallet('stranger');
  await h.expectRevert(() => core.connect(stranger).register(stranger.address), 'sponsor must be registered', 'UnknownSponsor');
  await h.expectRevert(() => core.connect(stranger).buySlot(1), 'buy without register refused', 'NotRegistered');
  const A = await h.register(ctx, company, 'A');
  await h.expectRevert(() => core.connect(A).register(company.address), 'register twice refused', 'AlreadyRegistered');
  await h.expectRevert(() => core.connect(A).buySlot(2), 'Slot 2 before Slot 1 refused', 'WrongSlot');
  await h.expectRevert(() => core.connect(A).buySlot(1), 'buy without approve/balance refused', 'PaymentFailed');

  // company buys Slot 1 like a normal member: no sponsor, no tree -> all to company except 9.5% reserve
  const c0 = await h.bal(ctx, company);
  await h.buy(ctx, company, 1);
  const cGain = (await h.bal(ctx, company)) - c0;
  h.ok(cGain === h.usd(ctx, 10 - 0.95), 'company Slot 1: company gets 90.5% (no fee), 9.5% reserved', h.fmt(ctx, cGain) + ' net of 10 paid');
  await h.solvent(ctx, 'after company Slot 1');

  // company Slot 1 ID is a top (no upline holds Slot 1)
  const compNode = await core.activeNode(company.address, 1);
  const cId = await core.getId(compNode);
  h.ok(cId.top === compNode && cId.parent === 0n && cId.index === 0n, 'company Slot 1 ID starts the tree (top, index 0)');

  // A (direct of company) buys Slot 1 -> first empty spot: index 1 (Level 1 left of company)
  const before = await h.bal(ctx, company);
  await h.buy(ctx, A, 1);
  const aNode = await core.activeNode(A.address, 1);
  const aId = await core.getId(aNode);
  h.ok(aId.top === compNode && aId.parent === compNode && aId.index === 1n, 'A placed in company tree, index 1 (Level 1 left)');
  h.ok((await h.bal(ctx, company)) - before === h.usd(ctx, 9.05), 'company (sponsor + Level 1) gets 40% + 2.5% + rest = 90.5%');

  // B (direct of A) buys Slot 1 -> shared tree: next empty spot is index 2 (Level 1 RIGHT of company)
  const B = await h.register(ctx, A, 'B');
  const a0 = await h.bal(ctx, A);
  const rc = await h.buy(ctx, B, 1);
  const bId = await core.getId(await core.activeNode(B.address, 1));
  h.ok(bId.top === compNode && bId.parent === compNode && bId.index === 2n, "B (A's direct) placed at index 2: company Level 1 right, NOT under A");
  const p = h.payouts(ctx, rc);
  const direct = p.find((x) => x.kind === 1);
  const l1 = p.find((x) => x.kind === 2 && x.level === 1);
  h.ok(direct && direct.to === A.address && direct.gross === h.usd(ctx, 4) && direct.net === h.usd(ctx, 3.8), 'B: 40% direct to sponsor A, 5% fee -> A gets 3.80 of 4.00');
  h.ok(l1 && l1.to === company.address && l1.gross === h.usd(ctx, 0.25) && l1.net === l1.gross, 'B: Level 1 2.5% to company (the ID above B), no fee');
  h.ok(!p.find((x) => x.kind === 2 && x.level === 2), 'B: no Level 2 (company is the top) -> company share');
  h.ok((await h.bal(ctx, A)) - a0 === h.usd(ctx, 3.8), 'A wallet +3.80 (direct only)');
  h.ok((await core.weekBusiness(await core.weekIndex())) === h.usd(ctx, 30), 'weekly business counts every ID (10 + 10 + 10)');
  h.ok((await core.reservedOpen()) === h.usd(ctx, 30 * 0.095), 'reservedOpen = 9.5% of business');
  const m = await core.members(company.address);
  h.ok(m.directs === 1n, 'company directs = 1 (A bought), B counted for A', 'A directs ' + (await core.members(A.address)).directs);
  await h.solvent(ctx, 'after B');

  // Slot 2 by A after Slot 1, order kept
  await h.buy(ctx, company, 2);
  await h.buy(ctx, A, 2);
  h.ok((await core.members(A.address)).maxSlot === 2n && (await core.lotteryCount()) === 2n, 'Slot 2 bought in order; company + A enter the lottery');
  await h.expectRevert(() => core.connect(A).buySlot(2), 'same slot twice refused', 'WrongSlot');
  await h.solvent(ctx, 'end of 01');
};
