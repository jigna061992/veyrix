// VEYRIX on-chain core — Hardhat is only a dev/deploy tool.
// The deployer key is read ONLY from this folder's .env (never from Laravel's .env).
require('@nomicfoundation/hardhat-ethers');
const path = require('path');
require('dotenv').config({ path: path.resolve(__dirname, '.env') });

function deployerAccounts() {
  let key = String(process.env.DEPLOYER_PRIVATE_KEY || '').trim().replace(/^["']|["']$/g, '');
  if (!key) return [];
  if (!key.startsWith('0x')) key = '0x' + key;
  if (!/^0x[0-9a-fA-F]{64}$/.test(key)) {
    console.warn('DEPLOYER_PRIVATE_KEY in veyrix-chain/.env is not 64 hex characters — ignored.');
    return [];
  }
  return [key];
}

/** @type import('hardhat/config').HardhatUserConfig */
module.exports = {
  solidity: {
    version: '0.8.24',
    settings: {
      optimizer: { enabled: true, runs: 200 },
      evmVersion: 'paris',
    },
  },
  networks: {
    hardhat: {
      // In-process network for the simulation scripts. Same size limit as BSC.
      allowUnlimitedContractSize: false,
      blockGasLimit: 140_000_000,
    },
    // Local node: npx hardhat node (chainId 31337). Uses its own public test accounts.
    localhost: {
      url: 'http://127.0.0.1:8545',
      chainId: 31337,
    },
    bscTestnet: {
      url: process.env.BSC_TESTNET_RPC || 'https://data-seed-prebsc-1-s1.bnbchain.org:8545',
      chainId: 97,
      accounts: deployerAccounts(),
    },
  },
};
