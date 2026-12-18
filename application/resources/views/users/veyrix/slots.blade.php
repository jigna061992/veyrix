@extends('users.master')

@php
    $fmtPct = fn ($p) => rtrim(rtrim(number_format($p, 2), '0'), '.');
    $nextSlot = (int) $progress['next_slot'];
    $nextAmount = (float) $progress['next_slot_amount'];
    $hasSlot = (int) $progress['current_slot'] > 0;
    $chainMode = $chainMode ?? false; // VeyrixCore contract + Mock USDT in the member's own wallet
    $walletMode = $demoMode || $chainMode; // a Mock USDT balance to check before paying
    $hasFunds = $nextSlot > 0 && $mockBalance >= $nextAmount;
    // Which step of "how to activate" the member is on (1..4)
    if ($nextSlot === 0) {
        $step = 4;
    } elseif ($walletMode && !$hasFunds) {
        $step = 1;
    } else {
        $step = 2;
    }
@endphp

@section('extra')
@include('users.veyrix.partials.styles')
<style>
    /* ---- summary stats ---- */
    .vx-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .8rem; margin-bottom: 1rem; }
    @media (max-width: 991.98px) { .vx-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem; } }
    .vx-stat { padding: .95rem 1rem; border-radius: 16px; border: 1px solid rgba(56, 189, 248, .25); background: linear-gradient(150deg, #0b2865, #061747 70%); }
    .vx-stat span { display: block; color: #9bb5d9; font-size: .74rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; }
    .vx-stat b { display: block; color: #fff; font-size: 1.55rem; font-weight: 800; line-height: 1.2; margin-top: .2rem; }
    .vx-stat small { color: #7dd3fc; font-size: .74rem; }

    /* ---- how to activate stepper ---- */
    .vx-steps { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .7rem; counter-reset: vxstep; }
    @media (max-width: 991.98px) { .vx-steps { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .vx-step { position: relative; padding: .85rem .9rem .85rem 3.1rem; border-radius: 14px; border: 1px solid rgba(56, 189, 248, .18); background: rgba(8, 21, 47, .55); }
    .vx-step::before { counter-increment: vxstep; content: counter(vxstep); position: absolute; left: .8rem; top: .85rem; width: 1.8rem; height: 1.8rem; border-radius: 50%; display: grid; place-items: center; font-weight: 800; font-size: .85rem; background: rgba(130, 152, 181, .18); color: #8298B5; }
    .vx-step b { display: block; color: #DCE8F7; font-size: .9rem; }
    .vx-step small { color: #8298B5; font-size: .74rem; line-height: 1.35; display: block; margin-top: .15rem; }
    .vx-step.is-done { border-color: rgba(0, 217, 154, .35); }
    .vx-step.is-done::before { content: "✓"; background: rgba(0, 217, 154, .18); color: #00D99A; }
    .vx-step.is-current { border-color: rgba(0, 217, 255, .7); background: rgba(8, 123, 255, .14); box-shadow: 0 0 22px rgba(0, 217, 255, .15); }
    .vx-step.is-current::before { background: linear-gradient(135deg, #087BFF, #00D9FF); color: #fff; }

    /* ---- demo wallet ---- */
    .vx-demo { border-color: rgba(255, 181, 71, .45); }
    .vx-demo-flag { display: inline-flex; align-items: center; gap: .4rem; padding: .35rem .75rem; margin-bottom: .9rem; border-radius: 999px; background: rgba(255, 181, 71, .14); border: 1px solid rgba(255, 181, 71, .4); color: #FFB547; font-size: .74rem; font-weight: 800; }
    .vx-demo-row { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; }
    .vx-demo-label { color: #9bb5d9; font-size: .76rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; }
    .vx-demo-balance { color: #fff; font-size: 2rem; font-weight: 800; line-height: 1.15; }
    .vx-demo-balance small { color: #9bdfff; font-size: .85rem; font-weight: 700; }
    .vx-faucet { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem; max-width: 460px; }
    .vx-faucet input { width: 130px; padding: .45rem .6rem; border-radius: 10px; background: #08152F !important; color: #DCE8F7 !important; border: 1px solid rgba(56, 189, 248, .35) !important; }
    .vx-faucet small { color: #8298B5; font-size: .7rem; width: 100%; }
    .vx-chip-btn { padding: .3rem .65rem; border-radius: 999px; font-size: .74rem; font-weight: 800; cursor: pointer; background: rgba(8, 123, 255, .16); color: #7dd3fc; border: 1px solid rgba(56, 189, 248, .4); }
    .vx-chip-btn:hover { background: rgba(0, 217, 255, .22); color: #fff; }

    /* ---- slot cards ---- */
    .vx-slot-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .8rem; }
    @media (max-width: 1199.98px) { .vx-slot-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 767.98px) { .vx-slot-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem; } }
    .vx-slot { position: relative; display: flex; flex-direction: column; gap: .55rem; min-height: 100%; padding: 1rem; border-radius: 16px; border: 1px solid rgba(56, 189, 248, .25); background: linear-gradient(150deg, #0b2865, #061747 70%); transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease; }
    .vx-slot:hover { transform: translateY(-3px); border-color: rgba(0, 217, 255, .6); box-shadow: 0 10px 24px rgba(0, 0, 0, .35); }
    .vx-slot-top { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
    .vx-slot-no { color: #9bdfff; font-size: .78rem; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
    .vx-slot-amount { color: #fff; font-size: 1.7rem; font-weight: 800; line-height: 1.1; }
    .vx-state { font-size: .66rem; font-weight: 800; padding: .2rem .5rem; border-radius: 999px; text-transform: uppercase; letter-spacing: .04em; }
    .vx-state-purchased { background: rgba(0, 217, 154, .15); color: #00D99A; border: 1px solid rgba(0, 217, 154, .4); }
    .vx-state-ready { background: rgba(0, 217, 255, .15); color: #00D9FF; border: 1px solid rgba(0, 217, 255, .5); }
    .vx-state-locked { background: rgba(130, 152, 181, .12); color: #8298B5; border: 1px solid rgba(130, 152, 181, .3); }
    .vx-slot.is-ready { border-color: rgba(0, 217, 255, .7); box-shadow: 0 0 0 1px rgba(0, 217, 255, .25), 0 0 26px rgba(0, 217, 255, .18); animation: vxPulse 2.4s ease-in-out infinite; }
    @keyframes vxPulse { 50% { box-shadow: 0 0 0 1px rgba(0, 217, 255, .45), 0 0 34px rgba(0, 217, 255, .3); } }
    .vx-slot.is-locked { opacity: .6; }
    .vx-slot-meta { display: grid; grid-template-columns: 1fr 1fr; gap: .35rem; font-size: .74rem; color: #9bb5d9; }
    .vx-slot-meta b { display: block; color: #fff; font-size: .95rem; }
    .vx-progress { height: 6px; border-radius: 99px; background: rgba(255, 255, 255, .08); overflow: hidden; }
    .vx-progress > span { display: block; height: 100%; background: linear-gradient(90deg, #087BFF, #00D9FF); }
    .vx-slot .btn { margin-top: auto; width: 100%; font-weight: 800; border-radius: 10px; }
    .vx-btn-tree { background: rgba(8, 123, 255, .18) !important; color: #7dd3fc !important; border: 1px solid rgba(56, 189, 248, .4) !important; }
    .vx-slot-lock { margin-top: auto; text-align: center; color: #8298B5; font-size: .8rem; }
    .vx-slot-need { color: #FFB547; font-size: .72rem; font-weight: 700; text-align: center; }

    /* ---- modals ---- */
    .vx-modal .modal-content { background: linear-gradient(160deg, #0b2865, #061747 75%); border: 1px solid rgba(56, 189, 248, .4); border-radius: 18px; color: #DCE8F7; box-shadow: 0 24px 60px rgba(0, 0, 0, .55); }
    .vx-modal .modal-header, .vx-modal .modal-footer { border-color: rgba(56, 189, 248, .18); }
    .vx-modal .modal-title { color: #fff; font-weight: 800; }
    .vx-modal .btn-close { filter: invert(1) grayscale(1); }
    .vx-pay-big { text-align: center; padding: .4rem 0 1rem; }
    .vx-pay-big span { display: block; color: #9bb5d9; font-size: .78rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; }
    .vx-pay-big b { display: block; color: #fff; font-size: 2.4rem; font-weight: 800; line-height: 1.15; }
    .vx-kv { display: flex; justify-content: space-between; gap: 1rem; padding: .5rem 0; border-bottom: 1px dashed rgba(56, 189, 248, .18); font-size: .88rem; }
    .vx-kv:last-child { border-bottom: 0; }
    .vx-kv span { color: #9bb5d9; }
    .vx-kv b { color: #fff; text-align: right; }
    .vx-split { margin-top: .9rem; padding: .8rem .9rem; border-radius: 12px; background: rgba(8, 21, 47, .6); border: 1px solid rgba(56, 189, 248, .18); }
    .vx-split h6 { color: #9bdfff; font-size: .76rem; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; margin: 0 0 .35rem; }
    .vx-split .vx-kv { font-size: .8rem; padding: .32rem 0; }
    .vx-warn { display: none; margin-top: .9rem; padding: .75rem .9rem; border-radius: 12px; background: rgba(255, 132, 148, .1); border: 1px solid rgba(255, 132, 148, .45); color: #FFB3BD; font-size: .85rem; }
    .vx-warn.show { display: block; }
    .vx-success-icon { width: 74px; height: 74px; margin: .3rem auto 1rem; border-radius: 50%; display: grid; place-items: center; font-size: 2.2rem; color: #00D99A; background: rgba(0, 217, 154, .14); border: 2px solid rgba(0, 217, 154, .5); }
    .vx-modal .modal-footer .btn { font-weight: 800; border-radius: 10px; }

    @media (max-width: 575.98px) {
        .vx-demo-balance { font-size: 1.6rem; }
        .vx-slot { padding: .8rem; }
        .vx-slot-amount { font-size: 1.4rem; }
        .vx-stat b { font-size: 1.3rem; }
        .vx-steps { grid-template-columns: 1fr; }
    }
</style>
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Activate Slot</h2>
                <p class="vx-subtitle">Slots open one by one — activate the next slot to unlock the one after it.</p>
            </div>
            <span class="vx-chip"><i class="ti ti-layout-grid"></i> Current Slot: {{ $hasSlot ? $progress['current_slot'] : 'None' }}</span>
        </div>

        {{-- Summary --}}
        <div class="vx-stats">
            <div class="vx-stat"><span>Active Slots</span><b>{{ $activeSlots }} / {{ count($progress['slots']) }}</b><small>Current: {{ $hasSlot ? 'Slot '.$progress['current_slot'] : '—' }}</small></div>
            <div class="vx-stat"><span>Next Slot</span><b>{{ $nextSlot > 0 ? '$'.number_format($nextAmount, 0) : 'All done' }}</b><small>{{ $nextSlot > 0 ? 'Slot '.$nextSlot : 'Every slot active' }}</small></div>
            <div class="vx-stat"><span>Total Invested</span><b>${{ number_format($investedTotal, 2) }}</b><small>{{ $purchases->count() }} purchase(s)</small></div>
            <div class="vx-stat"><span>Slot Income</span><b>${{ number_format($income['total_cash'], 2) }}</b><small>Direct ${{ number_format($income['direct'], 2) }} · Level ${{ number_format($income['level'], 2) }}</small></div>
        </div>

        {{-- How to activate --}}
        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-route"></i></span>
                <div>
                    <h3 class="vx-section-title">How to activate a slot</h3>
                    <p class="vx-section-sub">Follow the 4 steps — the highlighted step is where you are now.</p>
                </div>
            </div>
            <div class="vx-steps">
                <div class="vx-step {{ $step > 1 ? 'is-done' : ($step === 1 ? 'is-current' : '') }}">
                    <b>{{ $chainMode ? 'Get Mock USDT' : ($demoMode ? 'Get Demo USDT' : 'Keep USDT ready') }}</b>
                    <small>{{ $chainMode ? 'Get test Mock USDT into your wallet from the faucet (test token, no real money).' : ($demoMode ? 'Add Mock USDT to your demo wallet (free, no real money).' : 'Hold enough USDT (BEP20) in your registered wallet.') }}</small>
                </div>
                <div class="vx-step {{ $step > 2 ? 'is-done' : ($step === 2 ? 'is-current' : '') }}">
                    <b>Click “Activate”</b>
                    <small>Only the glowing “Next” slot can be activated{{ $nextSlot > 0 ? ' — now Slot '.$nextSlot.' ($'.number_format($nextAmount, 0).')' : '' }}.</small>
                </div>
                <div class="vx-step {{ $step > 3 ? 'is-done' : ($step === 3 ? 'is-current' : '') }}">
                    <b>Confirm &amp; pay</b>
                    <small>Check the price and the commission split, then confirm the payment.</small>
                </div>
                <div class="vx-step {{ $hasSlot ? 'is-done' : '' }} {{ $step === 4 ? 'is-current' : '' }}">
                    <b>Tree &amp; income</b>
                    <small>You get the first empty place in your sponsor's shared tree; your sponsor is paid instantly. Track it in Slot Tree.</small>
                </div>
            </div>
        </div>

        @if($walletMode)
        <div class="vx-card vx-demo" id="vxDemoWallet">
            @if($chainMode)
                <div class="vx-demo-flag"><i class="ti ti-link"></i> ON-CHAIN DEMO — the Veyrix contract pays everyone directly. Mock USDT test token only, no real money.</div>
            @else
                <div class="vx-demo-flag"><i class="ti ti-flask"></i> DEMO MODE — Mock USDT only. No blockchain, no real money.</div>
            @endif
            <div class="vx-demo-row">
                <div>
                    <span class="vx-demo-label">{{ $chainMode ? 'My Wallet (Mock USDT)' : 'My Demo Wallet' }}</span>
                    <div class="vx-demo-balance"><span id="vxMockBalance">{{ number_format($mockBalance, 2) }}</span> <small>USDT (Mock)</small></div>
                    @if($nextSlot > 0)
                        <small style="color:{{ $hasFunds ? '#00D99A' : '#FFB547' }};font-weight:700">
                            {{ $hasFunds ? 'Enough for Slot '.$nextSlot.' ✓' : 'Need '.number_format($nextAmount - $mockBalance, 2).' more for Slot '.$nextSlot }}
                        </small>
                    @endif
                </div>
                <div class="vx-faucet">
                    <input type="number" id="vxFaucetAmount" min="1" max="{{ (int) $faucetMax }}" step="1" value="{{ (int) $faucetDefault }}" aria-label="Demo USDT amount">
                    <button type="button" class="btn btn-primary btn-sm" id="vxFaucetBtn"><i class="ti ti-droplet"></i> {{ $chainMode ? 'Get Mock USDT' : 'Get Demo USDT' }}</button>
                    <div class="d-flex flex-wrap gap-1 w-100">
                        @foreach([100, 1000, 5000, 10000] as $q)
                            @if($q <= $faucetMax)
                                <button type="button" class="vx-chip-btn vx-quick-amt" data-amount="{{ $q }}">{{ number_format($q) }}</button>
                            @endif
                        @endforeach
                    </div>
                    <small>Max {{ number_format($faucetMax, 0) }} per click</small>
                </div>
            </div>
            @if($mockLedger->isNotEmpty())
                <div class="vx-table-wrap mt-3">
                    <table class="vx-table" style="min-width:560px">
                        <thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Balance</th><th>Details</th></tr></thead>
                        <tbody>
                            @foreach($mockLedger as $m)
                                <tr>
                                    <td style="white-space:nowrap">{{ optional($m->created_at)->format('d M Y, h:i A') }}</td>
                                    <td>{{ $m->reason === 'faucet' ? 'Faucet' : ($m->reason === 'slot_purchase' ? 'Slot purchase' : ucfirst(str_replace('_', ' ', $m->reason))) }}</td>
                                    <td style="font-weight:800;color:{{ $m->direction === 'credit' ? '#00D99A' : '#FF8494' }}">{{ $m->direction === 'credit' ? '+' : '−' }}{{ number_format($m->amount, 2) }}</td>
                                    <td>{{ number_format($m->balance_after, 2) }}</td>
                                    <td style="color:#9bb5d9">{{ $m->description }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @endif

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-percentage"></i></span>
                <div>
                    <h3 class="vx-section-title">Commission on every slot &amp; every rebirth</h3>
                    <p class="vx-section-sub">One shared tree per slot, filled top to bottom, left to right, whoever the sponsor is (2 under each, 30 places in the 4 levels below you). Every purchase pays 77.5%: Direct 40% to the sponsor + Levels 1–4 to the 4 IDs above the place. When your direct is placed below you, you get Direct 40% + the % of that level; any other member below you pays you the level % only. When your 30 places are filled, the last 5 Level-4 places pay for your rebirth ID, which starts a new empty tree for you.</p>
                </div>
            </div>
            <div class="vx-rules">
                <div class="vx-rule"><b>{{ $fmtPct($directPercent) }}%</b><span>Direct</span></div>
                @foreach($levelPercents as $lvl => $pct)
                    <div class="vx-rule"><b>{{ $fmtPct($pct) }}%</b><span>Level {{ $lvl }}</span></div>
                @endforeach
                <div class="vx-rule"><b>∞</b><span>Rebirth</span></div>
            </div>
        </div>

        <div class="vx-slot-grid mb-3" id="vxSlots">
            @foreach($progress['slots'] as $slot)
                <div class="vx-slot is-{{ $slot->state }}">
                    <div class="vx-slot-top">
                        <span class="vx-slot-no">Slot {{ $slot->slot_number }}</span>
                        <span class="vx-state vx-state-{{ $slot->state }}">{{ $slot->state === 'purchased' ? 'Active' : ($slot->state === 'ready' ? 'Next' : 'Locked') }}</span>
                    </div>
                    <div class="vx-slot-amount">${{ number_format($slot->amount, 0) }}</div>

                    @if($slot->state === 'purchased')
                        <div class="vx-slot-meta">
                            <div>Tree<b>{{ $slot->filled }} / 30</b></div>
                            <div>Rebirths<b>{{ $slot->rebirths }}</b></div>
                        </div>
                        <div class="vx-progress"><span style="width: {{ min(100, round($slot->filled / 30 * 100)) }}%"></span></div>
                        <a href="{{ URL::to('/') }}/slot-tree?slot={{ $slot->slot_number }}" class="btn btn-sm vx-btn-tree"><i class="ti ti-binary-tree"></i> View Tree</a>
                    @elseif($slot->state === 'ready')
                        <div class="vx-slot-meta"><div>Pay<b>{{ number_format($slot->amount, 2) }} USDT</b></div><div>{{ $walletMode ? 'From' : 'Network' }}<b>{{ $chainMode ? 'Your wallet' : ($demoMode ? 'Demo wallet' : 'BEP20') }}</b></div></div>
                        @if($walletMode && !$hasFunds)
                            <div class="vx-slot-need"><i class="ti ti-alert-triangle"></i> Need {{ number_format($slot->amount - $mockBalance, 2) }} more USDT</div>
                        @endif
                        <button type="button" class="btn btn-primary btn-sm vx-activate-btn" data-slot="{{ $slot->slot_number }}" data-amount="{{ $slot->amount }}">
                            <i class="ti ti-bolt"></i> Activate Slot {{ $slot->slot_number }}
                        </button>
                    @else
                        <div class="vx-slot-lock"><i class="ti ti-lock"></i> Activate Slot {{ $slot->slot_number - 1 }} first</div>
                    @endif
                </div>
            @endforeach

            <div class="vx-slot is-locked">
                <div class="vx-slot-top">
                    <span class="vx-slot-no">Slot {{ $progress['open_end_slot'] }}</span>
                    <span class="vx-state vx-state-locked">Soon</span>
                </div>
                <div class="vx-slot-amount">Open-End</div>
                <div class="vx-slot-lock"><i class="ti ti-clock"></i> Coming in future</div>
            </div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-receipt"></i></span>
                <div>
                    <h3 class="vx-section-title">My Slot Purchases</h3>
                    <p class="vx-section-sub">Every slot you activated{{ $demoMode ? ' (demo purchases are marked)' : ', with its blockchain transaction' }}.</p>
                </div>
            </div>
            @if($purchases->isEmpty())
                <div class="vx-empty"><i class="ti ti-wallet"></i>No slot activated yet.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead><tr><th>#</th><th>Slot</th><th>Amount</th><th>Transaction</th><th>Date</th></tr></thead>
                        <tbody>
                            @foreach($purchases as $i => $p)
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>Slot {{ $p->slot_number }}</td>
                                    <td>${{ number_format($p->amount, 2) }}</td>
                                    <td>
                                        @if($p->payment_mode === 'chain')
                                            <span class="vx-badge vx-badge-direct">Chain</span>
                                            @if($explorerTxUrl)
                                                <a class="vx-link" href="{{ $explorerTxUrl.explode('#', $p->tx_hash)[0] }}" target="_blank" rel="noopener">{{ substr($p->tx_hash, 0, 10) }}…{{ substr(explode('#', $p->tx_hash)[0], -6) }} <i class="ti ti-external-link"></i></a>
                                            @else
                                                <span style="color:#9bb5d9">{{ substr($p->tx_hash, 0, 10) }}…{{ substr(explode('#', $p->tx_hash)[0], -6) }}</span>
                                            @endif
                                        @elseif($p->payment_mode === 'onchain')
                                            <a class="vx-link" href="{{ $explorerTxUrl.$p->tx_hash }}" target="_blank" rel="noopener">{{ substr($p->tx_hash, 0, 10) }}…{{ substr($p->tx_hash, -6) }} <i class="ti ti-external-link"></i></a>
                                        @else
                                            <span class="vx-badge vx-badge-company">Demo</span> <span style="color:#9bb5d9">{{ substr($p->tx_hash, 0, 10) }}…{{ substr($p->tx_hash, -6) }}</span>
                                        @endif
                                    </td>
                                    <td>{{ optional($p->created_at)->format('d M Y, h:i A') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    </div>
</div>

{{-- Step 3: confirm & pay --}}
<div class="modal fade vx-modal" id="vxConfirmModal" tabindex="-1" aria-labelledby="vxConfirmTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vxConfirmTitle"><i class="ti ti-bolt"></i> Activate Slot <span data-vx="slot"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="vx-pay-big"><span>You pay</span><b>$<span data-vx="amount"></span></b></div>
                <div class="vx-kv"><span>Pay from</span><b>{{ $chainMode ? 'Your wallet (MetaMask) · Mock USDT' : ($demoMode ? 'Demo wallet (Mock USDT)' : 'Your wallet · USDT BEP20') }}</b></div>
                @if($walletMode)
                    <div class="vx-kv"><span>Balance now</span><b><span data-vx="balance"></span> USDT</b></div>
                    <div class="vx-kv"><span>Balance after</span><b><span data-vx="after"></span> USDT</b></div>
                @endif
                <div class="vx-kv"><span>Your sponsor</span><b>{{ $sponsorLabel }}</b></div>

                <div class="vx-split">
                    <h6>Where your <span data-vx="amount2"></span> USDT goes</h6>
                    <div class="vx-kv"><span>Direct {{ $fmtPct($directPercent) }}% → sponsor</span><b>$<span data-vx="direct"></span></b></div>
                    @foreach($levelPercents as $lvl => $pct)
                        <div class="vx-kv vx-level-row-{{ $lvl }}"><span>Level {{ $lvl }} {{ $fmtPct($pct) }}% → <span data-vx="receiver{{ $lvl }}"></span></span><b>$<span data-vx="level{{ $lvl }}"></span></b></div>
                    @endforeach
                    <div class="vx-kv"><span>Rest → company / rebirth fund</span><b>$<span data-vx="rest"></span></b></div>
                </div>

                <div class="vx-warn" id="vxConfirmWarn">
                    <i class="ti ti-alert-triangle"></i> Not enough Mock USDT. You need <b><span data-vx="short"></span> USDT</b> more.
                    <div class="mt-2"><button type="button" class="btn btn-sm btn-warning fw-bold" id="vxTopUpBtn"><i class="ti ti-droplet"></i> Add <span data-vx="short2"></span> {{ $chainMode ? 'Mock' : 'Demo' }} USDT</button></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="vxConfirmBtn"><i class="ti ti-check"></i> Confirm &amp; Pay</button>
            </div>
        </div>
    </div>
</div>

{{-- Step 4: done --}}
<div class="modal fade vx-modal" id="vxSuccessModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content text-center">
            <div class="modal-body pt-4">
                <div class="vx-success-icon"><i class="ti ti-check"></i></div>
                <h4 class="text-white fw-bold mb-2">Slot <span data-vx="okslot"></span> Activated!</h4>
                <p class="mb-0" style="color:#9bb5d9" data-vx="okmsg"></p>
            </div>
            <div class="modal-footer justify-content-center flex-wrap gap-2">
                <a class="btn btn-primary" id="vxOkTree" href="#"><i class="ti ti-binary-tree"></i> View Slot Tree</a>
                <a class="btn btn-outline-info" href="{{ URL::to('/') }}/slot-income"><i class="ti ti-coin"></i> Slot Income</a>
                <button type="button" class="btn btn-outline-secondary" id="vxOkContinue">Continue</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('jscontent')
<script>
    window.veyrixSlot = {
        receiveWallet: @json($receiveWallet),
        usdtAddress: @json($usdtAddress),
        decimals: {{ (int) $usdtDecimals }},
        chainId: {{ (int) $chainId }},
        memberWallet: @json($memberWallet),
        mode: @json($chainMode ? 'chain' : ($demoMode ? 'demo' : 'onchain')),
        balance: {{ (float) $mockBalance }},
        faucetMax: {{ (float) $faucetMax }},
        directPercent: {{ (float) $directPercent }},
        levelPercents: @json((object) $levelPercents),
        placement: @json($placement),
        treeUrl: @json(URL::to('/').'/slot-tree'),
        submitUrl: @json(URL::to('/').'/process-veyrix-slot-purchase'),
        faucetUrl: @json(URL::to('/').'/process-veyrix-mock-usdt-faucet')
    };
</script>
<script src="{{ URL::to('/') }}/assets/js/users/veyrix-slot.0.1.js?v=7"></script>
@endsection
