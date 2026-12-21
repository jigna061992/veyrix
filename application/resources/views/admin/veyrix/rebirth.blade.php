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
                <h2 class="vx-title">Rebirth &amp; Auto Upgrade</h2>
                <p class="vx-subtitle">Level-4 positions {{ $from }}–{{ $last }} ({{ $needed }} positions) of every slot ID feed its rebirth fund. When the fund reaches the slot price the same ID is reborn automatically: its tree starts again from Level 1, and the rebirth is placed in the sponsor's (or nearest upline's) tree like a purchase.</p>
            </div>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>Rebirth IDs</span><b>{{ number_format($totals->rebirth_ids) }}</b><small>Created automatically</small></div>
            <div class="vx-stat"><span>Completed trees</span><b>{{ number_format($totals->completed) }}</b><small>{{ $capacity }}/{{ $capacity }} filled</small></div>
            <div class="vx-stat"><span>Rebirth fund used</span><b>${{ number_format($totals->fund, 2) }}</b><small>From Level-4 positions</small></div>
            <div class="vx-stat"><span>Close to rebirth</span><b>{{ number_format($totals->near) }}</b><small>Level 4 ≥ {{ $from - 1 }}</small></div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-progress"></i></span><div><h3 class="vx-section-title">Active trees — most filled</h3><p class="vx-section-sub">Top 25</p></div></div>
            @if($near->isEmpty())
                <div class="vx-empty"><i class="ti ti-binary-tree"></i>No active tree with members yet.</div>
            @else
                <div class="vx-table-wrap"><table class="vx-table" style="min-width:820px">
                    <thead><tr><th>Member</th><th>Slot</th><th>ID</th><th>Filled</th><th>Level 4</th><th>Rebirth fund</th><th></th></tr></thead>
                    <tbody>
                        @foreach($near as $n)
                            @php $pct = $capacity > 0 ? min(100, round($n->filled_count / $capacity * 100)) : 0; @endphp
                            <tr>
                                <td>@include('admin.veyrix.partials.member', ['u' => $n->user])</td>
                                <td>Slot {{ $n->slot_number }}</td>
                                <td>{{ $n->source === 'rebirth' ? 'Rebirth' : 'ID' }} {{ $n->cycle }}</td>
                                <td style="min-width:160px">
                                    <div class="d-flex justify-content-between" style="font-size:.75rem;color:#9bb5d9"><span>{{ $n->filled_count }}/{{ $capacity }}</span><span>{{ $pct }}%</span></div>
                                    <div class="vx-bar"><span style="width:{{ $pct }}%"></span></div>
                                </td>
                                <td>{{ $n->level4_count }}/{{ $last }}</td>
                                <td style="color:#FFB547;font-weight:700">${{ number_format($n->rebirth_fund, 2) }} / ${{ number_format($n->amount, 0) }}</td>
                                <td>@if($n->user)<a class="vx-link" href="{{ URL::to('/') }}/admin/veyrix-tree?member={{ $n->user->id }}&slot={{ $n->slot_number }}&id={{ $n->id }}">Tree</a>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-refresh"></i></span><div><h3 class="vx-section-title">Rebirth history</h3></div></div>
            @if($rebirths->isEmpty())
                <div class="vx-empty"><i class="ti ti-refresh"></i>No rebirth yet. The first one happens when a tree's Level 4 reaches position {{ $from }}.</div>
            @else
                <div class="vx-table-wrap"><table class="vx-table">
                    <thead><tr><th>Date</th><th>Member</th><th>Slot</th><th>Cycle</th><th>Value</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach($rebirths as $r)
                            <tr>
                                <td style="white-space:nowrap">{{ optional($r->created_at)->format('d M Y, h:i A') }}</td>
                                <td>@include('admin.veyrix.partials.member', ['u' => $r->user])</td>
                                <td>Slot {{ $r->slot_number }}</td>
                                <td>{{ $r->cycle }}</td>
                                <td>${{ number_format($r->amount, 2) }}</td>
                                <td><span class="vx-badge {{ $r->status === 'completed' ? 'vx-badge-direct' : 'vx-badge-level' }}">{{ ucfirst($r->status) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
                <div class="vx-pagination">{{ $rebirths->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
