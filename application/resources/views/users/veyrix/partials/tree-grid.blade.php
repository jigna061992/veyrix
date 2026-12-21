{{--
    Veyrix slot tree grid — shared by the user Slot Tree page and the admin tree viewer.
    Needs: $root (VeyrixSlotNode), $levels (VeyrixSlotService::treeLevels), $rootLabel, $slotNumber,
           $slotAmount, $levelPercents, $rebirthFrom, $lastLevelCapacity
    Optional: $memberLink (fn(User) => url) to make positions clickable (admin)
--}}
<style>
    .vx-tree { overflow-x: auto; padding-bottom: .5rem; }
    .vx-tree-inner { min-width: 640px; }
    .vx-level { margin-bottom: 1rem; }
    .vx-level-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: .45rem; color: #9bdfff; font-size: .78rem; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; }
    .vx-level-row { display: grid; gap: .4rem; }
    .vx-pos {
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .15rem;
        min-height: 64px; padding: .35rem .2rem; border-radius: 12px; text-align: center;
        border: 1px dashed rgba(130, 152, 181, .35); color: #5f7595; font-size: .68rem; background: rgba(5, 11, 32, .35);
        text-decoration: none !important;
    }
    .vx-pos.filled { border: 1px solid rgba(56, 189, 248, .45); color: #DCE8F7; background: linear-gradient(150deg, rgba(8, 123, 255, .22), rgba(6, 23, 71, .8)); }
    a.vx-pos.filled:hover { border-color: #00D9FF; }
    .vx-pos.rebirth { border-color: rgba(255, 181, 71, .55); background: linear-gradient(150deg, rgba(255, 181, 71, .16), rgba(6, 23, 71, .8)); }
    .vx-avatar { width: 26px; height: 26px; border-radius: 50%; display: grid; place-items: center; font-weight: 800; font-size: .72rem; color: #fff; background: linear-gradient(145deg, #2d73ff, #1ab6ff); }
    .vx-pos .vx-pos-id { font-weight: 700; word-break: break-all; line-height: 1.1; }
    .vx-pos small { color: #9bb5d9; font-size: .6rem; }
    .vx-root { display: flex; justify-content: center; margin-bottom: 1rem; }
    .vx-root .vx-pos { min-width: 160px; border: 1px solid rgba(0, 217, 255, .7); box-shadow: 0 0 20px rgba(0, 217, 255, .18); }
    .vx-legend { display: flex; flex-wrap: wrap; gap: 1rem; color: #9bb5d9; font-size: .74rem; }
    .vx-pos small.vx-direct-tag { color: #5eead4; font-weight: 700; }
    .vx-pos small.vx-spill-tag { color: #c4b5fd; font-weight: 700; }
    .vx-legend i { display: inline-block; width: 12px; height: 12px; border-radius: 4px; vertical-align: -1px; margin-right: .3rem; }
</style>
@php
    $vxDisplay = function ($u) {
        if (!$u) return '—';
        return $u->system_id ? 'ID '.$u->system_id : obscureAddress(explode('-', (string) $u->username)[0]);
    };
    // Level-4 positions filled 12th..16th (fill order) fund the rebirth.
    $vxLevel4Order = collect($levels[4] ?? [])->filter()->sortBy('id')->values()->pluck('id')->flip();
    $vxLink = $memberLink ?? null;
@endphp
<div class="vx-card">
    <div class="vx-tree">
        <div class="vx-tree-inner">
            <div class="vx-root">
                <div class="vx-pos filled">
                    <div class="vx-avatar">{{ strtoupper(substr($rootLabel, 0, 1)) }}</div>
                    <div class="vx-pos-id">{{ $rootLabel }} · Slot {{ $slotNumber }}</div>
                    <small>{{ $root->source === 'rebirth' ? 'Rebirth' : 'ID' }} {{ $root->cycle }} · ${{ number_format($slotAmount ?? $root->amount, 0) }}</small>
                </div>
            </div>

            @foreach($levels as $lvl => $row)
                <div class="vx-level">
                    <div class="vx-level-head">
                        <span>Level {{ $lvl }} · {{ collect($row)->filter()->count() }} / {{ count($row) }}</span>
                        <span>{{ rtrim(rtrim(number_format($levelPercents[$lvl] ?? 0, 2), '0'), '.') }}% commission</span>
                    </div>
                    <div class="vx-level-row" style="grid-template-columns: repeat({{ count($row) }}, minmax(0, 1fr));">
                        @foreach($row as $pos)
                            @if($pos)
                                @php
                                    $fillNo = $lvl === 4 ? (($vxLevel4Order[$pos->id] ?? -1) + 1) : null;
                                    $tag = ($vxLink && $pos->user) ? 'a' : 'div';
                                @endphp
                                <{{ $tag }} @if($tag === 'a') href="{{ $vxLink($pos->user) }}" @endif
                                    class="vx-pos filled {{ $fillNo !== null && $fillNo >= $rebirthFrom ? 'rebirth' : '' }}"
                                    title="{{ $pos->user ? explode('-', (string) $pos->user->username)[0] : '' }}">
                                    <div class="vx-avatar">{{ strtoupper(substr($pos->user->firstname ?? 'M', 0, 1) ?: 'M') }}</div>
                                    <div class="vx-pos-id">{{ $vxDisplay($pos->user) }}</div>
                                    @if($pos->user && (int) $pos->user->referral_id === (int) $root->user_id)<small class="vx-direct-tag">Direct · 40%</small>@else<small class="vx-spill-tag">Spillover</small>@endif
                                    @if($pos->source === 'rebirth')<small>Rebirth</small>@endif
                                    @if($fillNo !== null)<small>#{{ $fillNo }}</small>@endif
                                </{{ $tag }}>
                            @else
                                <div class="vx-pos">Empty</div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    <div class="vx-legend mt-2">
        <span><i style="background:#087BFF"></i>Filled — cash commission</span>
        <span><i style="background:#FFB547"></i>Level 4, {{ $rebirthFrom }}th–{{ $lastLevelCapacity }}th fill — 20% goes to rebirth</span>
        <span><i style="background:#5eead4"></i>Direct — your own referral (40% + level %)</span>
        <span><i style="background:#c4b5fd"></i>Spillover — sponsor lacks this slot (you: level % only; 40% to their sponsor)</span>
        <span><i style="border:1px dashed #8298B5"></i>Empty</span>
    </div>
</div>
