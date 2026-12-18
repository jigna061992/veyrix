@extends('admin.master')
@section('title', $title)

@section('extra')
@include('admin.veyrix.partials.styles')
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">
        @include('admin.veyrix.partials.flash')

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Withdrawal Management</h2>
                <p class="vx-subtitle">Income withdrawals. {{ rtrim(rtrim(number_format($feePercent, 2), '0'), '.') }}% is deducted; in demo mode the net amount is paid to the member's Mock USDT wallet at once.</p>
            </div>
            <span class="vx-chip"><i class="ti ti-wallet"></i> Unwithdrawn income ${{ number_format($outstanding, 2) }}</span>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>Withdrawals</span><b>{{ number_format($totals->c) }}</b><small>In the selected range</small></div>
            <div class="vx-stat"><span>Requested</span><b>${{ number_format($totals->a, 2) }}</b><small>Gross</small></div>
            <div class="vx-stat"><span>Fee ({{ rtrim(rtrim(number_format($feePercent, 2), '0'), '.') }}%)</span><b>${{ number_format($totals->f, 2) }}</b><small>Company income</small></div>
            <div class="vx-stat"><span>Paid out</span><b>${{ number_format($totals->n, 2) }}</b><small>Net to members</small></div>
        </div>

        <div class="vx-card">
            <form method="get" class="vx-filters">
                <div><label>Member</label><input type="text" name="q" value="{{ request('q') }}" class="vx-input" placeholder="System ID, ID or wallet"></div>
                <div><label>From</label><input type="date" name="from" value="{{ request('from') }}" class="vx-input"></div>
                <div><label>To</label><input type="date" name="to" value="{{ request('to') }}" class="vx-input"></div>
                <button class="btn btn-primary btn-sm"><i class="ti ti-search"></i> Filter</button>
                <a href="{{ URL::to('/') }}/admin/veyrix-withdrawals" class="btn btn-outline-secondary btn-sm">Clear</a>
            </form>

            @if($rows->isEmpty())
                <div class="vx-empty"><i class="ti ti-arrow-down-circle"></i>No withdrawal found.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table" style="min-width:940px">
                        <thead><tr><th>#</th><th>Date</th><th>Member</th><th>Amount</th><th>Fee</th><th>Net</th><th>Mode</th><th>Status</th><th>To</th></tr></thead>
                        <tbody>
                            @foreach($rows as $w)
                                <tr>
                                    <td>{{ $w->id }}</td>
                                    <td style="white-space:nowrap">{{ optional($w->created_at)->format('d M Y, h:i A') }}</td>
                                    <td>@include('admin.veyrix.partials.member', ['u' => $users->get($w->user_id)])</td>
                                    <td>${{ number_format($w->amount, 2) }}</td>
                                    <td style="color:#FF8494">${{ number_format($w->fee, 2) }}</td>
                                    <td style="font-weight:800;color:#00D99A">${{ number_format($w->net_amount, 2) }}</td>
                                    <td><span class="vx-badge vx-badge-company">{{ ucfirst($w->payment_mode) }}</span></td>
                                    <td><span class="vx-badge {{ $w->status === 'paid' || $w->status === 'completed' ? 'vx-badge-direct' : 'vx-badge-level' }}">{{ ucfirst($w->status) }}</span></td>
                                    <td style="color:#9bb5d9">{{ $w->payment_mode === 'demo' ? 'Mock USDT wallet' : obscureAddress((string) $w->to_wallet) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="vx-pagination">{{ $rows->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
