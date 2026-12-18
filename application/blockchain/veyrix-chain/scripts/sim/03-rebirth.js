// 03 — rebirth: 30 own directs complete the tree, places 26..30 fund it,
//      new ID in the sponsor's tree, 31st direct goes to the new tree, chains.
const h = require('../lib/helpers');

module.exports = async function () {
  console.log('\n=== 03 rebirth ===');
  const ctx = await h.deploy();
  const { core, company } = ctx;

  await h.buy(ctx, company, 1);
  const A = await h.join(ctx, company, 'A'); // company place 1
  const others = [];
  for (let i = 2; i <= 29; i++) others.push(await h.join(ctx, company, 'k' + i)); // company places 2..29
  h.ok((await core.getId(await core.activeNode(company.address, 1))).filled === 29n, 'company Slot 1 tree has 29 places filled');

  const ds = [];
  for (let i = 1; i <= 25; i++) ds.push(await h.join(ctx, A, 'd' + i));
  const aFirst = await core.activeNode(A.address, 1);
  h.ok((await core.getId(aFirst)).fund === 0n, 'places 1..25: no rebirth fund yet (paid as cash)');
  for (let i = 26; i <= 29; i++) ds.push(await h.join(ctx, A, 'd' + i));
  h.ok((await core.getId(aFirst)).fund === h.usd(ctx, 8), 'places 26..29: 4 x 20% = 8 USDT held as rebirth fund');
  const compFirst = await core.activeNode(company.address, 1);
  h.ok((await core.getId(compFirst)).fund === h.usd(ctx, 8), 'company tree places 26..29 (k26..k29) also hold 8 USDT');
  h.ok((await core.totalFunds()) === h.usd(ctx, 16), 'totalFunds = 16 (A 8 + company 8)');
  h.ok((await core.idCount()) === 1n + 29n + 29n, 'no rebirth with 29 directs');
  await h.solvent(ctx, 'with rebirth fund held');

  // 30th direct: completes A's tree -> A rebirth ID -> lands on company place 30
  // -> completes company tree -> company rebirth (top-level, no tree)
  const d30 = await h.register(ctx, A, 'd30');
  const rc = await h.buy(ctx, d30, 1);
  const created = h.events(ctx, rc, 'IdCreated').map((e) => h.name(ctx, e.owner) + '#c' + e.cycle + '@' + e.tree + ':' + e.place);
  console.log('  IDs created in the 30th purchase: ' + created.join(', '));
  const aNow = await core.activeNode(A.address, 1);
  const aNew = await core.getId(aNow);
  h.ok(aNow !== aFirst && aNew.cycle === 2n, 'A rebirth ID (cycle 2) created automatically in the same tx');
  h.ok(aNew.tree === compFirst && aNew.place === 30n, "A rebirth ID placed in sponsor (company) tree, place 30");
  h.ok((await core.getId(aFirst)).fund === 0n && (await core.getId(aFirst)).filled === 30n, 'A first tree: 30/30 filled, fund used');
  const compNow = await core.getId(await core.activeNode(company.address, 1));
  h.ok(compNow.cycle === 2n && compNow.tree === 0n, 'company tree completed by A rebirth (place 30) -> company rebirth ID (top level)');
  const dr = h.payouts(ctx, rc).filter((x) => x.kind === 1 && x.to === company.address);
  h.ok(dr.length >= 2, 'company got 40% direct on A rebirth ID (original sponsor) and on its own rebirth');
  h.ok((await core.totalFunds()) === 0n, 'all rebirth funds used');
  await h.solvent(ctx, 'after rebirth chain');

  // 31st direct goes to A's NEW tree, place 1
  const d31 = await h.join(ctx, A, 'd31');
  const n31 = await core.getId(await core.activeNode(d31.address, 1));
  h.ok(n31.tree === aNow && n31.place === 1n, "31st direct placed in A's new tree, place 1");

  // directs of A: 31 (rebirth IDs do not count as directs)
  h.ok((await core.members(A.address)).directs === 31n, 'A directs = 31');

  // a long chain is capped per tx and finished by run()
  console.log('  rebirths per tx are capped (3); leftovers wait in the queue for the next tx / run()');
  const [, r] = await core.pending();
  h.ok(r === 0n, 'rebirth queue empty');
  await h.solvent(ctx, 'end of 03');
};
