/**
 * Veyrix income pages — One Stroke purchase, demo faucet, withdrawal.
 * Needs (from master layout): jQuery, common.0.9.js (token, blockui/unblockui,
 * successalert, erroralert). Config: window.veyrixIncome.
 */
(function ($) {
  "use strict";

  var cfg = window.veyrixIncome || {};
  var busy = false;

  function money(n) {
    return Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function post(url, data, onOk) {
    if (busy) return;
    busy = true;
    blockui();
    $.ajax({
      type: "POST",
      url: url,
      data: $.extend({ _token: token }, data || {}),
      dataType: "json",
      success: function (res) {
        busy = false;
        unblockui();
        if (res && res.success) {
          onOk(res);
        } else {
          erroralert((res && res.error) || "Request failed.");
        }
      },
      error: function () {
        busy = false;
        unblockui();
        erroralert("Network error. Please try again.");
      },
    });
  }

  function reloadSoon(message) {
    successalert(message || "Done.");
    setTimeout(function () { window.location.reload(); }, 2200);
  }

  // Chain mode: run a wallet action, then let the server read it in.
  async function chainAction(action, after) {
    if (busy) return;
    busy = true;
    blockui();
    try {
      var from = await VeyrixChain.connect(cfg.memberWallet);
      await action(from);
    } catch (err) {
      busy = false;
      unblockui();
      erroralert(VeyrixChain.errorText(err));
      return;
    }
    busy = false;
    unblockui();
    after();
  }

  // Demo USDT top-up (exact amount from the button)
  $(document).on("click", "[data-vx-faucet]", function () {
    var amount = Number($(this).data("vx-faucet"));
    if (!amount || amount <= 0) return;
    if (cfg.chain) {
      chainAction(function (from) { return VeyrixChain.faucet(from, amount); },
        function () { reloadSoon(money(amount) + " Mock USDT added to your wallet."); });
      return;
    }
    post(cfg.faucetUrl, { amount: amount }, function (res) { reloadSoon(res.message); });
  });

  // One Stroke: Slots 1–7 in one payment
  $(document).on("click", "#vxOneStrokeBtn", function () {
    var total = Number($(this).data("total"));
    if (cfg.chain) {
      if (!window.confirm("Activate Slots 1–7 together for " + money(total) + " Mock USDT from your wallet (MetaMask)?")) return;
      chainAction(function (from) { return VeyrixChain.buyOneStroke(from); },
        function () { post(cfg.oneStrokeUrl, {}, function (res) { reloadSoon(res.message); }); });
      return;
    }
    if (!window.confirm("Activate Slots 1–7 together for " + money(total) + " USDT (Mock) from your demo wallet?")) return;
    post(cfg.oneStrokeUrl, {}, function (res) { reloadSoon(res.message); });
  });

  // Withdrawal preview + submit
  function preview() {
    var $in = $("#vxWdAmount");
    if (!$in.length) return;
    var amount = Number($in.val()) || 0;
    var fee = Math.round(amount * Number(cfg.feePercent || 0)) / 100;
    $("[data-vx-wd='amount']").text(money(amount));
    $("[data-vx-wd='fee']").text(money(fee));
    $("[data-vx-wd='net']").text(money(Math.max(0, amount - fee)));
    var bad = amount < Number(cfg.minAmount || 0) || amount > Number(cfg.balance || 0);
    $("#vxWdBtn").prop("disabled", bad || amount <= 0);
  }
  $(document).on("input", "#vxWdAmount", preview);
  $(document).on("click", "#vxWdMax", function () {
    $("#vxWdAmount").val(Math.floor(Number(cfg.balance || 0) * 100) / 100);
    preview();
  });
  $(document).on("click", "#vxWdBtn", function () {
    var amount = Number($("#vxWdAmount").val());
    if (!amount) return;
    var fee = Math.round(amount * Number(cfg.feePercent || 0)) / 100;
    if (!window.confirm("Withdraw $" + money(amount) + "? Fee $" + money(fee) + " — you receive $" + money(amount - fee) + ".")) return;
    post(cfg.withdrawUrl, { amount: amount }, function (res) { reloadSoon(res.message); });
  });
  $(preview);
})(jQuery);
