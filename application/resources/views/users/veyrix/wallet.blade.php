@extends('users.master')

@section('extra')
@include('users.veyrix.partials.styles')
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Wallet &amp; Transactions</h2>
                <p class="vx-subtitle">{{ ($chainMode ?? false) ? 'Every income the Veyrix contract paid straight to your wallet.' : 'Every income credited to you and every withdrawal, in one place.' }}</p>
            </div>
            @unless($chainMode ?? false)
                <a href="{{ URL::to('/') }}/veyrix-withdraw" class="btn btn-primary fw-bold"><i class="ti ti-arrow-down-circle"></i> Withdraw</a>
            @endunless
        </div>

        @if($chainMode ?? false)
        <div class="vx-stats">
            <div class="vx-stat"><span>Total Received</span><b>${{ number_format($totalIncome, 2) }}</b><small>Paid to your wallet by the contract</small></div>
            <div class="vx-stat"><span>Gross Income</span><b>${{ number_format($totalIncome + $totalFee, 2) }}</b><small>Before the 5% fee</small></div>
            <div class="vx-stat"><span>5% Fee</span><b>${{ number_format($totalFee, 2) }}</b><small>Kept by the contract for the company</small></div>
            <div class="vx-stat"><span>My Wallet</span><b>{{ number_format($chainBalance, 2) }}</b><small>Mock USDT on chain now</small></div>
        </div>
        @else
        <div class="vx-stats">
            <div class="vx-stat"><span>Available Balance</span><b>${{ number_format($balance, 2) }}</b><small>Income wallet</small></div>
            <div class="vx-stat"><span>Total Income</span><b>${{ number_format($totalIncome, 2) }}</b><small>All income types</small></div>
            <div class="vx-stat"><span>Total Withdrawn</span><b>${{ number_format($totalWithdrawn, 2) }}</b><small>Before 5% fee</small></div>
            <div class="vx-stat"><span>{{ $demoMode ? 'Demo Wallet' : 'Network' }}</span><b>{{ $demoMode ? number_format($mockBalance, 2) : 'BEP20' }}</b><small>{{ $demoMode ? 'Mock USDT' : 'USDT' }}</small></div>
        </div>
        @endif

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-chart-pie"></i></span>
                <div><h3 class="vx-section-title">Income by type</h3></div>
            </div>
            <div class="vx-rules">
                @foreach($breakdown as $b)
                    <div class="vx-rule"><b>${{ number_format($b->amount, 2) }}</b><span>{{ $b->label }}</span></div>
                @endforeach
            </div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-arrows-exchange"></i></span>
                <div>
                    <h3 class="vx-section-title">Transactions</h3>
                    <p class="vx-section-sub">Newest first.</p>
                </div>
            </div>
            @if($logs->isEmpty())
                <div class="vx-empty"><i class="ti ti-wallet"></i>No transaction yet.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Details</th></tr></thead>
                        <tbody>
                            @foreach($logs as $l)
                                @php
                                    $credit = (int) $l->txn_type === 1;
                                    $key = $typeNames[(int) $l->earning_type] ?? null;
                                    $label = $credit ? ($labels[$key] ?? 'Income') : 'Withdrawal';
                                @endphp
                                <tr>
                                    <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($l->created_at)->format('d M Y, h:i A') }}</td>
                                    <td><span class="vx-badge {{ $credit ? 'vx-badge-direct' : 'vx-badge-off' }}">{{ $label }}</span></td>
                                    <td style="font-weight:800;color:{{ $credit ? '#00D99A' : '#FF8494' }}">{{ $credit ? '+' : '−' }}${{ number_format($l->amount, 2) }}</td>
                                    <td style="min-width:280px;color:#9bb5d9">{{ $l->description }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $logs->links() }}</div>
            @endif
        </div>

    </div>
</div>
@endsection
