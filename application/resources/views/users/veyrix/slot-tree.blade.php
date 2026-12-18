@extends('users.master')

@section('extra')
@include('users.veyrix.partials.styles')
<style>
    .vx-tree-tools { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
    .vx-select {
        min-width: 150px; padding: .45rem .7rem; border-radius: 10px;
        background: #08152F !important; color: #DCE8F7 !important; border: 1px solid rgba(56, 189, 248, .35) !important;
    }
    .vx-cycles { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: 1rem; }
    .vx-cycle {
        padding: .35rem .75rem; border-radius: 999px; font-size: .74rem; font-weight: 800; text-decoration: none !important;
        border: 1px solid rgba(56, 189, 248, .3); color: #9bdfff !important; background: rgba(5, 11, 32, .45);
    }
    .vx-cycle.active { background: linear-gradient(90deg, #087BFF, #00D9FF); color: #fff !important; border-color: transparent; }

    .vx-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .6rem; margin-bottom: 1rem; }
    .vx-stat { padding: .8rem; border-radius: 12px; background: rgba(5, 11, 32, .45); border: 1px solid rgba(56, 189, 248, .22); }
    .vx-stat span { display: block; color: #9bb5d9; font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }
    .vx-stat b { color: #fff; font-size: 1.3rem; font-weight: 800; }
    @media (max-width: 767.98px) { .vx-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }

    .vx-tree { overflow-x: auto; padding-bottom: .5rem; }
    .vx-tree-inner { min-width: 640px; }
    .vx-level { margin-bottom: 1rem; }
    .vx-level-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: .45rem; color: #9bdfff; font-size: .78rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; }
    .vx-level-row { display: grid; gap: .4rem; }
    .vx-pos {
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .15rem;
        min-height: 64px; padding: .35rem .2rem; border-radius: 12px; text-align: center;
        border: 1px dashed rgba(130, 152, 181, .35); color: #5f7595; font-size: .68rem; background: rgba(5, 11, 32, .35);
    }
    .vx-pos.filled { border: 1px solid rgba(56, 189, 248, .45); color: #DCE8F7; background: linear-gradient(150deg, rgba(8, 123, 255, .22), rgba(6, 23, 71, .8)); }
    .vx-pos.rebirth { border-color: rgba(255, 181, 71, .55); background: linear-gradient(150deg, rgba(255, 181, 71, .16), rgba(6, 23, 71, .8)); }
    .vx-avatar { width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; font-weight: 800; font-size: .72rem; color: #fff; background: linear-gradient(145deg, #2d73ff, #1ab6ff); }
    .vx-pos .vx-pos-id { font-weight: 700; word-break: break-all; line-height: 1.1; }
    .vx-pos small { color: #9bb5d9; font-size: .6rem; }
    .vx-root { display: flex; justify-content: center; margin-bottom: 1rem; }
    .vx-root .vx-pos { min-width: 160px; border: 1px solid rgba(0, 217, 255, .7); box-shadow: 0 0 20px rgba(0, 217, 255, .18); }
    .vx-legend { display: flex; flex-wrap: wrap; gap: 1rem; color: #9bb5d9; font-size: .74rem; }
    .vx-legend i { display: inline-block; width: 12px; height: 12px; border-radius: 4px; vertical-align: -1px; margin-right: .3rem; }
</style>
@endsection

@section('content')
@php
    $display = function ($u) {
        if (!$u) return '—';
        $sid = $u->system_id ? 'ID '.$u->system_id : '';
        return $sid !== '' ? $sid : obscureAddress(explode('-', (string) $u->username)[0]);
    };
    // Level-4 positions filled 12th..16th (fill order) fund the rebirth.
    $level4Order = collect($levels[4] ?? [])->filter()->sortBy('id')->values()->pluck('id')->flip();
@endphp
<div class="pc-container">
    <div class="pc-content vx-page">

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Slot Tree</h2>
                <p class="vx-subtitle">Your own tree: only your direct referrals, 2 under each, 4 levels (30 places), filled left to right. When your 30th direct joins, the tree is complete and a rebirth ID of the same slot starts your new tree.</p>
            </div>
            <form method="get" class="vx-tree-tools">
                <select name="slot" class="vx-select" onchange="this.form.submit()">
                    @foreach($progress['slots'] as $s)
                        @if($s->state === 'purchased')
                            <option value="{{ $s->slot_number }}" @selected($s->slot_number === $slotNumber)>Slot {{ $s->slot_number }} — ${{ number_format($s->amount, 0) }}</option>
                        @endif
                    @endforeach
                    @if($progress['current_slot'] === 0)
                        <option value="1">Slot 1 — not purchased</option>
                    @endif
                </select>
            </form>
        </div>

        @if($root === null)
            <div class="vx-card">
                <div class="vx-empty">
                    <i class="ti ti-binary-tree"></i>
                    You have no ID in Slot {{ $slotNumber }} yet.
                    <div class="mt-3"><a href="{{ URL::to('/') }}/buy-robo" class="btn btn-primary btn-sm">Activate Slot</a></div>
                </div>
            </div>
        @else
            @if($nodes->count() > 1)
                <div class="vx-cycles">
                    @foreach($nodes as $n)
                        <a href="?slot={{ $slotNumber }}&id={{ $n->id }}" class="vx-cycle {{ $n->id === $root->id ? 'active' : '' }}">
                            {{ $n->source === 'rebirth' ? 'Rebirth' : 'ID' }} {{ $n->cycle }} {{ $n->status === 'completed' ? '✓' : '' }}
                        </a>
                    @endforeach
                </div>
            @endif

            @php
                $rebirthFilled = max(0, (int) $root->level4_count - ($rebirthFrom - 1));
                $rebirthNeeded = $lastLevelCapacity - ($rebirthFrom - 1);
            @endphp
            <div class="vx-stats">
                <div class="vx-stat"><span>Positions Filled</span><b>{{ $root->filled_count }} / {{ $capacity }}</b></div>
                <div class="vx-stat"><span>Level 4</span><b>{{ $root->level4_count }} / {{ $lastLevelCapacity }}</b></div>
                <div class="vx-stat"><span>Rebirth Progress</span><b>{{ min($rebirthFilled, $rebirthNeeded) }} / {{ $rebirthNeeded }}</b></div>
                <div class="vx-stat"><span>Status</span><b>{{ $root->status === 'completed' ? 'Completed' : 'Active' }}</b></div>
            </div>

            @include('users.veyrix.partials.tree-grid', ['rootLabel' => 'You'])
        @endif

    </div>
</div>
@endsection
