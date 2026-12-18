// LOCAL ONLY: give wallets test ETH (gas) + Mock USDT on the local node.
//   set FUND=0xYourMetaMaskAddress   (PowerShell: $env:FUND="0x...")
//   npx hardhat run scripts/local/fund.js --network localhost
const hre = require('hardhat');
const { loadDeployment } = require('../lib/deployment');
const { fundWallet } = require('./fund-lib');

async function main() {
  if (hre.network.name !== 'localhost') throw new Error('Only for --network localhost.');
  const info = loadDeployment('localhost');
  const list = String(process.env.FUND || '').split(',').map((s) => s.trim()).filter(Boolean);
  if (!list.length) throw new Error('Set FUND=0xAddress[,0xAddress2]');
  for (const w of list) await fundWallet(w, info);
}

main().catch((e) => {
  console.error(e.message || e);
  process.exit(1);
});
