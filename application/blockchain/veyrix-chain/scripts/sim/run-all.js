// Runs every simulation on the in-process Hardhat network + size and gas report.
// npx hardhat run scripts/sim/run-all.js
const h = require('../lib/helpers');

const SIMS = ['01-register-buy', '02-own-tree', '03-rebirth', '04-one-stroke', '05-weekly-pools', '06-unpaid-retry', '07-solvency'];

async function sizeAndGas() {
  console.log('\n=== contract size + gas ===');
  const art = await h.hre.artifacts.readArtifact('VeyrixCore');
  const size = (art.deployedBytecode.length - 2) / 2;
  h.ok(size < 24576, 'VeyrixCore deployed size under 24,576 bytes', size + ' bytes');

  const ctx = await h.deploy();
  const { core, company } = ctx;
  const gas = {};
  await h.buy(ctx, company, 1);
  const A = await h.join(ctx, company, 'A');
  const B = await h.join(ctx, A, 'B');
  const C = await h.register(ctx, B, 'C');
  gas['register'] = (await (await core.connect(await h.wallet('g')).register(A.address)).wait()).gasUsed;
  gas['buySlot (4 uplines)'] = (await h.buy(ctx, C, 1)).gasUsed;
  const X = await h.register(ctx, A, 'X');
  gas['buyOneStroke (7 IDs)'] = (await h.buyOneStroke(ctx, X)).gasUsed;
  for (let i = 0; i < 10; i++) await h.join(ctx, A, 'a' + i);
  await h.toNextWeek(60);
  gas['run() closing a week + day'] = (await (await core.run(10)).wait()).gasUsed;
  for (const [k, v] of Object.entries(gas)) console.log('  gas ' + k.padEnd(28) + v.toString());
}

(async () => {
  for (const s of SIMS) await require('./' + s)();
  await sizeAndGas();
  const r = h.results();
  console.log('\n==============================');
  console.log(`TOTAL: ${r.pass} pass, ${r.fail} fail`);
  if (r.fail) console.log('Failed: ' + r.failures.join(' | '));
  process.exit(r.fail ? 1 : 0);
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
