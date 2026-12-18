// Where a deployment is written / read, per network.
//   localhost  -> application/storage/app/blockchain/VeyrixCore.localhost.json
//   bscTestnet -> application/storage/app/blockchain/VeyrixCore.json (+ blockchain/abi/VeyrixCore.json)
const fs = require('fs');
const path = require('path');

const STORAGE = path.resolve(__dirname, '../../../../storage/app/blockchain');

function deploymentFile(network) {
  return path.join(STORAGE, network === 'localhost' ? 'VeyrixCore.localhost.json' : 'VeyrixCore.json');
}

function loadDeployment(network) {
  const file = deploymentFile(network);
  if (!fs.existsSync(file)) throw new Error('No deployment for ' + network + ' (' + file + '). Deploy first.');
  return JSON.parse(fs.readFileSync(file, 'utf8'));
}

function saveDeployment(network, data) {
  const file = deploymentFile(network);
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, JSON.stringify(data, null, 2));
  return file;
}

module.exports = { deploymentFile, loadDeployment, saveDeployment };
