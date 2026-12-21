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

    /* Level network (4 levels) */
    .vx-net { margin-top: 1rem; }
    .vx-net-head { display: flex; align-items: flex-start; gap: .7rem; margin-bottom: .9rem; }
    .vx-net-head .vx-section-icon { flex: 0 0 auto; }
    .vx-net-title { margin: 0; color: #fff; font-size: 1.1rem; font-weight: 800; }
    .vx-net-sub { margin: .15rem 0 0; color: #9bb5d9; font-size: .8rem; line-height: 1.45; }
    .vx-net-sum { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .6rem; margin-bottom: 1rem; }
    .vx-net-box { padding: .7rem .8rem; border-radius: 12px; background: rgba(5, 11, 32, .45); border: 1px solid rgba(56, 189, 248, .22); }
    .vx-net-box span { display: block; color: #9bdfff; font-size: .72rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; }
    .vx-net-box b { display: block; color: #fff; font-size: 1.35rem; font-weight: 800; line-height: 1.2; }
    .vx-net-box small { color: #34d399; font-size: .78rem; font-weight: 700; }
    .vx-net-level { margin-bottom: .9rem; }
    .vx-net-level:last-child { margin-bottom: 0; }
    .vx-net-lhead { display: flex; align-items: center; gap: .5rem; margin-bottom: .45rem; color: #9bdfff; font-size: .78rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; }
    .vx-net-lhead .vx-net-pct { padding: .08rem .5rem; border-radius: 999px; background: rgba(0, 217, 255, .12); border: 1px solid rgba(0, 217, 255, .4); color: #22d3ee; letter-spacing: 0; }
    .vx-net-lhead .vx-net-count { margin-left: auto; color: #9bb5d9; font-weight: 700; letter-spacing: 0; text-transform: none; }
    .vx-net-row { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: .5rem; }
    .vx-net-chip { display: flex; align-items: center; gap: .55rem; padding: .55rem .65rem; border-radius: 12px; border: 1px solid rgba(56, 189, 248, .45); background: linear-gradient(150deg, rgba(8, 123, 255, .18), rgba(6, 23, 71, .8)); min-width: 0; }
    .vx-net-chip.is-rebirth { border-color: rgba(255, 181, 71, .55); background: linear-gradient(150deg, rgba(255, 181, 71, .14), rgba(6, 23, 71, .8)); }
    .vx-net-chip .vx-avatar { flex: 0 0 30px; width: 30px; height: 30px; }
    .vx-net-info { flex: 1; min-width: 0; line-height: 1.25; }
    .vx-net-info b { display: block; color: #fff; font-size: .85rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .vx-net-info small { display: block; color: #9bb5d9; font-size: .7rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .vx-net-amt { text-align: right; flex: 0 0 auto; line-height: 1.2; }
    .vx-net-amt b { display: block; color: #34d399; font-size: .9rem; font-weight: 800; }
    .vx-net-amt small { color: #9bb5d9; font-size: .65rem; }
    .vx-net-empty { padding: .6rem .8rem; border-radius: 12px; border: 1px dashed rgba(130, 152, 181, .35); color: #5f7595; font-size: .78rem; }
    @media (max-width: 767.98px) { .vx-net-sum { grid-template-columns: repeat(2, minmax(0, 1fr)); } .vx-net-box b { font-size: 1.05rem; } }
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
                <p class="vx-subtitle">Your own tree: your direct referrals, 2 under each, 4 levels (30 places), filled left to right. A member whose sponsor lacks this slot can also be placed here (spillover). For each direct you get 40% + the % of its level; for spillover only the level % (the 40% goes to that member's own sponsor). When all 30 places are filled, your same ID is reborn and the tree fills again from Level 1.</p>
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

        {{-- Level network: members up to 4 levels below you whose Slot IDs paid you level income --}}
        @php
            $net = $network ?? collect();
            $netGot = function ($c) { return $c->ewalletLog ? (float) $c->ewalletLog->amount : (float) $c->amount; };
        @endphp
        <div class="vx-card vx-net">
            <div class="vx-net-head">
                <span class="vx-section-icon"><i class="ti ti-hierarchy-2"></i></span>
                <div>
                    <h3 class="vx-net-title">Level Network &mdash; 4 Levels (Slot {{ $slotNumber }})</h3>
                    <p class="vx-net-sub">Every member in your own tree whose Slot {{ $slotNumber }} ID paid you level income: only the tree owner gets the % of the member's level; the places above a member get nothing. Nothing comes from the trees of your directs. Amounts are what you received after the 5% fee.</p>
                </div>
            </div>

            <div class="vx-net-sum">
                @for($lv = 1; $lv <= 4; $lv++)
                    @php $rows = $net->get($lv, collect()); @endphp
                    <div class="vx-net-box">
                        <span>Level {{ $lv }} &middot; {{ rtrim(rtrim(number_format((float) ($levelPercents[$lv] ?? 0), 2), '0'), '.') }}%</span>
                        <b>{{ $rows->count() }} {{ $rows->count() === 1 ? 'member' : 'members' }}</b>
                        <small>+${{ number_format($rows->sum($netGot), 2) }} received</small>
                    </div>
                @endfor
            </div>

            @for($lv = 1; $lv <= 4; $lv++)
                @php $rows = $net->get($lv, collect()); @endphp
                <div class="vx-net-level">
                    <div class="vx-net-lhead">
                        Level {{ $lv }}
                        <span class="vx-net-pct">{{ rtrim(rtrim(number_format((float) ($levelPercents[$lv] ?? 0), 2), '0'), '.') }}%</span>
                        <span class="vx-net-count">{{ $rows->count() }} {{ $rows->count() === 1 ? 'member' : 'members' }}</span>
                    </div>
                    @if($rows->isEmpty())
                        <div class="vx-net-empty">No member at Level {{ $lv }} yet.</div>
                    @else
                        <div class="vx-net-row">
                            @foreach($rows as $c)
                                @php
                                    $u = $c->fromUser;
                                    $isRebirthFund = $c->commission_type === 'rebirth';
                                @endphp
                                <div class="vx-net-chip {{ $isRebirthFund ? 'is-rebirth' : '' }}" title="{{ $u ? explode('-', (string) $u->username)[0] : '' }}">
                                    <span class="vx-avatar">{{ strtoupper(substr($u->system_id ?? 'M', 0, 1)) }}</span>
                                    <div class="vx-net-info">
                                        <b>{{ $display($u) }}</b>
                                        <small>{{ $u ? obscureAddress(explode('-', (string) $u->username)[0]) : '' }}</small>
                                        <small>Referred by {{ ($u && $u->referral_id === $member->id) ? 'you' : $display($u->referral ?? null) }}</small>
                                    </div>
                                    <div class="vx-net-amt">
                                        @if($isRebirthFund)
                                            <b>${{ number_format((float) $c->amount, 2) }}</b>
                                            <small>to rebirth fund</small>
                                        @else
                                            <b>+${{ number_format($netGot($c), 2) }}</b>
                                            <small>{{ $c->created_at?->format('d M Y') }}</small>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endfor
        </div>

    </div>
</div>
@endsection
