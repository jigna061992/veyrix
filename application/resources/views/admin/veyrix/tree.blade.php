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
                <h2 class="vx-title">Slot Tree Viewer</h2>
                <p class="vx-subtitle">Open any member's slot tree. Click a position to open that member.</p>
            </div>
            <a href="{{ URL::to('/') }}/admin/veyrix-slots" class="btn btn-outline-secondary btn-sm"><i class="ti ti-arrow-left"></i> Slots</a>
        </div>

        <div class="vx-card">
            <form method="get" class="vx-filters" style="margin-bottom:0">
                <div><label>Member</label><input type="text" name="member" value="{{ $q }}" class="vx-input" placeholder="System ID, ID or wallet" required style="min-width:240px"></div>
                <div>
                    <label>Slot</label>
                    <select name="slot" class="vx-select">
                        @foreach($slotAmounts as $n => $a)
                            <option value="{{ $n }}" @selected($slotNumber === $n)>Slot {{ $n }} — ${{ number_format($a, 0) }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn btn-primary btn-sm"><i class="ti ti-binary-tree"></i> Show tree</button>
            </form>
        </div>

        @if($q !== '' && !$member)
            <div class="vx-card"><div class="vx-empty"><i class="ti ti-user-off"></i>No member found for "{{ $q }}".</div></div>
        @elseif($member)
            <div class="vx-card">
                <div class="vx-section-head">
                    <span class="vx-section-icon"><i class="ti ti-binary-tree"></i></span>
                    <div>
                        <h3 class="vx-section-title">@include('admin.veyrix.partials.member', ['u' => $member]) </h3>
                        <p class="vx-section-sub">Slot {{ $slotNumber }} · {{ $nodes->count() }} ID(s) in this slot</p>
                    </div>
                </div>

                @if($nodes->count() > 1)
                    <div class="vx-tabs mb-3">
                        @foreach($nodes as $n)
                            <a class="vx-tab {{ $root && $root->id === $n->id ? 'active' : '' }}" href="{{ URL::to('/') }}/admin/veyrix-tree?member={{ urlencode($q) }}&slot={{ $slotNumber }}&id={{ $n->id }}">
                                {{ $n->source === 'rebirth' ? 'Rebirth' : 'ID' }} {{ $n->cycle }} · {{ $n->filled_count }}/{{ $capacity }}{{ $n->status === 'completed' ? ' ✓' : '' }}
                            </a>
                        @endforeach
                    </div>
                @endif

                @if(!$root)
                    <div class="vx-empty"><i class="ti ti-lock"></i>This member has not bought Slot {{ $slotNumber }}.</div>
                @else
                    <div class="vx-stats">
                        <div class="vx-stat"><span>Filled</span><b>{{ $root->filled_count }} / {{ $capacity }}</b><small>{{ $root->status === 'completed' ? 'Completed' : 'Active' }}</small></div>
                        <div class="vx-stat"><span>Level 4</span><b>{{ $root->level4_count }} / {{ $lastLevelCapacity }}</b><small>Rebirth from position {{ $rebirthFrom }}</small></div>
                        <div class="vx-stat"><span>Rebirth fund</span><b>${{ number_format($root->rebirth_fund, 2) }}</b><small>{{ $root->rebirth_node_id ? 'Rebirth ID created' : 'Collecting' }}</small></div>
                        <div class="vx-stat"><span>Placed in tree of</span><b>{{ $root->parent_node_id ? '#'.$root->parent_node_id.' · '.(optional(optional($root->parent)->user)->system_id ? 'ID '.$root->parent->user->system_id : 'user #'.optional($root->parent)->user_id) : ($root->cycle > 1 ? 'Same ID, round '.$root->cycle : 'Top') }}</b><small>{{ $root->position ? 'Place '.$root->position.' of '.$capacity : ($root->cycle > 1 ? 'Rebirth: no upline has this slot, so it sits in no tree' : 'No tree (top ID)') }}</small></div>
                    </div>
                    @include('users.veyrix.partials.tree-grid', [
                        'rootLabel' => 'ID '.($member->system_id ?: $member->id),
                        'memberLink' => fn ($u) => URL::to('/').'/admin/veyrix-member/'.$u->id,
                    ])
                @endif
            </div>
        @endif
    </div>
</div>
@endsection
