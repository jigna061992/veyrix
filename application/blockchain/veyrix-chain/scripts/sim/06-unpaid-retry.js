// 06 — a member transfer that fails does not stop the purchase: it is stored in
//      unpaid[member] and anyone can retry with payUnpaid(). Tokens without a return value work.
const h = require('../lib/helpers');

module.exports = async function () {
  console.log('\n=== 06 unpaid + payUnpaid + no-return token ===');
  const ctx = await h.deploy();
  const { core, company, usdt } = ctx;

  const A = await h.join(ctx, company, 'A');
  const B = await h.register(ctx, A, 'B');

  await (await usdt.setBlocked(A.address, true)).wait(); // transfers to A now return false
  const a0 = await h.bal(ctx, A);
  const rc = await h.buy(ctx, B, 1);
  const failed = h.events(ctx, rc, 'TransferFailed');
  h.ok(failed.length === 2 && failed.every((f) => f.to === A.address), "B's purchase went through although A's 2 transfers failed");
  const due = h.usd(ctx, (4 + 0.25) * 0.95);
  h.ok((await core.unpaid(A.address)) === due && (await h.bal(ctx, A)) === a0, 'A unpaid = 4.0375 (95% of direct + level), nothing received yet');
  h.ok((await core.totalUnpaid()) === due, 'totalUnpaid tracked');
  await h.solvent(ctx, 'with unpaid held');

  const stranger = await h.wallet('stranger');
  await (await core.connect(stranger).payUnpaid(A.address)).wait(); // still blocked -> stored again
  h.ok((await core.unpaid(A.address)) === due, 'retry while still blocked keeps the amount in unpaid');
  await (await usdt.setBlocked(A.address, false)).wait();
  await (await core.connect(stranger).payUnpaid(A.address)).wait();
  h.ok((await core.unpaid(A.address)) === 0n && (await h.bal(ctx, A)) - a0 === due, 'anyone can call payUnpaid(A): A receives 4.0375');
  await h.expectRevert(() => core.connect(stranger).payUnpaid(A.address), 'nothing left to pay', 'NothingToPay');
  await h.solvent(ctx, 'after payUnpaid');

  // company transfer failing is also kept (company never blocks the flow)
  await (await usdt.setBlocked(company.address, true)).wait();
  await h.join(ctx, A, 'C');
  h.ok((await core.unpaid(company.address)) > 0n, 'company share kept in unpaid[company] when its transfer fails');
  await (await usdt.setBlocked(company.address, false)).wait();
  await (await core.payUnpaid(company.address)).wait();
  h.ok((await core.unpaid(company.address)) === 0n, 'company paid by payUnpaid');

  // USDT-mainnet style token: transfer / transferFrom return no value
  await (await usdt.setNoReturn(true)).wait();
  const a1 = await h.bal(ctx, A);
  await h.join(ctx, A, 'D');
  // shared tree: A top, B index 1, C index 2, D index 3 (under B) -> A is D's Level 2: 40% direct + 5% level, 95% of it
  h.ok((await h.bal(ctx, A)) - a1 === h.usd(ctx, 4.5 * 0.95) && (await core.totalUnpaid()) === 0n, 'token that returns no value: purchase and payouts work (A +4.275)');
  await (await usdt.setNoReturn(false)).wait();
  await h.solvent(ctx, 'end of 06');
};
