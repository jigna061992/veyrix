// Usage: SIM=01-register-buy npx hardhat run scripts/sim/run-one.js
const h = require('../lib/helpers');
(async () => {
  await require('./' + process.env.SIM)();
  const r = h.results();
  console.log(`\n${r.pass} pass, ${r.fail} fail`);
  process.exit(r.fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
