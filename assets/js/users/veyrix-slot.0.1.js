/**
 * Veyrix Slot Module — slot purchase (Veyrix_Project_Report.pdf §12):
 * wallet connect -> slot select -> USDT (BEP20) transfer of the full slot
 * price to the receive wallet -> server verifies the transfer on-chain and
 * activates the slot (tree placement + commissions happen server-side).
 *
 * Needs (from master layout): jQuery, web3, common.0.9.js
 * (connectwallet, accounts, token, blockui/unblockui, successalert, erroralert).
 */
(function ($) {
  "use strict";

  var cfg = window.veyrixSlot || {};
  var PENDING_KEY = "veyrix_pending_slot_tx";
  var PERMANENT = ["reverted", "amount_mismatch", "used", "sequence", "invalid", "rule", "config"];
  var inFlight = false;

  var ERC20_ABI = [
    {
      inputs: [{ name: "account", type: "address" }],
      name: "balanceOf",
      outputs: [{ name: "", type: "uint256" }],
      stateMutability: "view",
      type: "function",
    },
    {
      inputs: [
        { name: "recipient", type: "address" },
        { name: "amount", type: "uint256" },
      ],
      name: "transfer",
      outputs: [{ name: "", type: "bool" }],
      stateMutability: "nonpayable",
      type: "function",
    },
  ];

  // Slot prices are whole dollars; convert to token units without float error.
  function toUnits(amount, decimals) {
    var cents = BigInt(Math.round(Number(amount) * 100));
    return (cents * BigInt(10) ** BigInt(decimals - 2)).toString();
  }

  function savePending(data) {
    try { localStorage.setItem(PENDING_KEY, JSON.stringify(data)); } catch (e) {}
  }
  function readPending() {
    try { return JSON.parse(localStorage.getItem(PENDING_KEY) || "null"); } catch (e) { return null; }
  }
  function clearPending() {
    try { localStorage.removeItem(PENDING_KEY); } catch (e) {}
  }

  function fail(message) {
    inFlight = false;
    unblockui();
    erroralert(message);
  }

  async function buySlot(slot, amount) {
    if (inFlight) return;
    inFlight = true;
    blockui();

    try {
      if (!window.ethereum) {
        return fail("MetaMask (or a Web3 wallet) is required to activate a slot.");
      }
      if (!cfg.receiveWallet || !cfg.usdtAddress) {
        return fail("Payment configuration is missing. Please contact support — no payment was made.");
      }

      await connectwallet();
      if (!accounts || !accounts[0]) {
        return fail("Could not detect your connected wallet. Please reconnect and try again — no payment was made.");
      }
      if (!cfg.memberWallet || accounts[0].toLowerCase() !== cfg.memberWallet.toLowerCase()) {
        return fail(
          "Connected wallet (" + obscureAddress(accounts[0]) + ") does not match your registered wallet. " +
            "Switch to your registered wallet and try again — no payment was made."
        );
      }

      var currentChain = parseInt(await window.ethereum.request({ method: "eth_chainId" }), 16);
      if (currentChain !== Number(cfg.chainId)) {
        return fail("Please switch your wallet to " + (Number(cfg.chainId) === 97 ? "BSC Testnet" : "BNB Smart Chain") + " and try again.");
      }

      var usdt = new web3.eth.Contract(ERC20_ABI, cfg.usdtAddress);
      var amountUnits = toUnits(amount, cfg.decimals || 18);

      var balance = await usdt.methods.balanceOf(accounts[0]).call();
      if (BigInt(balance) < BigInt(amountUnits)) {
        return fail("Not enough USDT in your wallet for Slot " + slot + " ($" + amount + "). Add USDT (BEP20) and try again.");
      }

      var receipt = await usdt.methods
        .transfer(cfg.receiveWallet, amountUnits)
        .send({ from: accounts[0] })
        .on("transactionHash", function (hash) {
          // Saved before confirmation, so a closed tab can still be verified later.
          savePending({ hash: hash, slot: slot, amount: amount });
        });

      if (!receipt || !receipt.status) {
        clearPending();
        return fail("The payment failed on the blockchain. No USDT was transferred.");
      }

      verify(receipt.transactionHash, slot, 8);
    } catch (err) {
      console.error(err);
      var pending = readPending();
      if (pending && pending.slot === slot) {
        // Hash exists — the transfer may still confirm; keep checking.
        verify(pending.hash, slot, 8);
        return;
      }
      fail((err && err.message) || "Payment was cancelled or failed. No USDT was transferred.");
    }
  }

  function verify(hash, slot, attemptsLeft) {
    $.ajax({
      type: "POST",
      url: cfg.submitUrl,
      data: { _token: token, hash: hash, slot: slot },
      dataType: "json",
      success: function (res) {
        if (res && res.success && res.activated) {
          clearPending();
          showSuccess(slot, res.message);
          return;
        }

        var code = res && res.reason_code;
        if (PERMANENT.indexOf(code) === -1 && attemptsLeft > 0) {
          setTimeout(function () { verify(hash, slot, attemptsLeft - 1); }, 5000);
          return;
        }
        if (PERMANENT.indexOf(code) !== -1) {
          clearPending(); // the error message keeps the tx hash for support
        }
        fail((res && res.error) || "Activation failed. Contact support with tx " + hash);
      },
      error: function () {
        if (attemptsLeft > 0) {
          setTimeout(function () { verify(hash, slot, attemptsLeft - 1); }, 5000);
          return;
        }
        fail("Network error while confirming. Do NOT pay again — reload this page in a minute, or contact support with tx " + hash);
      },
    });
  }

  // ---- helpers for the confirm / success popups ----
  function money(n) {
    return Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function setText(scope, key, value) {
    $(scope).find('[data-vx="' + key + '"]').text(value);
  }
  function modal(id) {
    var el = document.getElementById(id);
    if (!el || !window.bootstrap || !bootstrap.Modal) return null;
    return bootstrap.Modal.getOrCreateInstance(el);
  }

  var selected = null; // { slot, amount } chosen in step 2

  // Step 3 — fill the popup with price, balance and commission split.
  function fillConfirm() {
    if (!selected) return;
    var box = "#vxConfirmModal";
    var amount = selected.amount;
    var balance = Number(cfg.balance || 0);
    var place0 = cfg.placement && Number(cfg.placement.slot) === Number(selected.slot) ? cfg.placement : null;
    // the 40% always goes to the member's own sponsor, also on spillover; 0 only without a sponsor
    var direct = place0 && place0.sponsorPaid === false ? 0 : amount * Number(cfg.directPercent || 0) / 100;
    var paidOut = direct;

    setText(box, "slot", selected.slot);
    setText(box, "amount", money(amount));
    setText(box, "amount2", money(amount));
    setText(box, "balance", money(balance));
    setText(box, "after", money(Math.max(0, balance - amount)));
    setText(box, "direct", money(direct));
    // Only the tree owner gets the level % of the place (server preview);
    // the other levels -> company.
    var place = cfg.placement && Number(cfg.placement.slot) === Number(selected.slot) ? cfg.placement : null;
    var receivers = (place && place.receivers) || {};
    $.each(cfg.levelPercents || {}, function (lvl, pct) {
      var who = receivers[lvl];
      var v = who ? amount * Number(pct) / 100 : 0;
      paidOut += v;
      setText(box, "level" + lvl, money(v));
      setText(box, "receiver" + lvl, who ? who + (Number(place.sponsorLevel) === Number(lvl) ? " (your sponsor)" : "") : "");
      $(box).find(".vx-level-row-" + lvl).toggle(!!who);
    });
    setText(box, "rest", money(Math.max(0, amount - paidOut)));

    var short = (cfg.mode === "demo" || cfg.mode === "chain") ? Math.max(0, amount - balance) : 0;
    var topUp = Math.ceil(short * 100) / 100;
    setText(box, "short", money(short));
    setText(box, "short2", money(topUp));
    $("#vxConfirmWarn").toggleClass("show", short > 0);
    $("#vxConfirmBtn").prop("disabled", short > 0);
    $("#vxTopUpBtn").data("amount", topUp);
  }

  function openConfirm(slot, amount) {
    selected = { slot: slot, amount: amount };
    fillConfirm();
    var m = modal("vxConfirmModal");
    if (m) {
      m.show();
    } else if (window.confirm("Pay " + amount + " USDT to activate Slot " + slot + "?")) {
      pay();
    }
  }

  // Step 4 — success popup with links to the tree / income.
  function showSuccess(slot, message) {
    inFlight = false;
    unblockui();
    var cm = modal("vxConfirmModal");
    if (cm) cm.hide();
    var box = "#vxSuccessModal";
    setText(box, "okslot", slot);
    setText(box, "okmsg", message || "Your slot is active.");
    $("#vxOkTree").attr("href", (cfg.treeUrl || "slot-tree") + "?slot=" + slot);
    var sm = modal("vxSuccessModal");
    if (sm) {
      sm.show();
    } else {
      successalert(message || "Slot activated successfully!");
      setTimeout(function () { window.location.reload(); }, 2500);
    }
  }

  function pay() {
    if (!selected) return;
    if (cfg.mode === "demo") {
      buySlotDemo(selected.slot, selected.amount);
    } else if (cfg.mode === "chain") {
      buySlotChain(selected.slot);
    } else {
      var cm = modal("vxConfirmModal");
      if (cm) cm.hide();
      buySlot(selected.slot, selected.amount);
    }
  }

  // ---- Demo mode: Mock USDT wallet in the database, no blockchain ----
  function buySlotDemo(slot, amount) {
    if (inFlight) return;
    inFlight = true;
    blockui();
    $.ajax({
      type: "POST",
      url: cfg.submitUrl,
      data: { _token: token, slot: slot },
      dataType: "json",
      success: function (res) {
        if (res && res.success && res.activated) {
          if (res.balance !== undefined) cfg.balance = Number(res.balance);
          showSuccess(slot, res.message);
          return;
        }
        fail((res && res.error) || "Activation failed.");
      },
      error: function () { fail("Network error. Please try again."); },
    });
  }

  // ---- Chain mode: approve + buySlot on the VeyrixCore contract from MetaMask ----
  async function buySlotChain(slot) {
    if (inFlight) return;
    inFlight = true;
    blockui();
    var hash = null;
    try {
      var from = await VeyrixChain.connect(cfg.memberWallet);
      hash = await VeyrixChain.buySlot(from, slot);
    } catch (err) {
      fail(VeyrixChain.errorText(err));
      return;
    }
    // paid on chain: let Laravel read it
    $.ajax({
      type: "POST",
      url: cfg.submitUrl,
      data: { _token: token, hash: hash, slot: slot },
      dataType: "json",
      success: function (res) {
        if (res && res.success) { showSuccess(slot, res.message); return; }
        fail((res && res.error) || "Paid on chain; reload the page in a minute.");
      },
      error: function () { fail("Paid on chain (tx " + hash + "). Reload the page in a minute."); },
    });
  }

  // Chain mode: Mock USDT faucet() is called from the member's own wallet.
  async function addChainUsdt(amount, done) {
    blockui();
    try {
      var from = await VeyrixChain.connect(cfg.memberWallet);
      await VeyrixChain.faucet(from, amount);
      var bal = VeyrixChain.fromUnits(await VeyrixChain.usdtBalance(from));
      cfg.balance = bal;
      $("#vxMockBalance").text(money(bal));
      unblockui();
      done(bal, money(amount) + " Mock USDT added to your wallet.");
    } catch (err) {
      unblockui();
      erroralert(VeyrixChain.errorText(err));
    }
  }

  // Adds Mock USDT to the demo wallet; done(newBalance) on success.
  function addDemoUsdt(amount, done) {
    amount = Number(amount);
    if (!amount || amount <= 0) {
      erroralert("Enter an amount of demo USDT.");
      return;
    }
    if (cfg.faucetMax && amount > cfg.faucetMax) {
      erroralert("Max " + money(cfg.faucetMax) + " demo USDT per click.");
      return;
    }
    if (cfg.mode === "chain") {
      addChainUsdt(amount, done);
      return;
    }
    blockui();
    $.ajax({
      type: "POST",
      url: cfg.faucetUrl,
      data: { _token: token, amount: amount },
      dataType: "json",
      success: function (res) {
        unblockui();
        if (res && res.success) {
          cfg.balance = Number(res.balance);
          $("#vxMockBalance").text(money(res.balance));
          done(cfg.balance, res.message);
        } else {
          erroralert((res && res.error) || "Could not add demo USDT.");
        }
      },
      error: function () { unblockui(); erroralert("Network error. Please try again."); },
    });
  }

  $(document).on("click", "#vxFaucetBtn", function () {
    addDemoUsdt($("#vxFaucetAmount").val(), function (bal, message) {
      successalert(message || "Demo USDT added.");
      setTimeout(function () { window.location.reload(); }, 1500);
    });
  });

  $(document).on("click", ".vx-quick-amt", function () {
    $("#vxFaucetAmount").val($(this).data("amount"));
  });

  // "Add X Demo USDT" inside the confirm popup — tops up the shortfall and stays in the popup.
  $(document).on("click", "#vxTopUpBtn", function () {
    var needed = Number($(this).data("amount"));
    var max = Number(cfg.faucetMax || 0);
    addDemoUsdt(max > 0 ? Math.min(needed, max) : needed, function () {
      fillConfirm();
    });
  });

  $(document).on("click", "#vxConfirmBtn", function () {
    pay();
  });

  $(document).on("click", "#vxOkContinue", function () {
    window.location.reload();
  });

  $(document).on("click", ".vx-activate-btn", function () {
    var slot = parseInt($(this).data("slot"), 10);
    var amount = Number($(this).data("amount"));
    if (!slot || !amount) return;
    openConfirm(slot, amount);
  });

  // A payment sent earlier (tab closed / network error before confirmation)
  // is verified automatically when the page opens again (on-chain mode only).
  $(function () {
    if (cfg.mode === "demo" || cfg.mode === "chain") return;
    var pending = readPending();
    if (pending && pending.hash && pending.slot) {
      inFlight = true;
      blockui();
      verify(pending.hash, pending.slot, 3);
    }
  });
})(jQuery);
