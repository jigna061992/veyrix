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
                <h2 class="vx-title">Slot Purchases</h2>
                <p class="vx-subtitle">Every slot payment (demo = Mock USDT, chain = on-chain USDT).</p>
            </div>
            <span class="vx-chip"><i class="ti ti-receipt"></i> {{ number_format($totals->c) }} · ${{ number_format($totals->t, 2) }}</span>
        </div>

        <div class="vx-card">
            <form method="get" class="vx-filters">
                <div><label>Member</label><input type="text" name="q" value="{{ request('q') }}" class="vx-input" placeholder="System ID, ID or wallet"></div>
                <div>
                    <label>Slot</label>
                    <select name="slot" class="vx-select">
                        <option value="">All</option>
                        @foreach($slotAmounts as $n => $a)
                            <option value="{{ $n }}" @selected((string) request('slot') === (string) $n)>Slot {{ $n }} — ${{ number_format($a, 0) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label>Mode</label>
                    <select name="mode" class="vx-select">
                        <option value="">All</option>
                        <option value="demo" @selected(request('mode') === 'demo')>Demo</option>
                        <option value="chain" @selected(request('mode') === 'chain')>Chain</option>
                    </select>
                </div>
                <div><label>From</label><input type="date" name="from" value="{{ request('from') }}" class="vx-input"></div>
                <div><label>To</label><input type="date" name="to" value="{{ request('to') }}" class="vx-input"></div>
                <button class="btn btn-primary btn-sm"><i class="ti ti-search"></i> Filter</button>
                <a href="{{ URL::to('/') }}/admin/veyrix-purchases" class="btn btn-outline-secondary btn-sm">Clear</a>
            </form>

            @if($rows->isEmpty())
                <div class="vx-empty"><i class="ti ti-receipt"></i>No purchase found.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table" style="min-width:900px">
                        <thead><tr><th>#</th><th>Date</th><th>Member</th><th>Slot</th><th>Amount</th><th>Mode</th><th>Transaction</th><th>Tree</th></tr></thead>
                        <tbody>
                            @foreach($rows as $p)
                                <tr>
                                    <td>{{ $p->id }}</td>
                                    <td style="white-space:nowrap">{{ optional($p->created_at)->format('d M Y, h:i A') }}</td>
                                    <td>@include('admin.veyrix.partials.member', ['u' => $p->user])</td>
                                    <td>Slot {{ $p->slot_number }}</td>
                                    <td style="font-weight:800;color:#00D99A">${{ number_format($p->amount, 2) }}</td>
                                    <td><span class="vx-badge {{ $p->payment_mode === 'demo' ? 'vx-badge-company' : 'vx-badge-direct' }}">{{ ucfirst($p->payment_mode) }}</span></td>
                                    <td style="color:#9bb5d9">
                                        @if($p->payment_mode !== 'demo' && $p->tx_hash)
                                            <a class="vx-link" href="{{ $explorer }}{{ $p->tx_hash }}" target="_blank" rel="noopener">{{ substr($p->tx_hash, 0, 10) }}…{{ substr($p->tx_hash, -6) }}</a>
                                        @else
                                            {{ substr((string) $p->tx_hash, 0, 10) }}…{{ substr((string) $p->tx_hash, -6) }}
                                        @endif
                                    </td>
                                    <td>@if($p->user)<a class="vx-link" href="{{ URL::to('/') }}/admin/veyrix-tree?member={{ $p->user->id }}&slot={{ $p->slot_number }}{{ $p->node_id ? '&id='.$p->node_id : '' }}">View</a>@endif</td>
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
