const { ethers } = require('hardhat');

// LOCAL ONLY: 100 test ETH (gas) + 10,000 Mock USDT to a wallet.
async function fundWallet(address, info) {
  const to = ethers.getAddress(address);
  const [deployer] = await ethers.getSigners();
  await (await deployer.sendTransaction({ to, value: ethers.parseEther('100') })).wait();
  const usdt = new ethers.Contract(info.usdt, ['function mint(address,uint256)'], deployer);
  await (await usdt.mint(to, ethers.parseUnits('10000', info.usdtDecimals))).wait();
  console.log('Funded      : ' + to + ' (+100 ETH, +10,000 Mock USDT)');
}

module.exports = { fundWallet };
