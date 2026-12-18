// Shared helpers for the simulation scripts (in-process Hardhat network only).
const hre = require('hardhat');
const { ethers } = hre;

const DAY = 86400;
const WEEK = 7 * DAY;

let pass = 0;
let fail = 0;
const failures = [];

function ok(cond, msg, extra) {
  if (cond) {
    pass++;
    console.log('  PASS ' + msg + (extra !== undefined ? ' [' + extra + ']' : ''));
  } else {
    fail++;
    failures.push(msg);
    console.log('  FAIL ' + msg + (extra !== undefined ? ' [' + extra + ']' : ''));
  }
}

function results() {
  return { pass, fail, failures };
}

/** expectRevert(() => core.connect(x).buySlot(3), 'msg', 'WrongSlot') */
async function expectRevert(fn, msg, errorName) {
  try {
    const tx = await fn();
    if (tx && tx.wait) await tx.wait();
    ok(false, msg, 'did not revert');
  } catch (e) {
    const text = String(e.message || e);
    ok(!errorName || text.includes(errorName), msg, errorName ? (text.includes(errorName) ? errorName : text.slice(0, 120)) : 'reverted');
  }
}

/** Fresh MockUSDT + VeyrixCore. Company = a fresh impersonated wallet. */
async function deploy(decimals = 18) {
  const [deployer] = await ethers.getSigners();
  const Usdt = await ethers.getContractFactory('MockUSDT', deployer);
  const usdt = await Usdt.deploy(decimals);
  await usdt.waitForDeployment();
  const company = await wallet('company');
  const Core = await ethers.getContractFactory('VeyrixCore', deployer);
  const core = await Core.deploy(await usdt.getAddress(), company.address);
  await core.waitForDeployment();
  const unit = 10n ** BigInt(decimals);
  const ctx = { usdt, core, company, unit, deployer, names: {} };
  ctx.names[company.address.toLowerCase()] = 'company';
  return ctx;
}

let walletNo = 0;
/** A fresh address we can send transactions from (impersonated, with gas money). */
async function wallet(label) {
  walletNo++;
  const address = ethers.getAddress('0x' + ethers.keccak256(ethers.toUtf8Bytes('vx-wallet-' + walletNo + '-' + (label || ''))).slice(26));
  await hre.network.provider.send('hardhat_setBalance', [address, '0x56BC75E2D63100000']); // 100 ETH
  const signer = await ethers.getImpersonatedSigner(address);
  signer.label = label || address.slice(0, 8);
  return signer;
}

async function register(ctx, sponsor, label) {
  const w = await wallet(label);
  await (await ctx.core.connect(w).register(sponsor.address)).wait();
  ctx.names[w.address.toLowerCase()] = w.label;
  return w;
}

/** Mint exactly the price, approve, buy. Returns the receipt. */
async function buy(ctx, who, slot) {
  const price = await ctx.core.price(slot);
  await (await ctx.usdt.mint(who.address, price)).wait();
  await (await ctx.usdt.connect(who).approve(await ctx.core.getAddress(), price)).wait();
  const tx = await ctx.core.connect(who).buySlot(slot);
  return tx.wait();
}

async function buyUpTo(ctx, who, slot) {
  for (let s = 1; s <= slot; s++) await buy(ctx, who, s);
}

async function buyOneStroke(ctx, who) {
  const price = await ctx.core.oneStrokePrice();
  await (await ctx.usdt.mint(who.address, price)).wait();
  await (await ctx.usdt.connect(who).approve(await ctx.core.getAddress(), price)).wait();
  return (await ctx.core.connect(who).buyOneStroke()).wait();
}

/** Register + buy Slot 1 (or up to `slot`). */
async function join(ctx, sponsor, label, slot = 1) {
  const w = await register(ctx, sponsor, label);
  if (slot > 0) await buyUpTo(ctx, w, slot);
  return w;
}

async function bal(ctx, who) {
  return ctx.usdt.balanceOf(who.address || who);
}

/** balance(contract) == totalFunds + reservedOpen + queued + totalUnpaid */
async function solvent(ctx, label) {
  const b = await ctx.usdt.balanceOf(await ctx.core.getAddress());
  const a = await ctx.core.accounted();
  ok(b === a, 'solvent: ' + label, 'balance ' + fmt(ctx, b) + ' = accounted ' + fmt(ctx, a));
  return b === a;
}

async function solventQuiet(ctx) {
  const b = await ctx.usdt.balanceOf(await ctx.core.getAddress());
  const a = await ctx.core.accounted();
  return { ok: b === a, b, a };
}

async function travel(seconds) {
  await hre.network.provider.send('evm_increaseTime', [Number(seconds)]);
  await hre.network.provider.send('evm_mine', []);
}

/** Move the chain clock to the next Monday 00:00 UTC (+ offset seconds). */
async function toNextWeek(offset = 60) {
  const now = Number((await ethers.provider.getBlock('latest')).timestamp);
  const week = Math.floor((now - 4 * DAY) / WEEK);
  const next = (week + 1) * WEEK + 4 * DAY + offset;
  await hre.network.provider.send('evm_setNextBlockTimestamp', [next]);
  await hre.network.provider.send('evm_mine', []);
}

async function toNextDay(offset = 60) {
  const now = Number((await ethers.provider.getBlock('latest')).timestamp);
  const next = (Math.floor(now / DAY) + 1) * DAY + offset;
  await hre.network.provider.send('evm_setNextBlockTimestamp', [next]);
  await hre.network.provider.send('evm_mine', []);
}

/** Run the queue until it is empty. */
async function drain(ctx, steps = 200) {
  for (let i = 0; i < 100; i++) {
    await (await ctx.core.run(steps)).wait();
    const [jobs, rebirths] = await ctx.core.pending();
    if (jobs === 0n && rebirths === 0n) return;
  }
  throw new Error('queue did not drain');
}

/** Payout events of a receipt: [{to, kind, level, ref, gross, net}] */
function payouts(ctx, receipt) {
  const out = [];
  for (const log of receipt.logs) {
    try {
      const p = ctx.core.interface.parseLog(log);
      if (p && p.name === 'Payout') {
        out.push({ to: p.args.to, kind: Number(p.args.kind), level: Number(p.args.level), ref: Number(p.args.ref), gross: p.args.gross, net: p.args.net });
      }
    } catch (_) { /* other contract */ }
  }
  return out;
}

function events(ctx, receipt, name) {
  const out = [];
  for (const log of receipt.logs) {
    try {
      const p = ctx.core.interface.parseLog(log);
      if (p && p.name === name) out.push(p.args);
    } catch (_) { /* skip */ }
  }
  return out;
}

function fmt(ctx, v) {
  return ethers.formatUnits(v, ctx.decimals || 18);
}

function usd(ctx, whole) {
  return BigInt(Math.round(whole * 10000)) * ctx.unit / 10000n;
}

function name(ctx, addr) {
  return ctx.names[String(addr).toLowerCase()] || String(addr).slice(0, 8);
}

module.exports = {
  hre, ethers, DAY, WEEK, ok, results, expectRevert, deploy, wallet, register, buy, buyUpTo, buyOneStroke,
  join, bal, solvent, solventQuiet, travel, toNextWeek, toNextDay, drain, payouts, events, fmt, usd, name,
};
