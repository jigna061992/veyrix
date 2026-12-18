// LOCAL ONLY: deploy MockUSDT + VeyrixCore to the local Hardhat node.
//   Terminal 1: npx hardhat node
//   Terminal 2: npx hardhat run scripts/local/deploy-local.js --network localhost
// Company wallet = Hardhat test account #1 (a public test key, local only).
// Optional: FUND="0xabc...,0xdef..." gives each wallet 100 test ETH + 10,000 Mock USDT.
const hre = require('hardhat');
const { ethers } = hre;
const { saveDeployment } = require('../lib/deployment');
const { fundWallet } = require('./fund-lib');

async function main() {
  const net = await ethers.provider.getNetwork();
  if (hre.network.name !== 'localhost' || net.chainId !== 31337n) {
    throw new Error('deploy-local.js is only for --network localhost (chainId 31337).');
  }
  const [deployer, company] = await ethers.getSigners();

  const usdt = await (await ethers.getContractFactory('MockUSDT', deployer)).deploy(18);
  await usdt.waitForDeployment();
  const core = await (await ethers.getContractFactory('VeyrixCore', deployer)).deploy(await usdt.getAddress(), company.address);
  const receipt = await core.deploymentTransaction().wait();
  const block = await ethers.provider.getBlock(receipt.blockNumber);

  const artifact = await hre.artifacts.readArtifact('VeyrixCore');
  const out = {
    contract: 'VeyrixCore',
    network: 'localhost',
    chainId: 31337,
    rpcUrl: 'http://127.0.0.1:8545',
    address: await core.getAddress(),
    deployBlock: receipt.blockNumber,
    deployBlockHash: block.hash,
    deployTx: receipt.hash,
    usdt: await usdt.getAddress(),
    usdtDecimals: 18,
    company: company.address,
    deployer: deployer.address,
    deployedAt: new Date().toISOString(),
    abi: artifact.abi,
  };
  const file = saveDeployment('localhost', out);

  console.log('MockUSDT    : ' + out.usdt);
  console.log('VeyrixCore  : ' + out.address + ' (block ' + out.deployBlock + ')');
  console.log('Company     : ' + out.company + ' (Hardhat account #1)');
  console.log('Written     : ' + file);

  const list = String(process.env.FUND || '').split(',').map((s) => s.trim()).filter(Boolean);
  for (const w of list) await fundWallet(w, out);
}

main().catch((e) => {
  console.error(e.message || e);
  process.exit(1);
});
