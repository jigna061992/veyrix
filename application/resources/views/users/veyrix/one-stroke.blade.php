@extends('users.master')

@php
    $total = (float) $bundle['total'];
    $cap = $record ? (float) $record->cap : $total * $capMultiplier;
    $earned = $record ? (float) $record->earned : 0;
    $short = max(0, $total - $mockBalance);
    $chainMode = $chainMode ?? false;
    $walletMode = $demoMode || $chainMode;
    $estimate = $activeMembers > 0 ? $todayPool / ($activeMembers + ($record ? 0 : 1)) : $todayPool;
    $fmtPct = fn ($p) => rtrim(rtrim(number_format($p, 2), '0'), '.');
@endphp

@section('extra')
@include('users.veyrix.partials.styles')
<style>
    .vx-os-slots { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: .5rem; margin-bottom: 1rem; }
    @media (max-width: 767.98px) { .vx-os-slots { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    .vx-os-slot { text-align: center; padding: .7rem .4rem; border-radius: 12px; background: rgba(8, 21, 47, .6); border: 1px solid rgba(56, 189, 248, .25); }
    .vx-os-slot span { display: block; color: #9bdfff; font-size: .7rem; font-weight: 800; text-transform: uppercase; }
    .vx-os-slot b { color: #fff; font-size: 1.1rem; }
    .vx-os-slot.is-on { border-color: rgba(0, 217, 154, .5); background: rgba(0, 217, 154, .1); }
    .vx-os-total { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; }
    .vx-os-total .big { color: #fff; font-size: 2rem; font-weight: 800; }
</style>
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">One Stroke Reward</h2>
                <p class="vx-subtitle">Activate Slots 1–7 together in one payment and share {{ $fmtPct($percent) }}% of the company's daily turnover — every day, until you earn {{ $fmtPct($capMultiplier) }}x.</p>
            </div>
            @if($record)
                <span class="vx-chip"><i class="ti ti-circle-check"></i> {{ $record->status === 'completed' ? 'Completed (2x reached)' : 'Qualified' }}</span>
            @else
                <span class="vx-chip"><i class="ti ti-lock"></i> Not qualified</span>
            @endif
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>One Stroke Amount</span><b>${{ number_format($record->amount ?? $total, 2) }}</b><small>Slots 1–7 together</small></div>
            <div class="vx-stat"><span>Earned</span><b>${{ number_format($earned, 2) }}</b><small>of ${{ number_format($cap, 2) }} ({{ $fmtPct($capMultiplier) }}x)</small></div>
            <div class="vx-stat"><span>Today's Pool</span><b>${{ number_format($todayPool, 2) }}</b><small>{{ $fmtPct($percent) }}% of ${{ number_format($todayTurnover, 2) }} so far</small></div>
            <div class="vx-stat"><span>Members Sharing</span><b>{{ $activeMembers }}</b><small>One Stroke members below 2x</small></div>
        </div>

        @if($record)
            <div class="vx-card">
                <div class="vx-section-head">
                    <span class="vx-section-icon"><i class="ti ti-chart-arrows"></i></span>
                    <div>
                        <h3 class="vx-section-title">Your 2x progress</h3>
                        <p class="vx-section-sub">Qualified on {{ optional($record->qualified_at)->format('d M Y, h:i A') }}</p>
                    </div>
                </div>
                <div class="d-flex justify-content-between mb-1" style="font-size:.85rem;color:#9bb5d9"><span>${{ number_format($earned, 2) }} earned</span><span>${{ number_format(max(0, $cap - $earned), 2) }} left</span></div>
                <div class="vx-bar vx-bar-gold" style="height:12px"><span style="width: {{ min(100, round($earned / max(1, $cap) * 100, 1)) }}%"></span></div>
                @if($record->status === 'active')
                    <p class="mt-2 mb-0" style="color:#9bb5d9;font-size:.82rem">If today's turnover stays as it is, your share at day close ≈ <b style="color:#fff">${{ number_format(min($estimate, max(0, $cap - $earned)), 2) }}</b>.</p>
                @endif
            </div>
        @else
            <div class="vx-card">
                <div class="vx-section-head">
                    <span class="vx-section-icon"><i class="ti ti-bolt"></i></span>
                    <div>
                        <h3 class="vx-section-title">Activate One Stroke</h3>
                        <p class="vx-section-sub">All 7 slots in one payment — each slot gets its tree place and pays commission as usual.</p>
                    </div>
                </div>
                <div class="vx-os-slots">
                    @foreach($bundle['slots'] as $s)
                        <div class="vx-os-slot {{ $s <= (int) $progress['current_slot'] ? 'is-on' : '' }}"><span>Slot {{ $s }}</span><b>${{ number_format($slotAmounts[$s] ?? 0, 0) }}</b></div>
                    @endforeach
                </div>
                <div class="vx-os-total">
                    <div>
                        <span style="color:#9bb5d9;font-size:.78rem;font-weight:700;text-transform:uppercase">Total</span>
                        <div class="big">${{ number_format($total, 2) }}</div>
                        @if($walletMode)
                            <small style="color:{{ $short > 0 ? '#FFB547' : '#00D99A' }};font-weight:700">{{ $chainMode ? 'Your wallet' : 'Demo wallet' }}: {{ number_format($mockBalance, 2) }} USDT {{ $short > 0 ? '— need '.number_format($short, 2).' more' : '✓' }}</small>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @if($canBuy)
                            @if($walletMode && $short > 0)
                                <button type="button" class="btn btn-warning fw-bold" data-vx-faucet="{{ min($faucetMax, ceil($short)) }}"><i class="ti ti-droplet"></i> Add {{ number_format(min($faucetMax, ceil($short)), 0) }} {{ $chainMode ? 'Mock' : 'Demo' }} USDT</button>
                            @endif
                            <button type="button" class="btn btn-primary fw-bold" id="vxOneStrokeBtn" data-total="{{ $total }}" @disabled($walletMode && $short > 0)><i class="ti ti-bolt"></i> Activate Slots 1–7</button>
                        @endif
                    </div>
                </div>
                @unless($canBuy)
                    <div class="vx-note mt-3"><i class="ti ti-alert-triangle"></i> One Stroke means all 7 slots in one go, so it is only for members who have not activated any slot yet. You already have Slot {{ $progress['current_slot'] }} — keep activating slots one by one from <a class="vx-link" href="{{ URL::to('/') }}/buy-robo">Activate Slot</a>.</div>
                @endunless
            </div>
        @endif

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-info-circle"></i></span>
                <div><h3 class="vx-section-title">Rules</h3></div>
            </div>
            <ul class="vx-info">
                <li><i class="ti ti-point-filled"></i><span>Condition: Slots 1 to 7 activated together (${{ number_format($total, 0) }}).</span></li>
                <li><i class="ti ti-point-filled"></i><span>Every day, {{ $fmtPct($percent) }}% of that day's total turnover (all slot IDs, paid + rebirth) is shared equally by all qualified members.</span></li>
                <li><i class="ti ti-point-filled"></i><span>You keep receiving until your total reaches {{ $fmtPct($capMultiplier) }}x of your One Stroke amount (${{ number_format($total * $capMultiplier, 0) }}).</span></li>
                <li><i class="ti ti-point-filled"></i><span>Paid to your income wallet after each day closes.</span></li>
            </ul>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-history"></i></span>
                <div><h3 class="vx-section-title">Daily payouts</h3></div>
            </div>
            @if($history->isEmpty())
                <div class="vx-empty"><i class="ti ti-calendar"></i>No One Stroke payout yet.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead><tr><th>Day</th><th>Turnover</th><th>Pool</th><th>Members</th><th>You got</th></tr></thead>
                        <tbody>
                            @foreach($history as $h)
                                <tr>
                                    <td>{{ optional($h->run->period_start)->format('d M Y') }}</td>
                                    <td>${{ number_format($h->run->business ?? 0, 2) }}</td>
                                    <td>${{ number_format($h->run->pool_amount ?? 0, 2) }}</td>
                                    <td>{{ $h->run->eligible_count ?? 0 }}</td>
                                    <td style="font-weight:800;color:#00D99A">${{ number_format($h->amount, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $history->links() }}</div>
            @endif
        </div>

    </div>
</div>
@endsection

@section('jscontent')
<script>
    window.veyrixIncome = {
        faucetUrl: @json(URL::to('/').'/process-veyrix-mock-usdt-faucet'),
        oneStrokeUrl: @json(URL::to('/').'/process-veyrix-one-stroke'),
        chain: @json($chainMode),
        memberWallet: @json($memberWallet ?? '')
    };
</script>
<script src="{{ URL::to('/') }}/assets/js/users/veyrix-income.0.1.js?v=2"></script>
@endsection
