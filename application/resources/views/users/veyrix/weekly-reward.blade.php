@extends('users.master')

@php
    $fmtPct = fn ($p) => rtrim(rtrim(number_format($p, 2), '0'), '.');
    $ord = fn ($n) => $n.([1 => 'st', 2 => 'nd', 3 => 'rd'][$n] ?? 'th');
@endphp

@section('extra')
@include('users.veyrix.partials.styles')
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Weekly Reward</h2>
                <p class="vx-subtitle">Every week the {{ count($ranks) }} members with the most NEW direct referrals of that week win (minimum {{ $summary->reward_required }}). Most new directs = 1st place.</p>
            </div>
            <span class="vx-chip"><i class="ti ti-gift"></i> {{ $myRank ? 'Your rank this week: '.$ord($myRank) : 'Not eligible yet' }}</span>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>Status</span><b style="color:{{ $summary->reward_eligible ? '#00D99A' : '#FF8494' }}">{{ $summary->reward_eligible ? 'Eligible' : 'Not eligible' }}</b><small>This week's directs {{ $summary->week_directs }} / {{ $summary->reward_required }}{{ $myRank ? ' · Rank '.$myRank : '' }}</small></div>
            <div class="vx-stat"><span>This Week's Pool</span><b>${{ number_format($summary->reward_pool, 2) }}</b><small>{{ $fmtPct(array_sum($ranks)) }}% of ${{ number_format($week->business, 2) }}</small></div>
            <div class="vx-stat"><span>Members in Ranking</span><b>{{ $eligibleCount }}</b><small>Week closes: {{ $week->end->format('D d M, h:i A') }}</small></div>
            <div class="vx-stat"><span>Total Won</span><b>${{ number_format($summary->reward_won, 2) }}</b><small>{{ $myWins->count() }} win(s)</small></div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-trophy"></i></span>
                <div>
                    <h3 class="vx-section-title">Prizes this week (so far)</h3>
                    <p class="vx-section-sub">Final prizes and places are fixed when the week closes. Equal directs: whoever reached that number first ranks higher.</p>
                </div>
            </div>
            <div class="vx-rules" style="grid-template-columns: repeat(3, minmax(0, 1fr))">
                @foreach($ranks as $rank => $pct)
                    <div class="vx-rule"><b>${{ number_format($week->business * $pct / 100, 2) }}</b><span>{{ $ord($rank) }} place · {{ $fmtPct($pct) }}%</span></div>
                @endforeach
            </div>
            @unless($summary->reward_eligible)
                <div class="vx-note mt-3"><i class="ti ti-alert-triangle"></i> To enter the ranking you need at least {{ $summary->reward_required }} NEW direct referrals this week (a direct counts in the week of their first slot). You have {{ $summary->week_directs }}.</div>
            @endunless
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-chart-bar"></i></span>
                <div>
                    <h3 class="vx-section-title">Live ranking (this week)</h3>
                    <p class="vx-section-sub">Directs = new direct referrals of this week (their first slot was bought this week). The top {{ count($ranks) }} at week close win.</p>
                </div>
            </div>
            @if(empty($leaders))
                <div class="vx-empty"><i class="ti ti-users"></i>No member has {{ $summary->reward_required }} directs yet.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead><tr><th>Rank</th><th>Member ID</th><th>Directs</th><th>Prize now</th></tr></thead>
                        <tbody>
                            @foreach($leaders as $i => $row)
                                @php $place = $i + 1; $pctNow = $ranks[$place] ?? null; $isMe = $row->user_id === (int) auth()->id(); @endphp
                                <tr>
                                    <td><span class="vx-badge {{ $pctNow !== null ? 'vx-badge-win' : 'vx-badge-level' }}">{{ $ord($place) }}</span></td>
                                    <td>{{ $row->system_id ?? '—' }}{{ $isMe ? ' (You)' : '' }}</td>
                                    <td>{{ $row->directs }}</td>
                                    <td>{{ $pctNow !== null ? '$'.number_format($week->business * $pctNow / 100, 2).' · '.$fmtPct($pctNow).'%' : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-list-numbers"></i></span>
                <div><h3 class="vx-section-title">Past winners</h3></div>
            </div>
            @if($results->isEmpty())
                <div class="vx-empty"><i class="ti ti-trophy"></i>No week has been closed yet.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead><tr><th>Week</th><th>Business</th><th>Ranked</th><th>Winners</th></tr></thead>
                        <tbody>
                            @foreach($results as $r)
                                <tr>
                                    <td style="white-space:nowrap">{{ $r->period_start->format('d M') }} – {{ $r->period_end->format('d M Y') }}</td>
                                    <td>${{ number_format($r->business, 2) }}</td>
                                    <td>{{ $r->eligible_count }}</td>
                                    <td>
                                        @forelse($r->payouts as $p)
                                            <span class="vx-badge {{ (int) $p->user_id === (int) auth()->id() ? 'vx-badge-win' : 'vx-badge-level' }} me-1 mb-1">{{ $ord((int) $p->rank) }}: ID {{ $p->user->system_id ?? '—' }} · ${{ number_format($p->amount, 2) }}{{ (int) $p->user_id === (int) auth()->id() ? ' (You)' : '' }}</span>
                                        @empty
                                            <span style="color:#9bb5d9">No eligible member</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    </div>
</div>
@endsection
