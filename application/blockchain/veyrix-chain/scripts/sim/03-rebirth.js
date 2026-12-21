// 03 — rebirth (client decision 2026-12-19, updated):
//      places 26..30 of an ID's own tree fund it (5 x 20% = 1 slot). At 30/30 the SAME ID
//      (1) starts its next round: own tree empties and fills again from Level 1, and
//      (2) is placed like a purchase in the SPONSOR's tree (else the nearest upline's) at the
//          next free place. The fund pays it: 40% to the original sponsor (ALWAYS, also on
//          spillover), the level % of that place ONLY to the owner of the tree it sits in
//          (places 26..30 of that tree: that owner's rebirth fund), 9.5% pools, rest company.
//      A host tree that the rebirth fills to 30/30 is reborn too.
const h = require('../lib/helpers');

module.exports = async function () {
  console.log('\n=== 03 rebirth (same ID restarts + placed in the sponsor / upline tree) ===');
  const ctx = await h.deploy();
  const { core, company } = ctx;
  const nodeOf = async (w, slot = 1) => core.activeNode(w.address, slot);
  const usd = (x) => h.usd(ctx, x);
  const fill = async (sponsor, from, to, tag) => {
    for (let i = from; i <= to; i++) await h.join(ctx, sponsor, tag + i);
  };
  const tags = (rc, ref) =>
    h.payouts(ctx, rc).filter((x) => x.ref === Number(ref)).map((x) => h.name(ctx, x.to) + ' ' + x.kind + ':' + x.level).join(' | ');

  // ------------------------------------------------------------------ 1. no host tree
  console.log(' -- 1. sponsor = company, nobody above has the slot: rebirth sits in no tree');
  const Root = await h.join(ctx, company, 'Root');
  const rootId = await nodeOf(Root);
  await fill(Root, 1, 25, 'r');
  let r = await core.getId(rootId);
  h.ok(r.filled === 25n && r.fund === 0n, 'Root places 1..25: no rebirth fund yet');
  await fill(Root, 26, 29, 'r');
  r = await core.getId(rootId);
  h.ok(r.filled === 29n && r.fund === usd(8), 'places 26..29: 4 x 20% = 8 USDT held as rebirth fund');
  await h.solvent(ctx, 'with rebirth fund held');

  const week = await core.weekIndex();
  const biz0 = await core.weekBusiness(week);
  const r30 = await h.register(ctx, Root, 'r30');
  const rc = await h.buy(ctx, r30, 1);
  const reborn = h.events(ctx, rc, 'Reborn');
  h.ok(reborn.length === 1 && reborn[0].id === rootId && reborn[0].cycle === 2n, 'Reborn(Root ID, round 2) in the same tx');
  h.ok(reborn[0].tree === 0n && reborn[0].place === 0n && reborn[0].direct === false, 'no host tree: tree 0, place 0');
  h.ok(h.events(ctx, rc, 'IdCreated').length === 1, 'no new ID for the rebirth (only the purchase of r30)');
  r = await core.getId(rootId);
  h.ok((await nodeOf(Root)) === rootId && r.cycle === 2n && r.filled === 0n && r.fund === 0n, 'Root keeps the same ID, round 2, own tree empty, fund used');
  h.ok((await core.treeOf(rootId, 1)).every((x) => x !== 0n) && (await core.treeOf(rootId, 2)).every((x) => x === 0n), 'round 1 tree kept full (history), round 2 tree empty');
  h.ok(tags(rc, rootId) === 'company 1:1', 'rebirth pays only the 40% (to Root\'s sponsor = company), Payout.level = 1 marks a rebirth');
  h.ok((await core.weekBusiness(week)) - biz0 === usd(20), 'weekly business counts the purchase (10) + the rebirth (10)');
  h.ok((await core.totalFunds()) === 0n, 'no rebirth fund left');
  await h.solvent(ctx, 'after Root rebirth');

  const n1 = await h.register(ctx, Root, 'n1');
  const rcN = await h.buy(ctx, n1, 1);
  const n = await core.getId(await nodeOf(n1));
  h.ok(n.tree === rootId && n.treeCycle === 2n && n.place === 1n, "Root's 31st direct -> same Root ID, round 2, place 1");
  h.ok(h.payouts(ctx, rcN).filter((x) => x.to === Root.address).map((x) => x.kind + ':' + x.level).join(' ') === '1:0 2:1', 'Root gets 40% + Level 1 again');

  // ------------------------------------------------------------------ 2. host = sponsor's own tree
  console.log(" -- 2. sponsor has the slot: rebirth sits in the sponsor's tree, sponsor gets 40% + level %");
  const P = await h.join(ctx, company, 'P');
  const A = await h.join(ctx, P, 'A'); // P's tree place 1
  const pId = await nodeOf(P);
  const aId = await nodeOf(A);
  await fill(A, 1, 29, 'a');
  h.ok((await core.getId(aId)).filled === 29n && (await core.getId(pId)).filled === 1n, 'A has 29 directs, P tree has only A (place 1)');
  const p0 = await h.bal(ctx, P);
  const a30 = await h.register(ctx, A, 'a30');
  const rcA = await h.buy(ctx, a30, 1);
  const evA = h.events(ctx, rcA, 'Reborn')[0];
  h.ok(evA.id === aId && evA.cycle === 2n && evA.tree === pId && evA.treeCycle === 1n && evA.place === 2n && evA.direct === true,
    "A reborn: same ID, round 2, placed in sponsor P's tree place 2 (Level 1), direct");
  h.ok(tags(rcA, aId) === 'P 1:1 | P 2:1', 'rebirth pays P the 40% (kind 1) and the Level 1 % (kind 2)');
  const pays = h.payouts(ctx, rcA).filter((x) => x.ref === Number(aId));
  h.ok(pays[0].gross === usd(4) && pays[1].gross === usd(0.25), 'gross: 40% = 4.00, Level 1 2.5% = 0.25');
  h.ok((await h.bal(ctx, P)) - p0 === usd(4.0375), 'P received 3.80 + 0.2375 (after the 5% fee)', h.fmt(ctx, (await h.bal(ctx, P)) - p0));
  const pNode = await core.getId(pId);
  h.ok(pNode.filled === 2n && (await core.treeOf(pId, 1))[1] === aId, "P's tree: place 2 holds A's ID");
  const a = await core.getId(aId);
  h.ok(a.cycle === 2n && a.filled === 0n && a.fund === 0n, "A's own tree is empty again (round 2), fund used");
  await h.solvent(ctx, 'after A rebirth (host = sponsor)');
  const a31 = await h.register(ctx, A, 'a31');
  await h.buy(ctx, a31, 1);
  const a31n = await core.getId(await nodeOf(a31));
  h.ok(a31n.tree === aId && a31n.treeCycle === 2n && a31n.place === 1n, "A's 31st direct -> A's round 2, place 1");

  // ------------------------------------------------------------------ 3. spillover rebirth
  console.log(' -- 3. sponsor lacks the slot: upline tree owner gets only the level %, 40% to the original sponsor');
  const Q = await h.join(ctx, company, 'Q');
  const S = await h.register(ctx, Q, 'S'); // S has no Slot 1
  const T = await h.join(ctx, S, 'T'); // T spills into Q's tree place 1
  const qId = await nodeOf(Q);
  const tId = await nodeOf(T);
  h.ok((await core.getId(tId)).tree === qId && (await core.getId(tId)).place === 1n, "T (sponsor S has no Slot 1) sits in Q's tree place 1");
  await fill(T, 1, 29, 't');
  const s0 = await h.bal(ctx, S);
  const q0 = await h.bal(ctx, Q);
  const t30 = await h.register(ctx, T, 't30');
  const rcT = await h.buy(ctx, t30, 1);
  const evT = h.events(ctx, rcT, 'Reborn')[0];
  h.ok(evT.id === tId && evT.tree === qId && evT.place === 2n && evT.direct === false, "T reborn: placed in upline Q's tree place 2 (spillover, direct = false)");
  h.ok(tags(rcT, tId) === 'S 1:1 | Q 2:1', 'rebirth: S (original sponsor, no slot) gets the 40%; Q (tree owner) gets only Level 1');
  h.ok((await h.bal(ctx, S)) - s0 === usd(3.8), 'S received 3.80 (40% after fee)', h.fmt(ctx, (await h.bal(ctx, S)) - s0));
  h.ok((await h.bal(ctx, Q)) - q0 === usd(0.2375), 'Q received only 0.2375 (Level 1 after fee)', h.fmt(ctx, (await h.bal(ctx, Q)) - q0));
  await h.solvent(ctx, 'after T rebirth (spillover)');

  // ------------------------------------------------------------------ 4. host tree fills -> host reborn too
  console.log(' -- 4. the rebirth fills the host tree to 30/30 -> host is reborn in the same tx');
  const R = await h.join(ctx, company, 'R');
  const B = await h.join(ctx, R, 'B'); // R place 1
  const rId = await nodeOf(R);
  const bId = await nodeOf(B);
  await fill(R, 1, 28, 'x'); // R places 2..29
  h.ok((await core.getId(rId)).filled === 29n && (await core.getId(rId)).fund === usd(8), 'R tree 29/30, rebirth fund 8');
  await fill(B, 1, 29, 'b');
  const b30 = await h.register(ctx, B, 'b30');
  const rcB = await h.buy(ctx, b30, 1);
  const evs = h.events(ctx, rcB, 'Reborn');
  h.ok(evs.length === 2 && evs[0].id === bId && evs[1].id === rId, 'two Reborn events in one tx: B first, then R');
  h.ok(evs[0].tree === rId && evs[0].place === 30n && evs[1].cycle === 2n && evs[1].tree === 0n, "B's rebirth takes R's place 30; R (sponsor company) sits in no tree");
  // (the same tx also has b30's own place 30 in B's tree -> a second RebirthFunded, for B)
  const rf = h.events(ctx, rcB, 'RebirthFunded').filter((x) => x.node === rId);
  h.ok(rf.length === 1 && rf[0].fromId === bId && rf[0].amount === usd(2), "B's rebirth on R's place 30: its 20% (2) funds R's rebirth");
  const rN = await core.getId(rId);
  h.ok(rN.cycle === 2n && rN.filled === 0n && rN.fund === 0n, 'R: round 2, tree empty, fund used');
  h.ok((await core.totalFunds()) === 0n, 'no rebirth fund left anywhere');
  await h.solvent(ctx, 'after chained rebirth');

  // ------------------------------------------------------------------ 5. unlimited, directs
  console.log(' -- 5. unlimited rounds; rebirths are not directs');
  await fill(Root, 2, 30, 's'); // round 2 had n1 (place 1) -> 30/30 now
  r = await core.getId(rootId);
  h.ok(r.cycle === 3n && r.filled === 0n, 'Root reborn again: round 3 (unlimited)');
  h.ok((await core.members(Root.address)).directs === 29n + 1n + 1n + 29n, 'rebirths do not count as directs', String((await core.members(Root.address)).directs));
  const [, q] = await core.pending();
  h.ok(q === 0n, 'no rebirth queue');
  await h.solvent(ctx, 'end of 03');
};
