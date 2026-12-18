// 02 — own tree (only own directs), 4-upline level split, 77.5% per purchase,
//      sponsor without the slot -> nearest upline tree.
const h = require('../lib/helpers');

module.exports = async function () {
  console.log('\n=== 02 own tree / 77.5% / sponsor without slot ===');
  const ctx = await h.deploy();
  const { core, company } = ctx;

  await h.buy(ctx, company, 1);
  const S = await h.join(ctx, company, 'S');
  const A = await h.join(ctx, S, 'A');
  const B = await h.join(ctx, A, 'B');
  const C = await h.join(ctx, A, 'C');
  const bs = [];
  for (let i = 1; i <= 14; i++) bs.push(await h.join(ctx, B, 'b' + i));

  const aTree = await core.treeOf(await core.activeNode(A.address, 1));
  const bTree = await core.treeOf(await core.activeNode(B.address, 1));
  const owner = async (id) => (id === 0n ? '--' : h.name(ctx, (await core.getId(id)).owner));
  const aRow = await Promise.all(aTree.slice(0, 6).map(owner));
  const bRow = await Promise.all(bTree.slice(0, 14).map(owner));
  console.log('  A tree places 1-6: ' + aRow.join(' '));
  console.log('  B tree places 1-14: ' + bRow.join(' '));
  h.ok(aRow.join(' ') === 'B C -- -- -- --', "A's tree holds ONLY A's directs (B, C)");
  h.ok(bRow.join(' ') === bs.map((w) => w.label).join(' '), "B's own tree holds b1..b14 in order");

  // b7 joins at B's place 7 (Level 3). Re-buy check via a fresh direct b15 at place 15 (Level 4).
  const b15 = await h.register(ctx, B, 'b15');
  const rc = await h.buy(ctx, b15, 1);
  const lv = h.payouts(ctx, rc).filter((x) => x.kind === 2).map((x) => h.name(ctx, x.to) + ':L' + x.level + '=' + h.fmt(ctx, x.gross)).join(' ');
  console.log('  b15 (B tree place 15, Level 4) level split: ' + lv);
  h.ok(lv === 'b7:L1=0.25 b3:L2=0.5 b1:L3=1.0 B:L4=2.0', 'place 15: place 7, place 3, place 1, then tree owner B gets 20%');
  const all = h.payouts(ctx, rc).filter((x) => x.kind <= 2).reduce((s, x) => s + x.gross, 0n);
  h.ok(all === h.usd(ctx, 7.75), 'b15 purchase pays exactly 77.5% (40% + 2.5 + 5 + 10 + 20)', h.fmt(ctx, all));

  const rc1 = await h.buy(ctx, await h.register(ctx, C, 'c1'), 1);
  const lv1 = h.payouts(ctx, rc1).filter((x) => x.kind === 2).map((x) => h.name(ctx, x.to) + ':L' + x.level).join(' ');
  console.log('  c1 (C tree place 1, Level 1) level split: ' + lv1);
  h.ok(lv1 === 'C:L1 A:L2 S:L3 company:L4', "place 1: tree owner C (2.5%), then on from C's place: A, S, company");
  const all1 = h.payouts(ctx, rc1).filter((x) => x.kind <= 2).reduce((s, x) => s + x.gross, 0n);
  h.ok(all1 === h.usd(ctx, 7.75), 'c1 purchase also pays 77.5%');

  // tree owner always gets 40% + the % of the level where the own direct sits
  const levelOf = (p) => (p <= 2 ? 1 : p <= 6 ? 2 : p <= 14 ? 3 : 4);
  let bad = 0;
  for (let p = 1; p <= 15; p++) {
    const id = (await core.treeOf(await core.activeNode(B.address, 1)))[p - 1];
    const filter = core.filters.Payout(B.address, 2);
    const logs = await core.queryFilter(filter);
    const hit = logs.find((l) => Number(l.args.ref) === Number(id));
    if (!hit || Number(hit.args.level) !== levelOf(p)) bad++;
  }
  h.ok(bad === 0, 'B got exactly Level L % for each own direct on Level L (places 1..15)');

  // sponsor without the slot -> the nearest upline that has it
  await h.buy(ctx, company, 2);
  await h.buy(ctx, S, 2);
  const c2 = await h.join(ctx, C, 'c2');
  const rc2 = await h.buy(ctx, c2, 2);
  const id2 = await core.getId(await core.activeNode(c2.address, 2));
  h.ok(id2.tree === (await core.activeNode(S.address, 2)), 'c2 Slot 2: C and A have no Slot 2 -> placed in S Slot 2 tree');
  const d2 = h.payouts(ctx, rc2).find((x) => x.kind === 1);
  h.ok(d2.to === C.address && d2.gross === h.usd(ctx, 8), 'c2 Slot 2: 40% still to the original sponsor C');
  await h.solvent(ctx, 'end of 02');
};
