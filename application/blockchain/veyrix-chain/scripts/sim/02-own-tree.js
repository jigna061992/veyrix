// 02 — SHARED tree (client decision 2026-12-18): a new ID goes to the first
//      empty spot of the tree, top -> bottom, left -> right, whoever the sponsor is.
//      Levels = the 4 IDs above in the tree. 77.5% per purchase.
//      Sponsor without the slot -> the nearest upline that has it.
const h = require('../lib/helpers');

module.exports = async function () {
  console.log('\n=== 02 shared tree / levels / 77.5% / sponsor without slot ===');
  const ctx = await h.deploy();
  const { core, company } = ctx;
  const nodeOf = async (w, slot = 1) => core.activeNode(w.address, slot);
  const owner = async (id) => (id === 0n ? '--' : h.name(ctx, (await core.getId(id)).owner));
  const row = async (w, n, slot = 1) => (await Promise.all((await core.treeOf(await nodeOf(w, slot))).slice(0, n).map(owner))).join(' ');
  const levelLine = (rc) => h.payouts(ctx, rc).filter((x) => x.kind === 2).map((x) => h.name(ctx, x.to) + ':L' + x.level).join(' ');

  // Root (company has no Slot 1 -> Root starts the tree, like on testnet)
  const Root = await h.join(ctx, company, 'Root');
  const r = await core.getId(await nodeOf(Root));
  h.ok(r.top === (await nodeOf(Root)) && r.index === 0n && r.parent === 0n, 'Root Slot 1 ID is the top of the tree');

  // aa3f = Root's direct -> Root Level 1 LEFT
  const aa3f = await h.register(ctx, Root, 'aa3f');
  let rc = await h.buy(ctx, aa3f, 1);
  let p = h.payouts(ctx, rc);
  h.ok((await core.getId(await nodeOf(aa3f))).index === 1n, 'aa3f (Root direct) -> Root Level 1 left (index 1)');
  h.ok(p.some((x) => x.kind === 1 && x.to === Root.address && x.gross === h.usd(ctx, 4)) && levelLine(rc) === 'Root:L1',
    'Root gets 40% direct + 2.5% Level 1 from aa3f');

  // 96f6 = aa3f's direct -> Root Level 1 RIGHT (first empty spot of the tree)
  const x96f6 = await h.register(ctx, aa3f, '96f6');
  rc = await h.buy(ctx, x96f6, 1);
  p = h.payouts(ctx, rc);
  const n96 = await core.getId(await nodeOf(x96f6));
  h.ok(n96.index === 2n && n96.parent === (await nodeOf(Root)), "96f6 (aa3f's direct) -> Root Level 1 right (index 2), not under aa3f");
  h.ok(p.some((x) => x.kind === 1 && x.to === aa3f.address && x.gross === h.usd(ctx, 4)), '40% direct of 96f6 -> its sponsor aa3f');
  h.ok(levelLine(rc) === 'Root:L1', 'Root gets only Level 1 2.5% from 96f6 (not a direct); no Level 2 -> company');
  h.ok((await row(Root, 2)) === 'aa3f 96f6', 'Root Level 1 is full: aa3f 96f6');

  // next member (Root's direct) -> Root Level 2 leftmost (under aa3f): Root 40% + 5%, aa3f 2.5%
  const m3 = await h.register(ctx, Root, 'm3');
  rc = await h.buy(ctx, m3, 1);
  p = h.payouts(ctx, rc);
  h.ok((await core.getId(await nodeOf(m3))).index === 3n, 'm3 (Root direct) -> Root Level 2 leftmost (index 3)');
  h.ok(p.some((x) => x.kind === 1 && x.to === Root.address) && levelLine(rc) === 'aa3f:L1 Root:L2', 'm3: Root 40% direct + Level 2 5%, aa3f Level 1 2.5%');

  // next member (96f6's direct) -> Root Level 2 spot 2: Root only 5%
  const m4 = await h.register(ctx, x96f6, 'm4');
  rc = await h.buy(ctx, m4, 1);
  p = h.payouts(ctx, rc);
  h.ok((await core.getId(await nodeOf(m4))).index === 4n, "m4 (96f6's direct) -> Root Level 2 spot 2 (index 4)");
  h.ok(p.some((x) => x.kind === 1 && x.to === x96f6.address) && levelLine(rc) === 'aa3f:L1 Root:L2', 'm4: 96f6 40% direct, aa3f Level 1, Root Level 2 (no 40%)');

  // the same members are Level 1 of aa3f
  h.ok((await row(aa3f, 2)) === 'm3 m4', "Root's Level 2 (under aa3f) = aa3f's own Level 1: m3 m4");

  // fill Root Level 2..4 with mixed sponsors: indices 5..15
  const spons = [Root, aa3f, x96f6, m3, m4];
  const ms = [];
  for (let i = 5; i <= 15; i++) ms.push(await h.join(ctx, spons[i % spons.length], 'm' + i));
  console.log('  Root tree Level 1-3: ' + (await row(Root, 14)));
  h.ok((await row(Root, 14)) === 'aa3f 96f6 m3 m4 m5 m6 m7 m8 m9 m10 m11 m12 m13 m14', 'Root Levels 1..3 filled top -> bottom, left -> right');

  // index 15 = Root Level 4 spot 1: L1 index 7 (m7), L2 index 3 (m3), L3 index 1 (aa3f), L4 Root
  const last = ms[ms.length - 1];
  const ev = (await core.queryFilter(core.filters.IdCreated(await nodeOf(last)))).pop();
  const rc15 = await ev.getTransactionReceipt();
  console.log('  m15 (index 15) level split: ' + levelLine(rc15));
  h.ok(levelLine(rc15) === 'm7:L1 m3:L2 aa3f:L3 Root:L4', 'index 15: parent m7, then m3, aa3f, Root (Level 4 = 20%)');
  const all = h.payouts(ctx, rc15).filter((x) => x.kind <= 2).reduce((s, x) => s + x.gross, 0n);
  h.ok(all === h.usd(ctx, 7.75), 'a purchase with 4 uplines pays exactly 77.5%', h.fmt(ctx, all));

  // Root got exactly Level L % for each spot on its Level L (indices 1..15)
  const levelOf = (i) => Math.floor(Math.log2(i + 1));
  const rootLogs = await core.queryFilter(core.filters.Payout(Root.address, 2));
  let bad = 0;
  for (let i = 1; i <= 15; i++) {
    const id = await core.treeAt(await nodeOf(Root), i);
    const hit = rootLogs.find((l) => BigInt(l.args.ref) === id);
    if (!hit || Number(hit.args.level) !== levelOf(i)) bad++;
  }
  h.ok(bad === 0, 'Root got the Level-L % for every spot of its Level L (indices 1..15)');
  const rn = await core.getId(await nodeOf(Root));
  h.ok(rn.filled === 15n && rn.l4 === 1n, 'Root counts 15 of 30 spots filled, 1 on Level 4');

  // Slot 2: sponsor (and its upline) without Slot 2 -> nearest upline that has it
  await h.buy(ctx, Root, 2); // Root Slot 2 = top (company has no Slot 2)
  await h.buy(ctx, x96f6, 2); // 96f6 -> aa3f has no Slot 2 -> Root's Slot 2 tree
  const s2 = await core.getId(await nodeOf(x96f6, 2));
  h.ok(s2.top === (await nodeOf(Root, 2)) && s2.index === 1n, "96f6 Slot 2: sponsor aa3f has no Slot 2 -> Root's Slot 2 tree, index 1");
  await h.buy(ctx, aa3f, 2);
  h.ok((await core.getId(await nodeOf(aa3f, 2))).index === 2n, 'aa3f Slot 2 -> Root Slot 2 tree index 2');
  await h.buy(ctx, m4, 2);
  const m4s2 = await core.getId(await nodeOf(m4, 2));
  h.ok(m4s2.top === (await nodeOf(Root, 2)) && m4s2.index === 3n, "m4 Slot 2 (sponsor 96f6 has Slot 2) -> first empty spot of that tree (index 3)");

  // a member with no upline holding the slot starts its own tree
  const Y = await h.join(ctx, company, 'Y');
  const y = await core.getId(await nodeOf(Y));
  h.ok(y.top === (await nodeOf(Y)) && y.index === 0n, 'company direct while company has no Slot 1 -> starts a new tree');
  await h.solvent(ctx, 'end of 02');
};
