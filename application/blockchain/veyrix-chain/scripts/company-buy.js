// OPTIONAL: the company wallet buys its slots like a normal member (Slot 1 .. COMPANY_BUY_UPTO),
// so its trees exist. Uses COMPANY_PRIVATE_KEY from veyrix-chain/.env and the Mock USDT faucet.
// npx hardhat run scripts/company-buy.js --network bscTestnet
// Local node: npx hardhat run scripts/company-buy.js --network localhost (company = Hardhat test account #1, no key needed)
const hre = require('hardhat');
const { ethers } = hre;
const { loadDeployment } = require('./lib/deployment');

async function main() {
  const info = loadDeployment(hre.network.name);
  let company;
  if (hre.network.name === 'localhost') {
    company = (await ethers.getSigners())[1]; // public Hardhat test account #1
  } else {
    let key = String(process.env.COMPANY_PRIVATE_KEY || '').trim();
    if (!key) throw new Error('COMPANY_PRIVATE_KEY is empty (or buy the slots from MetaMask instead).');
    if (!key.startsWith('0x')) key = '0x' + key;
    company = new ethers.Wallet(key, ethers.provider);
  }
  if (company.address.toLowerCase() !== info.company.toLowerCase()) throw new Error('Signer is not the company wallet ' + info.company);

  const upto = Math.max(1, Math.min(15, Number(process.env.COMPANY_BUY_UPTO || 2)));
  const core = new ethers.Contract(info.address, info.abi, company);
  const usdt = new ethers.Contract(info.usdt, [
    'function faucet(uint256)', 'function approve(address,uint256) returns (bool)', 'function balanceOf(address) view returns (uint256)',
  ], company);

  const have = Number((await core.members(company.address)).maxSlot);
  for (let s = have + 1; s <= upto; s++) {
    const price = await core.price(s);
    let bal = await usdt.balanceOf(company.address);
    const max = 10000n * 10n ** BigInt(info.usdtDecimals);
    while (bal < price) {
      const need = price - bal > max ? max : price - bal;
      await (await usdt.faucet(need)).wait();
      bal = await usdt.balanceOf(company.address);
    }
    await (await usdt.approve(info.address, price)).wait();
    const rc = await (await core.buySlot(s)).wait();
    console.log('Company bought Slot ' + s + ' (' + ethers.formatUnits(price, info.usdtDecimals) + ' USDT) tx ' + rc.hash);
  }
}

main().catch((e) => {
  console.error(e.message || e);
  process.exit(1);
});
