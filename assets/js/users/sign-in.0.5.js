// Wallet sign-in: connect -> sign a one-time message (free, no gas) -> server checks the signature.
var vxAccount = '';

// personal_sign wants the message as 0x-hex of its UTF-8 bytes (plain text fails in newer MetaMask)
function vxToHex(text) {
    var bytes = new TextEncoder().encode(text);
    var hex = '0x';
    for (var i = 0; i < bytes.length; i++) hex += bytes[i].toString(16).padStart(2, '0');
    return hex;
}

jQuery('.btn-connect').bind('click', async function (e) {
    e.preventDefault();
    if (!window.ethereum) {
        erroralert('No wallet found. Please install MetaMask.');
        return;
    }
    try {
        // let the person choose the account in MetaMask (not just the one already connected)
        try {
            await window.ethereum.request({ method: 'wallet_requestPermissions', params: [{ eth_accounts: {} }] });
        } catch (pe) {
            if (pe && pe.code === 4001) throw pe;
        }
        var list = await window.ethereum.request({ method: 'eth_requestAccounts' });
        vxAccount = String(list[0] || '').toLowerCase();
        is_connected = vxAccount !== '';
        $("#userwallet").val(vxAccount);
        $(".btn-connect").hide();
        $(".btn-submit").show();
    } catch (err) {
        erroralert(err && err.code === 4001 ? 'You rejected the wallet connection.' : 'Wallet connection failed.');
    }
});

jQuery('.btn-submit').bind('click', function (e) {
    e.preventDefault();
    if (!is_connected || !vxAccount) {
        erroralert('Please connect your wallet.');
        return;
    }
    processlogin();
});

function processlogin() {
    blockui();
    $.ajax({
        type: 'POST',
        url: BASEPATH + "/sign-in-message",
        data: { _token: token, wallet: vxAccount },
        dataType: 'json',
        success: async function (res) {
            if (!res.success) {
                unblockui();
                erroralert(res.error);
                return;
            }
            var signature;
            try {
                // the wallet's selected account must be the one shown in the box
                var now = await window.ethereum.request({ method: 'eth_requestAccounts' });
                if (String(now[0] || '').toLowerCase() !== vxAccount) {
                    vxAccount = String(now[0] || '').toLowerCase();
                    $("#userwallet").val(vxAccount);
                    unblockui();
                    erroralert('Your wallet account changed. Click Login again.');
                    return;
                }
                signature = await window.ethereum.request({ method: 'personal_sign', params: [vxToHex(res.message), vxAccount] });
            } catch (err) {
                unblockui();
                console.error('personal_sign failed', err);
                erroralert(err && err.code === 4001 ? 'You rejected the signature. Sign-in needs it.'
                    : 'Signing failed: ' + ((err && (err.message || err.code)) || 'unknown error'));
                return;
            }
            $.ajax({
                type: 'POST',
                url: BASEPATH + "/submit-sign-in",
                data: { _token: token, wallet: vxAccount, signature: signature },
                dataType: 'json',
                success: function (result) {
                    if (result.success) {
                        window.location.href = BASEPATH + '/dashboard';
                    } else {
                        unblockui();
                        erroralert(result.error);
                    }
                },
                error: function () { unblockui(); erroralert('Sign-in request failed.'); }
            });
        },
        error: function () { unblockui(); erroralert('Sign-in request failed.'); }
    });
}
