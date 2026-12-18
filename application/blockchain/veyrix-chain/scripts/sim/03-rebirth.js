// 03 — rebirth in the SHARED tree: 30 spots below an ID complete it, its Level-4
//      spots 12..16 fund the rebirth, the rebirth ID starts a NEW empty tree.
//      Members whose sponsor's active ID is still in the old tree keep filling
//      the old tree (Level 5+ of the old top); the owner's new directs go to the new tree.
const h = require('../lib/helpers');

module.exports = async function () {
  console.log('\n=== 03 rebirth (shared tree) ===');
  const ctx = await h.deploy();
  const { core, company } = ctx;
  const nodeOf = async (w) => core.activeNode(w.address, 1);
  const get = async (w) => core.getId(await nodeOf(w));

  const Root = await h.join(ctx, company, 'Root'); // top (company has no Slot 1)
  const rootFirst = await nodeOf(Root);
  const D1 = await h.join(ctx, Root, 'D1'); // index 1
  const D2 = await h.join(ctx, D1, 'D2'); // index 2
  const fill = [Root, D1, D2];
  const ms = [];
  for (let i = 3; i <= 25; i++) ms.push(await h.join(ctx, fill[i % 3], 'k' + i)); // indices 3..25
  let rn = await core.getId(rootFirst);
  h.ok(rn.filled === 25n && rn.l4 === 11n && rn.fund === 0n, 'Root: 25 spots, Level-4 spots 1..11 paid as cash, no fund yet');
  for (let i = 26; i <= 29; i++) ms.push(await h.join(ctx, fill[i % 3], 'k' + i)); // indices 26..29
  rn = await core.getId(rootFirst);
  h.ok(rn.filled === 29n && rn.fund === h.usd(ctx, 8), 'Level-4 spots 12..15: 4 x 20% = 8 USDT held as rebirth fund');
  h.ok((await core.totalFunds()) === h.usd(ctx, 8), 'totalFunds = 8');
  await h.solvent(ctx, 'with rebirth fund held');

  // 30th spot (Level-4 spot 16) completes Root -> Root rebirth ID, NEW empty tree
  const k30 = await h.register(ctx, D2, 'k30');
  const rc = await h.buy(ctx, k30, 1);
  const created = h.events(ctx, rc, 'IdCreated').map((e) => h.name(ctx, e.owner) + '#c' + e.cycle + ' top' + e.top + ' i' + e.index);
  console.log('  IDs created by the 30th purchase: ' + created.join(', '));
  const rootNow = await nodeOf(Root);
  const rNew = await core.getId(rootNow);
  h.ok(rootNow !== rootFirst && rNew.cycle === 2n, 'Root rebirth ID (cycle 2) created in the same tx');
  h.ok(rNew.top === rootNow && rNew.index === 0n && rNew.parent === 0n, 'Root rebirth ID starts its own new tree');
  h.ok((await core.treeOf(rootNow)).every((x) => x === 0n), 'new tree is empty');
  const old = await core.getId(rootFirst);
  h.ok(old.filled === 30n && old.fund === 0n, 'old Root ID: 30/30, fund used');
  h.ok((await core.totalFunds()) === 0n, 'no rebirth fund left');
  const dRe = h.payouts(ctx, rc).find((x) => x.kind === 1 && x.ref === Number(rootNow));
  h.ok(dRe && dRe.to === company.address && dRe.gross === h.usd(ctx, 4), "rebirth ID pays 40% direct to Root's sponsor (company)");
  await h.solvent(ctx, 'after Root rebirth');

  // Root's new direct -> Root's NEW tree, index 1
  const N1 = await h.join(ctx, Root, 'N1');
  const n1 = await get(N1);
  h.ok(n1.top === rootNow && n1.index === 1n, "Root's next direct goes to Root's new tree (Level 1 left)");
  const N2 = await h.join(ctx, N1, 'N2');
  h.ok((await get(N2)).top === rootNow && (await get(N2)).index === 2n, "N1's direct (N1 sits in the new tree) -> new tree index 2");

  // D1's direct: D1's active ID is still in the OLD tree -> old tree index 31 (Root L5 = D1's L4 spot 1)
  const E1 = await h.register(ctx, D1, 'E1');
  const rcE = await h.buy(ctx, E1, 1);
  const e1 = await get(E1);
  h.ok(e1.top === rootFirst && e1.index === 31n, "D1's direct -> old tree index 31 (Level 5 of the old Root ID)");
  const lv = h.payouts(ctx, rcE).filter((x) => x.kind === 2).map((x) => h.name(ctx, x.to) + ':L' + x.level).join(' ');
  console.log('  E1 (old tree index 31) level split: ' + lv);
  h.ok(lv.endsWith('D1:L4') && !lv.includes('Root'), 'old Root ID is 5 levels up -> no income; D1 gets Level 4');

  // keep filling the old tree until D1's 30 spots (indices up to 46) are full -> D1 rebirth
  const d1First = await nodeOf(D1);
  for (let i = 32; i <= 45; i++) await h.join(ctx, ms[i % ms.length], 'o' + i);
  h.ok((await core.getId(d1First)).filled === 29n && (await core.getId(d1First)).fund === h.usd(ctx, 8), 'D1: 29/30 below it, fund 8');
  await h.join(ctx, k30, 'o46');
  const d1Now = await nodeOf(D1);
  const d1n = await core.getId(d1Now);
  h.ok(d1Now !== d1First && d1n.cycle === 2n && d1n.top === d1Now, 'D1 completes 30 -> D1 rebirth ID starts its own new tree');
  const F1 = await h.join(ctx, D1, 'F1');
  h.ok((await get(F1)).top === d1Now && (await get(F1)).index === 1n, "D1's next direct goes to D1's new tree");
  const G1 = await h.join(ctx, k30, 'G1');
  h.ok((await get(G1)).top === rootFirst && (await get(G1)).index === 47n, 'others in the old tree keep filling it (index 47)');

  h.ok((await core.members(Root.address)).directs === 1n + 9n + 1n, 'rebirth IDs do not count as directs', String((await core.members(Root.address)).directs));
  const [, q] = await core.pending();
  h.ok(q === 0n, 'rebirth queue empty');
  await h.solvent(ctx, 'end of 03');
};
