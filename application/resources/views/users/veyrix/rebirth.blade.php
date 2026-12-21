@extends('users.master')

@section('extra')
@include('users.veyrix.partials.styles')
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Rebirth</h2>
                <p class="vx-subtitle">When Level 4 of your slot tree fills, the 20% of its last {{ $needed }} IDs pays for your rebirth: the same ID starts again — automatically, unlimited times.</p>
            </div>
            <span class="vx-chip"><i class="ti ti-refresh"></i> {{ $rebirthIds }} Rebirth IDs</span>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>My IDs</span><b>{{ $nodes->count() }}</b><small>All slots, all cycles</small></div>
            <div class="vx-stat"><span>Rebirth IDs</span><b>{{ $rebirthIds }}</b><small>Created automatically</small></div>
            <div class="vx-stat"><span>Completed Trees</span><b>{{ $completed }}</b><small>{{ $capacity }} / {{ $capacity }} filled</small></div>
            <div class="vx-stat"><span>Rebirth Fund Used</span><b>${{ number_format($fundTotal, 2) }}</b><small>Level 4 positions {{ $from }}–{{ $last }} × 20%</small></div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-info-circle"></i></span>
                <div><h3 class="vx-section-title">How rebirth works</h3></div>
            </div>
            <ul class="vx-info">
                <li><i class="ti ti-point-filled"></i><span>Every slot ID has its own tree: your directs (and spillover), 2 under each person, 4 levels, {{ $capacity }} places. At {{ $capacity }}/{{ $capacity }} the same ID is reborn and the tree fills again from Level 1.</span></li>
                <li><i class="ti ti-point-filled"></i><span>Level 4 has {{ $last }} places. For places 1–{{ $from - 1 }} you get the 20% Level 4 commission in cash.</span></li>
                <li><i class="ti ti-point-filled"></i><span>For the last {{ $needed }} places ({{ $from }}–{{ $last }}) the 20% is saved: {{ $needed }} × 20% = one full slot.</span></li>
                <li><i class="ti ti-point-filled"></i><span>When the tree is full, your same ID is reborn: your tree starts again from Level 1, and the rebirth is placed like a new purchase in your sponsor's tree (or the nearest upline's, if your sponsor lacks the slot). It pays commission again: 40% to your sponsor, and the level % of that place to the owner of the tree it sits in.</span></li>
            </ul>
        </div>

        @forelse($bySlot as $slot => $list)
            <div class="vx-card">
                <div class="vx-section-head">
                    <span class="vx-section-icon"><i class="ti ti-binary-tree"></i></span>
                    <div>
                        <h3 class="vx-section-title">Slot {{ $slot }} — ${{ number_format($list->first()->amount, 0) }}</h3>
                        <p class="vx-section-sub">{{ $list->count() }} ID(s), {{ $list->where('source', 'rebirth')->count() }} from rebirth</p>
                    </div>
                </div>
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead><tr><th>Cycle</th><th>Source</th><th>Tree</th><th>Next rebirth</th><th>Fund</th><th>Status</th><th>Created</th><th></th></tr></thead>
                        <tbody>
                            @foreach($list as $n)
                                <tr>
                                    <td>#{{ $n->cycle }}</td>
                                    <td>
                                        @if($n->source === 'rebirth')
                                            <span class="vx-badge vx-badge-rebirth">Rebirth</span>
                                        @else
                                            <span class="vx-badge vx-badge-direct">Purchase</span>
                                        @endif
                                    </td>
                                    <td style="min-width:140px">
                                        {{ $n->filled_count }} / {{ $capacity }}
                                        <div class="vx-bar mt-1"><span style="width: {{ min(100, round($n->filled_count / max(1, $capacity) * 100)) }}%"></span></div>
                                    </td>
                                    <td style="min-width:140px">
                                        {{ $n->rebirth_progress }} / {{ $needed }}
                                        <div class="vx-bar vx-bar-gold mt-1"><span style="width: {{ round($n->rebirth_progress / max(1, $needed) * 100) }}%"></span></div>
                                    </td>
                                    <td>${{ number_format($n->rebirth_fund, 2) }}</td>
                                    <td>
                                        @if($n->status === 'completed')
                                            <span class="vx-badge vx-badge-company">Completed</span>
                                        @else
                                            <span class="vx-badge vx-badge-level">Active</span>
                                        @endif
                                    </td>
                                    <td style="white-space:nowrap">{{ optional($n->created_at)->format('d M Y, h:i A') }}</td>
                                    <td><a class="vx-link" href="{{ URL::to('/') }}/slot-tree?slot={{ $n->slot_number }}&id={{ $n->id }}">View tree <i class="ti ti-arrow-right"></i></a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class="vx-card"><div class="vx-empty"><i class="ti ti-refresh"></i>No slot ID yet. <a class="vx-link" href="{{ URL::to('/') }}/buy-robo">Activate Slot 1</a> to start.</div></div>
        @endforelse

    </div>
</div>
@endsection
