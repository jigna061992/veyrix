@extends('users.master')

@php $fmtPct = fn ($p) => rtrim(rtrim(number_format($p, 2), '0'), '.'); @endphp

@section('extra')
@include('users.veyrix.partials.styles')
<style>
    .vx-stage-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .8rem; }
    @media (max-width: 991.98px) { .vx-stage-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .vx-stage { padding: 1rem; border-radius: 16px; border: 1px solid rgba(130, 152, 181, .3); background: rgba(8, 21, 47, .6); display: flex; flex-direction: column; gap: .45rem; }
    .vx-stage.is-on { border-color: rgba(0, 217, 154, .55); background: linear-gradient(150deg, rgba(0, 217, 154, .12), rgba(6, 23, 71, .9)); }
    .vx-stage-no { color: #9bdfff; font-size: .75rem; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; }
    .vx-stage-need { color: #fff; font-size: 1.5rem; font-weight: 800; }
    .vx-stage small { color: #9bb5d9; font-size: .76rem; }
</style>
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Weekly Salary (Royalty)</h2>
                <p class="vx-subtitle">4 stages by your direct referrals. Each stage has its own {{ $fmtPct($percent) }}% pool of the weekly business, shared equally. Paid for {{ $maxWeeks }} weeks per stage.</p>
            </div>
            <span class="vx-chip"><i class="ti ti-crown"></i> {{ $stage > 0 ? 'Stage '.$stage : 'No stage yet' }}</span>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>My Directs</span><b>{{ $directs }}</b><small>With an active slot</small></div>
            <div class="vx-stat"><span>Stage</span><b>{{ $stage > 0 ? $stage.' / 4' : '—' }}</b><small>{{ $stage > 0 ? 'Sharing '.$stage.' pool(s)' : 'Need 10 directs' }}</small></div>
            <div class="vx-stat"><span>This Week's Business</span><b>${{ number_format($week->business, 2) }}</b><small>{{ $week->start->format('d M') }} – {{ $week->end->format('d M') }}</small></div>
            <div class="vx-stat"><span>Total Salary</span><b>${{ number_format($total, 2) }}</b><small>Received so far</small></div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-stairs-up"></i></span>
                <div>
                    <h3 class="vx-section-title">Stages</h3>
                    <p class="vx-section-sub">Each pool now: ${{ number_format($week->salary_pool, 2) }} ({{ $fmtPct($percent) }}% of this week's business so far). Final amount is fixed when the week closes on Sunday night.</p>
                </div>
            </div>
            <div class="vx-stage-grid">
                @foreach($stages as $s)
                    <div class="vx-stage {{ $s->reached ? 'is-on' : '' }}">
                        <span class="vx-stage-no">Stage {{ $s->stage }}</span>
                        <span class="vx-stage-need">{{ $s->need }} directs</span>
                        <div class="vx-bar"><span style="width: {{ min(100, round($directs / max(1, $s->need) * 100)) }}%"></span></div>
                        <small>{{ min($directs, $s->need) }} / {{ $s->need }} directs</small>
                        <div class="vx-kv"><span>Weeks paid</span><b>{{ $s->weeks_paid }} / {{ $maxWeeks }}</b></div>
                        <div class="vx-kv"><span>Members now</span><b>{{ $s->eligible_now }}</b></div>
                        <div class="vx-kv"><span>Your share now ≈</span><b>{{ $s->reached ? ($s->weeks_left > 0 ? '$'.number_format($s->estimate, 2) : 'Done') : '—' }}</b></div>
                        @if($s->reached)
                            <span class="vx-badge vx-badge-direct align-self-start">{{ $s->weeks_left > 0 ? 'Earning' : $maxWeeks.' weeks done' }}</span>
                        @else
                            <span class="vx-badge vx-badge-company align-self-start">Need {{ $s->need - $directs }} more</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-info-circle"></i></span>
                <div><h3 class="vx-section-title">Rules</h3></div>
            </div>
            <ul class="vx-info">
                <li><i class="ti ti-point-filled"></i><span>Stages: 10 directs, 30 (+20), 60 (+30), 100 (+40). A direct counts once they activate a slot.</span></li>
                <li><i class="ti ti-point-filled"></i><span>Stages add up: with 100 directs you share all 4 pools.</span></li>
                <li><i class="ti ti-point-filled"></i><span>Weekly business = all slot IDs (paid + rebirth) created Monday 00:00 to Sunday 23:59.</span></li>
                <li><i class="ti ti-point-filled"></i><span>Each pool is split equally among the members in that stage, for a maximum of {{ $maxWeeks }} weeks per stage.</span></li>
            </ul>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-history"></i></span>
                <div><h3 class="vx-section-title">Salary history</h3></div>
            </div>
            @if($history->isEmpty())
                <div class="vx-empty"><i class="ti ti-calendar"></i>No salary yet.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead><tr><th>Week</th><th>Stage</th><th>Business</th><th>Pool</th><th>Members</th><th>You got</th></tr></thead>
                        <tbody>
                            @foreach($history as $h)
                                <tr>
                                    <td style="white-space:nowrap">{{ optional($h->run->period_start)->format('d M') }} – {{ optional($h->run->period_end)->format('d M Y') }}</td>
                                    <td>Stage {{ $h->stage }}</td>
                                    <td>${{ number_format($h->run->business ?? 0, 2) }}</td>
                                    <td>${{ number_format($h->run->pool_amount ?? 0, 2) }}</td>
                                    <td>{{ $h->run->eligible_count ?? 0 }}</td>
                                    <td style="font-weight:800;color:#00D99A">${{ number_format($h->amount, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $history->links() }}</div>
            @endif
        </div>

    </div>
</div>
@endsection
