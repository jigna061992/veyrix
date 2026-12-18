@extends('admin.master')
@section('title', $title)

@section('extra')
@include('admin.veyrix.partials.styles')
@endsection

@php
    $money = fn ($v) => '$'.number_format((float) $v, 2);
    $short = fn ($a) => $a ? substr($a, 0, 8).'…'.substr($a, -6) : '—';
@endphp

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">
        @include('admin.veyrix.partials.flash')

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Blockchain (VeyrixCore)</h2>
                <p class="vx-subtitle">The contract takes every payment and pays every income itself. This page only reads it — there is no admin control over the contract.</p>
            </div>
            @if($enabled)
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary fw-bold" id="vxSyncBtn"><i class="ti ti-refresh"></i> Sync now</button>
                    <button type="button" class="btn btn-outline-info fw-bold" id="vxRunBtn" title="Anyone may call run(); it needs gas from your own wallet"><i class="ti ti-player-play"></i> Run contract queue (MetaMask)</button>
                </div>
            @endif
        </div>

        @unless($enabled)
            <div class="vx-card"><div class="vx-note"><i class="ti ti-info-circle"></i> Chain mode is off (VEYRIX_PAYMENT_MODE = {{ $mode }}). Set VEYRIX_PAYMENT_MODE=chain and deploy the contract to use this page.</div></div>
        @else
            @if($error)
                <div class="vx-card"><div class="vx-note" style="color:#FF8494"><i class="ti ti-alert-triangle"></i> {{ $error }}</div></div>
            @endif

            <div class="vx-stats">
                <div class="vx-stat"><span>Network</span><b>{{ $cfg['network'] }}</b><small>chain id {{ $cfg['chain_id'] }}</small></div>
                <div class="vx-stat"><span>Members on chain</span><b>{{ $stats['members'] ?? '—' }}</b><small>company = member #1</small></div>
                <div class="vx-stat"><span>Contract holds</span><b>{{ $stats ? $money($stats['contract_balance']) : '—' }}</b><small>rebirth funds + open pools + queue</small></div>
                <div class="vx-stat"><span>Company wallet</span><b>{{ $stats ? $money($stats['company_balance']) : '—' }}</b><small>Mock USDT now</small></div>
            </div>

            <div class="vx-grid-2">
                <div class="vx-card">
                    <h3 class="vx-section-title mb-2">Contract</h3>
                    <div class="vx-kv"><span>VeyrixCore</span><b>{{ $cfg['core_address'] }}</b></div>
                    <div class="vx-kv"><span>Mock USDT</span><b>{{ $cfg['usdt_address'] }}</b></div>
                    <div class="vx-kv"><span>Company</span><b>{{ $cfg['company_address'] }}</b></div>
                    <div class="vx-kv"><span>RPC</span><b>{{ $cfg['rpc_url'] }}</b></div>
                    <div class="vx-kv"><span>Rebirth funds held</span><b>{{ $stats ? $money($stats['rebirth_funds']) : '—' }}</b></div>
                    <div class="vx-kv"><span>Pools of open days/weeks</span><b>{{ $stats ? $money($stats['reserved_open']) : '—' }}</b></div>
                    <div class="vx-kv"><span>Queued pool payouts</span><b>{{ $stats ? $money($stats['queued']).' ('.$stats['pending_jobs'].' jobs, '.$stats['pending_rebirths'].' rebirths)' : '—' }}</b></div>
                    <div class="vx-kv"><span>Failed transfers waiting</span><b>{{ $stats ? $money($stats['total_unpaid']) : '—' }}</b></div>
                </div>
                <div class="vx-card">
                    <h3 class="vx-section-title mb-2">Laravel sync</h3>
                    <div class="vx-kv"><span>Chain block now</span><b>{{ $stats['block'] ?? '—' }}</b></div>
                    <div class="vx-kv"><span>Read up to block</span><b>{{ $lastBlock ?? '—' }}</b></div>
                    <div class="vx-kv"><span>Last sync</span><b>{{ $lastSyncAt ?? 'never' }}</b></div>
                    @foreach($eventCounts as $ev => $n)
                        <div class="vx-kv"><span>{{ $ev }}</span><b>{{ number_format($n) }}</b></div>
                    @endforeach
                    <p class="vx-section-sub mt-2">The scheduler syncs every minute (php artisan schedule:run). Member pages also sync right after each wallet transaction.</p>
                </div>
            </div>

            @if(!empty($unpaid))
                <div class="vx-card">
                    <h3 class="vx-section-title mb-2">Failed transfers (unpaid)</h3>
                    <div class="vx-table-wrap">
                        <table class="vx-table">
                            <thead><tr><th>Member</th><th>Wallet</th><th>Amount</th><th></th></tr></thead>
                            <tbody>
                                @foreach($unpaid as $u)
                                    <tr>
                                        <td>{{ $u->user ? 'ID '.$u->user->system_id : '—' }}</td>
                                        <td>{{ $u->wallet }}</td>
                                        <td>{{ $money($u->amount) }}</td>
                                        <td><button type="button" class="btn btn-sm btn-outline-info vx-pay-unpaid" data-wallet="{{ $u->wallet }}">Retry payUnpaid()</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <div class="vx-card">
                <h3 class="vx-section-title mb-2">Latest events</h3>
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead><tr><th>Block</th><th>Time</th><th>Event</th><th>Data</th><th>Tx</th></tr></thead>
                        <tbody>
                            @forelse($recent as $e)
                                <tr>
                                    <td>{{ $e->block_number }}</td>
                                    <td style="white-space:nowrap">{{ $e->block_time }}</td>
                                    <td>{{ $e->event }}</td>
                                    <td style="font-size:.75rem;color:#9bb5d9;max-width:420px;word-break:break-all">{{ $e->data }}</td>
                                    <td>{{ $short($e->tx_hash) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5">No events read yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endunless
    </div>
</div>
@endsection

@section('jscontent')
@if($enabled)
<script>
    var token = $("#token").val();
    window.veyrixChain = @json($chainJs);
    function vxBusy(on) { if (on) { $.blockUI({ message: 'Please wait…' }); } else { $.unblockUI(); } }
    function vxMsg(ok, text) { if (window.cuteAlert) { cuteAlert({ type: ok ? 'success' : 'error', title: ok ? 'Done' : 'Error', message: text, buttonText: 'OK' }); } else { alert(text); } }
</script>
<script src="{{ URL::to('/') }}/assets/common/js/veyrix-chain.0.1.js?v=1"></script>
<script>
    $('#vxSyncBtn').on('click', async function () {
        vxBusy(true);
        var res = await VeyrixChain.sync();
        vxBusy(false);
        if (res.success) { vxMsg(true, res.events + ' new event(s) read (block ' + res.block + ').'); setTimeout(function () { location.reload(); }, 1200); }
        else { vxMsg(false, res.error || 'Sync failed.'); }
    });
    $('#vxRunBtn').on('click', async function () {
        vxBusy(true);
        try {
            var from = await VeyrixChain.connect();
            await VeyrixChain.run(from, 40);
            await VeyrixChain.sync();
            vxBusy(false);
            vxMsg(true, 'run(40) done: finished days/weeks closed and queued payouts paid.');
            setTimeout(function () { location.reload(); }, 1500);
        } catch (err) { vxBusy(false); vxMsg(false, VeyrixChain.errorText(err)); }
    });
    $(document).on('click', '.vx-pay-unpaid', async function () {
        var who = $(this).data('wallet');
        vxBusy(true);
        try {
            var from = await VeyrixChain.connect();
            await VeyrixChain.payUnpaid(from, who);
            await VeyrixChain.sync();
            vxBusy(false);
            vxMsg(true, 'Retried the payment to ' + who + '.');
            setTimeout(function () { location.reload(); }, 1500);
        } catch (err) { vxBusy(false); vxMsg(false, VeyrixChain.errorText(err)); }
    });
</script>
@endif
@endsection
