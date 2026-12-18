// LOCAL ONLY: move the local chain's clock forward to test day/week closing.
//   set DAYS=7
//   npx hardhat run scripts/local/time.js --network localhost
// Then anyone calls run() (admin panel button, or scripts/run-queue.js).
const hre = require('hardhat');

async function main() {
  if (hre.network.name !== 'localhost') throw new Error('Only for --network localhost.');
  const days = Number(process.env.DAYS || 1);
  await hre.network.provider.send('evm_increaseTime', [Math.round(days * 86400)]);
  await hre.network.provider.send('evm_mine', []);
  const b = await hre.ethers.provider.getBlock('latest');
  console.log('Chain time  : ' + new Date(Number(b.timestamp) * 1000).toISOString() + ' (+' + days + ' days)');
}

main().catch((e) => {
  console.error(e.message || e);
  process.exit(1);
});
