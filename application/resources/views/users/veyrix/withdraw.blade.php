@extends('users.master')

@php $fmtPct = fn ($p) => rtrim(rtrim(number_format($p, 2), '0'), '.'); @endphp

@section('extra')
@include('users.veyrix.partials.styles')
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Withdraw</h2>
                <p class="vx-subtitle">Withdraw from your income wallet. A {{ $fmtPct($feePercent) }}% deduction applies — $100 → ${{ number_format(100 - $feePercent, 0) }}.</p>
            </div>
            <span class="vx-chip"><i class="ti ti-wallet"></i> Balance ${{ number_format($balance, 2) }}</span>
        </div>

        <div class="vx-stats vx-stats-3">
            <div class="vx-stat"><span>Available Balance</span><b>${{ number_format($balance, 2) }}</b><small>Income wallet</small></div>
            <div class="vx-stat"><span>Total Withdrawn</span><b>${{ number_format($totalWithdrawn, 2) }}</b><small>Fee paid ${{ number_format($totalFee, 2) }}</small></div>
            <div class="vx-stat"><span>{{ $demoMode ? 'Demo Wallet' : 'Network' }}</span><b>{{ $demoMode ? number_format($mockBalance, 2) : 'BEP20' }}</b><small>{{ $demoMode ? 'Mock USDT — withdrawals land here' : 'USDT' }}</small></div>
        </div>

        @if($chainMode ?? false)
            <div class="vx-card">
                <div class="vx-note"><i class="ti ti-info-circle"></i> On-chain mode: there is nothing to withdraw. The Veyrix contract pays every income straight to your wallet at once, after the 5% fee. See <a href="{{ URL::to('/') }}/veyrix-wallet" class="vx-link">Wallet &amp; Transactions</a> for the total received.</div>
            </div>
        @else
        <div class="row">
            <div class="col-lg-6">
                <div class="vx-card">
                    <div class="vx-section-head">
                        <span class="vx-section-icon"><i class="ti ti-arrow-down-circle"></i></span>
                        <div>
                            <h3 class="vx-section-title">New withdrawal</h3>
                            <p class="vx-section-sub">Minimum ${{ number_format($minAmount, 2) }}{{ $demoMode ? ' · paid to your demo wallet (Mock USDT)' : '' }}</p>
                        </div>
                    </div>
                    <label for="vxWdAmount" style="color:#9bb5d9;font-size:.8rem;font-weight:700">Amount (USD)</label>
                    <div class="d-flex gap-2 mb-3">
                        <input type="number" id="vxWdAmount" class="vx-form-input" min="{{ $minAmount }}" max="{{ $balance }}" step="0.01" placeholder="0.00">
                        <button type="button" class="btn btn-outline-info fw-bold" id="vxWdMax">Max</button>
                    </div>
                    <div class="vx-kv"><span>You withdraw</span><b>$<span data-vx-wd="amount">0.00</span></b></div>
                    <div class="vx-kv"><span>Deduction {{ $fmtPct($feePercent) }}%</span><b style="color:#FF8494">−$<span data-vx-wd="fee">0.00</span></b></div>
                    <div class="vx-kv"><span>You receive</span><b style="color:#00D99A;font-size:1.2rem">$<span data-vx-wd="net">0.00</span></b></div>
                    <button type="button" class="btn btn-primary w-100 fw-bold mt-3" id="vxWdBtn" disabled><i class="ti ti-check"></i> Withdraw</button>
                    @if($balance < $minAmount)
                        <div class="vx-note mt-3"><i class="ti ti-info-circle"></i> Your balance is below the ${{ number_format($minAmount, 2) }} minimum.</div>
                    @endif
                </div>
            </div>
            <div class="col-lg-6">
                <div class="vx-card">
                    <div class="vx-section-head">
                        <span class="vx-section-icon"><i class="ti ti-info-circle"></i></span>
                        <div><h3 class="vx-section-title">How it works</h3></div>
                    </div>
                    <ul class="vx-info">
                        <li><i class="ti ti-point-filled"></i><span>All your income (commission, salary, rewards, lottery, One Stroke) collects in the income wallet.</span></li>
                        <li><i class="ti ti-point-filled"></i><span>On every withdrawal {{ $fmtPct($feePercent) }}% is deducted. Example: withdraw $100, receive ${{ number_format(100 - $feePercent, 2) }}.</span></li>
                        @if($demoMode)
                            <li><i class="ti ti-point-filled"></i><span>Demo mode: the amount is sent to your Mock USDT demo wallet at once — no blockchain, no real money. You can use it to activate more slots.</span></li>
                        @endif
                    </ul>
                </div>
            </div>
        </div>
        @endif

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-history"></i></span>
                <div><h3 class="vx-section-title">Withdrawal history</h3></div>
            </div>
            @if($history->isEmpty())
                <div class="vx-empty"><i class="ti ti-receipt"></i>No withdrawal yet.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead><tr><th>Date</th><th>Amount</th><th>Fee</th><th>Received</th><th>To</th><th>Transaction</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach($history as $w)
                                <tr>
                                    <td style="white-space:nowrap">{{ optional($w->created_at)->format('d M Y, h:i A') }}</td>
                                    <td>${{ number_format($w->amount, 2) }}</td>
                                    <td style="color:#FF8494">−${{ number_format($w->fee, 2) }} ({{ $fmtPct($w->fee_percent) }}%)</td>
                                    <td style="font-weight:800;color:#00D99A">${{ number_format($w->net_amount, 2) }}</td>
                                    <td>{{ $w->to_wallet }}</td>
                                    <td><span class="vx-badge vx-badge-company">{{ $w->payment_mode === 'demo' ? 'Demo' : 'BEP20' }}</span> <span style="color:#9bb5d9">{{ substr((string) $w->tx_hash, 0, 10) }}…{{ substr((string) $w->tx_hash, -6) }}</span></td>
                                    <td><span class="vx-badge vx-badge-direct">{{ ucfirst($w->status) }}</span></td>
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
        withdrawUrl: @json(URL::to('/').'/process-veyrix-withdraw'),
        feePercent: {{ (float) $feePercent }},
        minAmount: {{ (float) $minAmount }},
        balance: {{ (float) $balance }}
    };
</script>
<script src="{{ URL::to('/') }}/assets/js/users/veyrix-income.0.1.js?v=1"></script>
@endsection
