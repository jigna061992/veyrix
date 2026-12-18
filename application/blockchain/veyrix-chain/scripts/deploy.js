// Deploy VeyrixCore(USDT_ADDRESS, COMPANY_ADDRESS) to BSC Testnet.
// npx hardhat run scripts/deploy.js --network bscTestnet
// Writes address + ABI + deployBlock to:
//   application/blockchain/abi/VeyrixCore.json
//   application/storage/app/blockchain/VeyrixCore.json
const fs = require('fs');
const path = require('path');
const hre = require('hardhat');
const { ethers } = hre;

async function main() {
  const net = await ethers.provider.getNetwork();
  if (hre.network.name !== 'bscTestnet' || net.chainId !== 97n) {
    throw new Error('Deploy only to bscTestnet (chainId 97). Got ' + hre.network.name + ' / ' + net.chainId);
  }

  const usdt = ethers.getAddress(String(process.env.USDT_ADDRESS || '').trim());
  const company = ethers.getAddress(String(process.env.COMPANY_ADDRESS || '').trim());
  const [deployer] = await ethers.getSigners();
  if (!deployer) throw new Error('DEPLOYER_PRIVATE_KEY missing in veyrix-chain/.env');

  const token = new ethers.Contract(usdt, ['function decimals() view returns (uint8)', 'function symbol() view returns (string)'], ethers.provider);
  const decimals = await token.decimals();
  const symbol = await token.symbol();
  if (Number(decimals) < 4) throw new Error('USDT decimals must be >= 4');

  const bnb = await ethers.provider.getBalance(deployer.address);
  console.log('Network     : bscTestnet (97)');
  console.log('Deployer    : ' + deployer.address + ' (' + ethers.formatEther(bnb) + ' tBNB)');
  console.log('USDT        : ' + usdt + ' (' + symbol + ', ' + decimals + ' decimals)');
  console.log('Company     : ' + company);

  const Core = await ethers.getContractFactory('VeyrixCore', deployer);
  const core = await Core.deploy(usdt, company);
  const tx = core.deploymentTransaction();
  console.log('Deploy tx   : ' + tx.hash);
  const receipt = await tx.wait(2);
  const address = await core.getAddress();
  console.log('VeyrixCore  : ' + address + ' (block ' + receipt.blockNumber + ')');

  const artifact = await hre.artifacts.readArtifact('VeyrixCore');
  const out = {
    contract: 'VeyrixCore',
    network: 'bscTestnet',
    chainId: 97,
    address,
    deployBlock: receipt.blockNumber,
    deployTx: tx.hash,
    usdt,
    usdtDecimals: Number(decimals),
    company,
    deployer: deployer.address,
    deployedAt: new Date().toISOString(),
    explorer: 'https://testnet.bscscan.com/address/' + address,
    abi: artifact.abi,
  };

  const targets = [
    path.resolve(__dirname, '../../abi/VeyrixCore.json'),
    path.resolve(__dirname, '../../../storage/app/blockchain/VeyrixCore.json'),
  ];
  for (const file of targets) {
    fs.mkdirSync(path.dirname(file), { recursive: true });
    fs.writeFileSync(file, JSON.stringify(out, null, 2));
    console.log('Written     : ' + file);
  }

  const core2 = await ethers.getContractAt('VeyrixCore', address);
  console.log('Check       : member #1 = ' + (await core2.memberById(1)) + ', unit = ' + (await core2.unit()));
}

main().catch((e) => {
  console.error(e.message || e);
  process.exit(1);
});
