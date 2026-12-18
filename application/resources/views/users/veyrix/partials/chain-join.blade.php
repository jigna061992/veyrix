{{-- Chain mode: a member who is in Laravel but not yet on the VeyrixCore contract joins from their own wallet. --}}
@php
    $vxUser = Auth::user();
    $vxChainSvc = app(\App\Services\Veyrix\Chain\VeyrixChain::class);
    $vxSponsorWallet = $vxUser ? $vxChainSvc->sponsorWalletFor($vxUser) : '';
    $vxSponsorUser = $vxUser ? $vxChainSvc->userByWallet($vxSponsorWallet) : null;
    $vxSponsorReady = $vxChainSvc->isCompany($vxSponsorWallet) || ($vxSponsorUser && (int) $vxSponsorUser->chain_registered === 1);
@endphp
@if($vxUser && !(int) $vxUser->chain_registered)
<div id="vxJoinChain" class="card mb-3" style="display:none;border:1px solid #f0b429;">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h6 class="mb-1"><i class="ti ti-link"></i> Join the Veyrix contract</h6>
            <small class="text-muted">
                Your account is not on the blockchain yet. Join once from your wallet (only gas, no USDT) to activate slots.
                Sponsor: {{ $vxChainSvc->isCompany($vxSponsorWallet) ? 'Company' : obscureAddress($vxSponsorWallet) }}.
                @if(config('veyrix.chain.network') === 'localhost')
                    <br>Local test chain: your wallet needs test {{ config('veyrix.chain.native_symbol') }} for gas.
                @endif
            </small>
        </div>
        @if($vxSponsorReady)
            <button type="button" class="btn btn-warning" id="vxJoinBtn">Join on chain</button>
        @else
            <span class="badge bg-light-danger text-danger">Your sponsor must join on chain first</span>
        @endif
    </div>
</div>
<script>
    (function () {
        var box = document.getElementById('vxJoinChain');
        var target = document.querySelector('.pc-content');
        if (box && target) { target.insertBefore(box, target.firstChild); box.style.display = ''; }
        $(document).on('click', '#vxJoinBtn', async function () {
            blockui();
            try {
                var acc = await VeyrixChain.connect(@json($vxChainSvc->normalize($vxUser->username)));
                var me = await VeyrixChain.member(acc);
                if (me.id === 0) {
                    await VeyrixChain.register(acc, @json($vxSponsorWallet));
                }
                var res = await VeyrixChain.sync();
                unblockui();
                if (res.success) {
                    successalert('You joined the Veyrix contract.');
                    setTimeout(function () { window.location.reload(); }, 1500);
                } else {
                    erroralert(res.error || 'Joined on chain, but the panel could not refresh yet. Reload in a minute.');
                }
            } catch (err) {
                unblockui();
                erroralert(VeyrixChain.errorText(err));
            }
        });
    })();
</script>
@endif
