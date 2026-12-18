// Anyone may call run(): closes finished days/weeks and pays the queued pool payouts.
// Needed only when nobody buys for a while. Uses DEPLOYER_PRIVATE_KEY (any wallet works).
// npx hardhat run scripts/run-queue.js --network bscTestnet   (or --network localhost)
const hre = require('hardhat');
const { ethers } = hre;
const { loadDeployment } = require('./lib/deployment');

async function main() {
  const info = loadDeployment(hre.network.name);
  const [signer] = await ethers.getSigners();
  const core = new ethers.Contract(info.address, info.abi, signer);
  for (let i = 0; i < 20; i++) {
    const rc = await (await core.run(40)).wait();
    const [jobs, rebirths] = await core.pending();
    console.log('run(40) tx ' + rc.hash + ' gas ' + rc.gasUsed + ' — pending jobs ' + jobs + ', rebirths ' + rebirths);
    if (jobs === 0n && rebirths === 0n) break;
  }
}

main().catch((e) => {
  console.error(e.message || e);
  process.exit(1);
});
