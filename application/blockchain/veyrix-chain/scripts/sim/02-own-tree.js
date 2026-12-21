// 02 — OWN tree (client decision 2026-12-19): every member's tree holds its own
//      directs (+ spillover), left to right. ONLY the tree owner earns:
//      level % of its place; the 40% ALWAYS goes to the buyer's original sponsor
//      (also on spillover: sponsor lacks the slot -> upline's tree gets only the
//      level %, the sponsor still gets the 40%). The members on
//      the places above earn nothing; nothing from the trees of one's directs.
const h = require('../lib/helpers');

module.exports = async function () {
  console.log('\n=== 02 own tree / levels inside one tree / spillover ===');
  const ctx = await h.deploy();
  const { core, company } = ctx;
  const nodeOf = async (w, slot = 1) => core.activeNode(w.address, slot);
  const owner = async (id) => (id === 0n ? '--' : h.name(ctx, (await core.getId(id)).owner));
  const row = async (w, n, round = 1, slot = 1) => (await Promise.all((await core.treeOf(await nodeOf(w, slot), round)).slice(0, n).map(owner))).join(' ');
  const levels = (rc) => h.payouts(ctx, rc).filter((x) => x.kind === 2).map((x) => h.name(ctx, x.to) + ':L' + x.level).join(' ');
  const directTo = (rc) => h.payouts(ctx, rc).filter((x) => x.kind === 1).map((x) => h.name(ctx, x.to)).join(' ');

  // Root: company has no Slot 1 -> Root sits in no tree (like on testnet)
  const Root = await h.join(ctx, company, 'Root');
  h.ok((await core.getId(await nodeOf(Root))).tree === 0n, 'Root Slot 1 ID sits in no tree (company has no Slot 1)');

  // Root's 1st direct -> Root Level 1 left: Root 40% + 2.5%
  const aa3f = await h.register(ctx, Root, 'aa3f');
  let rc = await h.buy(ctx, aa3f, 1);
  h.ok((await core.getId(await nodeOf(aa3f))).place === 1n && directTo(rc) === 'Root' && levels(rc) === 'Root:L1', 'direct 1 -> Root place 1 (L1 left): Root 40% + Level 1');
  // Root's 2nd direct -> Level 1 right
  const D2 = await h.register(ctx, Root, 'D2');
  rc = await h.buy(ctx, D2, 1);
  h.ok((await core.getId(await nodeOf(D2))).place === 2n && directTo(rc) === 'Root' && levels(rc) === 'Root:L1', 'direct 2 -> Root place 2 (L1 right): Root 40% + Level 1');
  // Root's 3rd direct -> Level 2 left (under aa3f): Root 40% + 5%, aa3f nothing
  const D3 = await h.register(ctx, Root, 'D3');
  rc = await h.buy(ctx, D3, 1);
  h.ok((await core.getId(await nodeOf(D3))).place === 3n, 'direct 3 -> Root place 3 (L2 left, under aa3f)');
  h.ok(directTo(rc) === 'Root' && levels(rc) === 'Root:L2', 'direct 3: Root 40% + Level 2 5%; aa3f (place above) gets nothing');

  // aa3f's direct -> aa3f's OWN tree place 1; Root gets nothing
  const x96f6 = await h.register(ctx, aa3f, '96f6');
  rc = await h.buy(ctx, x96f6, 1);
  const n96 = await core.getId(await nodeOf(x96f6));
  h.ok(n96.tree === (await nodeOf(aa3f)) && n96.place === 1n, "96f6 (aa3f's direct) -> aa3f's own tree, place 1");
  h.ok(directTo(rc) === 'aa3f' && levels(rc) === 'aa3f:L1', '96f6: aa3f 40% + Level 1; Root gets nothing (direct of a direct)');
  const all96 = h.payouts(ctx, rc).filter((x) => x.kind <= 2).reduce((s, x) => s + x.gross, 0n);
  h.ok(all96 === h.usd(ctx, 4.25), 'only 42.5% paid to members; Level 2..4 (35%) -> company', h.fmt(ctx, all96));
  h.ok((await row(Root, 3)) === 'aa3f D2 D3' && (await row(aa3f, 2)) === '96f6 --', "Root's tree = Root's directs only; aa3f's tree = aa3f's directs");

  // fill Root's tree to place 15 with Root's directs
  const ds = [aa3f, D2, D3];
  for (let i = 4; i <= 15; i++) ds.push(await h.join(ctx, Root, 'd' + i));
  console.log('  Root tree places 1-15: ' + (await row(Root, 15)));
  const ev = (await core.queryFilter(core.filters.IdCreated(await nodeOf(ds[14])))).pop();
  const rc15 = await ev.getTransactionReceipt();
  console.log('  place 15 (L4) level split: ' + levels(rc15));
  h.ok(levels(rc15) === 'Root:L4', 'place 15: only Root, Level 4 20%; places 7 / 3 / 1 above get nothing');
  const all15 = h.payouts(ctx, rc15).filter((x) => x.kind <= 2).reduce((s, x) => s + x.gross, 0n);
  h.ok(all15 === h.usd(ctx, 6), 'a Level-4 direct pays 60% (40% + 20%) to Root only', h.fmt(ctx, all15));
  const others = h.payouts(ctx, rc15).filter((x) => x.kind <= 2 && h.name(ctx, x.to) !== 'Root');
  h.ok(others.length === 0, 'no member other than the tree owner earns from place 15');

  // Root got 40% + Level L % for each direct on Level L (places 1..15)
  const levelOf = (p) => (p <= 2 ? 1 : p <= 6 ? 2 : p <= 14 ? 3 : 4);
  const rootLevel = await core.queryFilter(core.filters.Payout(Root.address, 2));
  const rootDirect = await core.queryFilter(core.filters.Payout(Root.address, 1));
  let bad = 0;
  const tree = await core.treeOf(await nodeOf(Root), 1);
  for (let p = 1; p <= 15; p++) {
    const id = tree[p - 1];
    const lv = rootLevel.find((l) => BigInt(l.args.ref) === id);
    const dr = rootDirect.find((l) => BigInt(l.args.ref) === id);
    if (!lv || Number(lv.args.level) !== levelOf(p) || !dr) bad++;
  }
  h.ok(bad === 0, 'Root got 40% + the Level-L % for every direct on Level L (places 1..15)');

  // spillover: aa3f has no Slot 2 -> 96f6's Slot 2 goes to Root's Slot 2 tree; the 40% still goes to aa3f (sponsor)
  await h.buy(ctx, Root, 2);
  const c0 = await h.bal(ctx, company);
  rc = await h.buy(ctx, x96f6, 2);
  // $20: aa3f 40% (8, fee 0.4 -> company), Root Level 1 2.5% (0.5, fee 0.025 -> company), pools 1.9
  //      company = 20 - 8 - 0.5 - 1.9 + 0.4 + 0.025 = 10.025
  h.ok((await h.bal(ctx, company)) - c0 === h.usd(ctx, 10.025), 'spillover: company gets only the unpaid levels (L2..L4 7) + 13% (2.6) + fees (0.425) = 10.025 of 20', h.fmt(ctx, (await h.bal(ctx, company)) - c0));
  const s2 = await core.getId(await nodeOf(x96f6, 2));
  const evS = h.events(ctx, rc, 'IdCreated')[0];
  h.ok(s2.tree === (await nodeOf(Root, 2)) && s2.place === 1n && evS.direct === false, "96f6 Slot 2: sponsor aa3f lacks Slot 2 -> Root's Slot 2 tree place 1 (spillover)");
  h.ok(directTo(rc) === h.name(ctx, aa3f.address) && levels(rc) === 'Root:L1', 'spillover: 40% to the original sponsor aa3f (no Slot 2), Root (tree owner) gets only Level 1 2.5%');
  const rcS2 = await h.buy(ctx, D2, 2); // D2's sponsor Root has Slot 2 -> direct again
  h.ok(directTo(rcS2) === 'Root' && levels(rcS2) === 'Root:L1', "D2 Slot 2 (Root's direct) -> Root 40% + Level 1");
  // spillover on Level 2 (place 3, under 96f6): Root Level 2 5% only, 96f6 nothing, 40% to aa3f
  const y = await h.join(ctx, aa3f, 'y'); // Slot 1 -> aa3f's tree
  rc = await h.buy(ctx, y, 2);
  const yS2 = await core.getId(await nodeOf(y, 2));
  h.ok(yS2.tree === (await nodeOf(Root, 2)) && yS2.place === 3n, "y Slot 2 (aa3f's direct, aa3f lacks Slot 2) -> Root's Slot 2 tree place 3 (under 96f6)");
  h.ok(directTo(rc) === h.name(ctx, aa3f.address) && levels(rc) === 'Root:L2', 'spillover on Level 2: Root gets only Level 2 5%; 96f6 above gets nothing; 40% to aa3f');
  await h.solvent(ctx, 'end of 02');
};
