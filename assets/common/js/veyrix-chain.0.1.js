/*
 * Veyrix chain mode — wallet helper (vanilla JS, MetaMask / any EIP-1193 wallet).
 * The member's own wallet signs every transaction; the server never holds a key.
 * Needs window.veyrixChain (printed by the page from config/veyrix.php 'chain').
 */
(function (window) {
  "use strict";

  var SEL = {
    register: "0x4420e486",      // register(address)
    buySlot: "0xab2874cb",       // buySlot(uint256)
    buyOneStroke: "0x46f402a7",  // buyOneStroke()
    run: "0xa444f5e9",           // run(uint256)
    payUnpaid: "0xc258c526",     // payUnpaid(address)
    price: "0x26a49e37",         // price(uint256)
    oneStrokePrice: "0x021f4b44",
    members: "0x08ae4b0c",       // members(address)
    approve: "0x095ea7b3",       // approve(address,uint256)
    allowance: "0xdd62ed3e",     // allowance(address,address)
    balanceOf: "0x70a08231",     // balanceOf(address)
    faucet: "0x57915897"         // faucet(uint256)  (Mock USDT only)
  };

  var ERRORS = {
    "0x3a81d6fc": "This wallet is already registered on the Veyrix contract.",
    "0x40c6fd32": "Your sponsor has not joined on chain yet. Ask your sponsor to join first.",
    "0xaba47339": "Join on chain first (register with your sponsor).",
    "0xe2e67765": "Slots must be activated in order (or One Stroke is only for members with no slot).",
    "0xf499da20": "USDT payment failed: check your Mock USDT balance and approval.",
    "0x4d63c252": "Nothing to pay.",
    "0xab143c06": "Busy, please try again."
  };

  function cfg() { return window.veyrixChain || {}; }

  function pad(hex) { return ("0".repeat(64) + hex).slice(-64); }
  function encAddress(a) { return pad(String(a).toLowerCase().replace(/^0x/, "")); }
  function encUint(n) { return pad(BigInt(n).toString(16)); }
  function word(hex, i) { return "0x" + String(hex).replace(/^0x/, "").substr(i * 64, 64); }

  /** "12.5" -> token units as BigInt (decimals from config) */
  function toUnits(amount) {
    var dec = Number(cfg().decimals || 18);
    var parts = String(amount).split(".");
    var frac = ((parts[1] || "") + "0".repeat(dec)).slice(0, dec);
    return BigInt(parts[0] || "0") * (10n ** BigInt(dec)) + BigInt(frac || "0");
  }

  function fromUnits(units) {
    var dec = BigInt(cfg().decimals || 18);
    var u = BigInt(units);
    var whole = u / (10n ** dec);
    var frac = (u % (10n ** dec)).toString().padStart(Number(dec), "0").slice(0, 4);
    return Number(whole.toString() + "." + frac);
  }

  function errorText(err) {
    if (!err) return "Transaction failed.";
    if (err.code === 4001) return "You rejected the request in your wallet.";
    var data = err.data && (err.data.data || err.data) || (err.error && err.error.data);
    if (typeof data === "object" && data && data.data) data = data.data;
    if (typeof data === "string" && data.length >= 10 && ERRORS[data.slice(0, 10)]) return ERRORS[data.slice(0, 10)];
    var msg = String(err.message || err);
    for (var k in ERRORS) { if (msg.indexOf(k) !== -1) return ERRORS[k]; }
    if (/insufficient funds/i.test(msg)) return "Not enough " + (cfg().nativeSymbol || "ETH") + " for gas in your wallet.";
    return msg.length > 200 ? msg.slice(0, 200) + "…" : msg;
  }

  function eth() {
    if (!window.ethereum) throw new Error("No wallet found. Please install MetaMask.");
    return window.ethereum;
  }

  async function ensureChain() {
    var c = cfg();
    var want = "0x" + Number(c.chainId).toString(16);
    var have = await eth().request({ method: "eth_chainId" });
    if (String(have).toLowerCase() === want) return;
    try {
      await eth().request({ method: "wallet_switchEthereumChain", params: [{ chainId: want }] });
    } catch (e) {
      if (e && (e.code === 4902 || /Unrecognized chain/i.test(String(e.message)))) {
        await eth().request({
          method: "wallet_addEthereumChain",
          params: [{
            chainId: want,
            chainName: c.chainName,
            rpcUrls: [c.rpcUrl],
            nativeCurrency: { name: c.nativeSymbol, symbol: c.nativeSymbol, decimals: 18 }
          }]
        });
      } else {
        throw e;
      }
    }
  }

  /** Connect + correct network. Returns the lower-case account. */
  /**
   * pick = true: MetaMask shows its account list first, so the person chooses
   * the account (otherwise it silently returns the account already connected
   * to this site, which may not be the one selected in MetaMask).
   */
  async function connect(expected, pick) {
    if (pick) {
      try {
        await eth().request({ method: "wallet_requestPermissions", params: [{ eth_accounts: {} }] });
      } catch (e) {
        if (e && e.code === 4001) throw e; // rejected
        // wallets without wallet_requestPermissions: fall back to eth_requestAccounts
      }
    }
    var accounts = await eth().request({ method: "eth_requestAccounts" });
    var account = String(accounts[0] || "").toLowerCase();
    if (!account) throw new Error("No wallet account selected.");
    if (expected && account !== String(expected).toLowerCase()) {
      throw new Error("Please select your registered wallet " + expected.slice(0, 6) + "…" + expected.slice(-4) + " in MetaMask.");
    }
    await ensureChain();
    return account;
  }

  async function call(to, data, from) {
    var tx = { to: to, data: data };
    if (from) tx.from = from;
    return eth().request({ method: "eth_call", params: [tx, "latest"] });
  }

  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  /** Simulate first (clear error before the wallet opens), send, wait for the receipt. */
  async function send(from, to, data, onHash) {
    await call(to, data, from); // throws with the revert reason
    var hash = await eth().request({ method: "eth_sendTransaction", params: [{ from: from, to: to, data: data }] });
    if (onHash) onHash(hash);
    for (var i = 0; i < 180; i++) {
      var r = await eth().request({ method: "eth_getTransactionReceipt", params: [hash] });
      if (r) {
        if (r.status !== "0x1") throw new Error("Transaction failed on chain: " + hash);
        return hash;
      }
      await sleep(1500);
    }
    throw new Error("Still waiting for confirmation of " + hash + ". Reload the page in a minute.");
  }

  async function member(wallet) {
    var r = await call(cfg().core, SEL.members + encAddress(wallet));
    return { sponsor: "0x" + word(r, 0).slice(-40), id: Number(BigInt(word(r, 1))), maxSlot: Number(BigInt(word(r, 2))) };
  }

  async function usdtBalance(wallet) {
    return BigInt(await call(cfg().usdt, SEL.balanceOf + encAddress(wallet)));
  }

  async function approveIfNeeded(from, units, onStep) {
    var have = BigInt(await call(cfg().usdt, SEL.allowance + encAddress(from) + encAddress(cfg().core)));
    if (have >= units) return;
    if (onStep) onStep("approve");
    await send(from, cfg().usdt, SEL.approve + encAddress(cfg().core) + encUint(units));
  }

  // Not on the contract yet (e.g. after a new deployment): join with the
  // sponsor Laravel knows (cfg().sponsorWallet) before paying. Only gas, no USDT.
  async function ensureJoined(from, onStep) {
    var me = await member(from);
    if (me.id !== 0) return false;
    var sp = String(cfg().sponsorWallet || "");
    if (!/^0x[0-9a-fA-F]{40}$/.test(sp)) throw new Error("Join on chain first (register with your sponsor).");
    if ((await member(sp)).id === 0) throw new Error("Your sponsor (" + sp.slice(0, 6) + "..." + sp.slice(-4) + ") has not joined the Veyrix contract yet. Ask your sponsor to join first — no payment was made.");
    if (onStep) onStep("register");
    await send(from, cfg().core, SEL.register + encAddress(sp));
    return true;
  }

  async function checkFunds(from, units) {
    var bal = await usdtBalance(from);
    if (bal < units) throw new Error("Not enough Mock USDT: you have " + fromUnits(bal) + ", need " + fromUnits(units) + ". Use 'Get Mock USDT' first.");
  }

  var VX = {
    cfg: cfg,
    connect: connect,
    member: member,
    usdtBalance: usdtBalance,
    toUnits: toUnits,
    fromUnits: fromUnits,
    errorText: errorText,

    /** Wallet sign-in: sign the server's one-time message. */
    signMessage: async function (account, message) {
      var bytes = new TextEncoder().encode(message), hex = "0x";
      for (var i = 0; i < bytes.length; i++) hex += bytes[i].toString(16).padStart(2, "0");
      return eth().request({ method: "personal_sign", params: [hex, account] });
    },

    register: async function (from, sponsor, onHash) {
      return send(from, cfg().core, SEL.register + encAddress(sponsor), onHash);
    },

    ensureJoined: ensureJoined,

    buySlot: async function (from, slot, onStep) {
      var price = BigInt(await call(cfg().core, SEL.price + encUint(slot)));
      await checkFunds(from, price);
      await ensureJoined(from, onStep);
      await approveIfNeeded(from, price, onStep);
      if (onStep) onStep("buy");
      return send(from, cfg().core, SEL.buySlot + encUint(slot));
    },

    buyOneStroke: async function (from, onStep) {
      var price = BigInt(await call(cfg().core, SEL.oneStrokePrice));
      await checkFunds(from, price);
      await ensureJoined(from, onStep);
      await approveIfNeeded(from, price, onStep);
      if (onStep) onStep("buy");
      return send(from, cfg().core, SEL.buyOneStroke);
    },

    /** Mock USDT faucet (test token only, max 10,000 per call). */
    faucet: async function (from, amount) {
      return send(from, cfg().usdt, SEL.faucet + encUint(toUnits(amount)));
    },

    run: async function (from, steps) {
      return send(from, cfg().core, SEL.run + encUint(steps || 40));
    },

    payUnpaid: async function (from, who) {
      return send(from, cfg().core, SEL.payUnpaid + encAddress(who));
    },

    /** Ask Laravel to read the new chain events now. */
    sync: function (extra) {
      return new Promise(function (resolve) {
        var data = Object.assign({ _token: (typeof token !== "undefined" ? token : "") }, extra || {});
        window.jQuery.ajax({
          type: "POST", url: cfg().syncUrl, data: data, dataType: "json",
          success: function (res) { resolve(res || {}); },
          error: function () { resolve({ success: false, error: "Sync request failed." }); }
        });
      });
    }
  };

  window.VeyrixChain = VX;
})(window);
