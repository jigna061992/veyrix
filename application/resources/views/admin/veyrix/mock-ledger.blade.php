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
                <h2 class="vx-title">Mock USDT Ledger</h2>
                <p class="vx-subtitle">Demo money only — no real USDT moves. Faucet, admin credits, slot payments and withdrawals.</p>
            </div>
            <span class="vx-chip"><i class="ti ti-flask"></i> {{ $demoMode ? 'Demo mode ON' : 'Demo mode OFF' }}</span>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>Total credited</span><b>{{ number_format($totals->credit, 2) }}</b><small>Faucet + admin + withdrawals</small></div>
            <div class="vx-stat"><span>Total spent</span><b>{{ number_format($totals->debit, 2) }}</b><small>Slot payments</small></div>
            <div class="vx-stat"><span>In wallets now</span><b>{{ number_format($totals->in_wallets, 2) }}</b><small>Sum of latest balances</small></div>
            <div class="vx-stat"><span>Entries</span><b>{{ number_format($rows->total()) }}</b><small>Matching the filter</small></div>
        </div>

        <div class="vx-card">
            <form method="get" class="vx-filters">
                <div><label>Member</label><input type="text" name="q" value="{{ request('q') }}" class="vx-input" placeholder="System ID, ID or wallet"></div>
                <div>
                    <label>Reason</label>
                    <select name="reason" class="vx-select">
                        <option value="">All</option>
                        @foreach($reasons as $r)
                            <option value="{{ $r }}" @selected(request('reason') === $r)>{{ ucwords(str_replace('_', ' ', $r)) }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-primary btn-sm"><i class="ti ti-search"></i> Filter</button>
                <a href="{{ URL::to('/') }}/admin/veyrix-mock-ledger" class="btn btn-outline-secondary btn-sm">Clear</a>
            </form>

            @if($rows->isEmpty())
                <div class="vx-empty"><i class="ti ti-wallet"></i>No entry.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table" style="min-width:880px">
                        <thead><tr><th>#</th><th>Date</th><th>Member</th><th>Reason</th><th>Description</th><th>Amount</th><th>Balance after</th></tr></thead>
                        <tbody>
                            @foreach($rows as $l)
                                <tr>
                                    <td>{{ $l->id }}</td>
                                    <td style="white-space:nowrap">{{ optional($l->created_at)->format('d M Y, h:i A') }}</td>
                                    <td>@include('admin.veyrix.partials.member', ['u' => $users->get($l->user_id)])</td>
                                    <td><span class="vx-badge vx-badge-company">{{ ucwords(str_replace('_', ' ', $l->reason)) }}</span></td>
                                    <td style="color:#9bb5d9">{{ $l->description }}</td>
                                    <td style="font-weight:800;color:{{ $l->direction === 'credit' ? '#00D99A' : '#FF8494' }}">{{ $l->direction === 'credit' ? '+' : '-' }}{{ number_format($l->amount, 2) }}</td>
                                    <td>{{ number_format($l->balance_after, 2) }}</td>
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
