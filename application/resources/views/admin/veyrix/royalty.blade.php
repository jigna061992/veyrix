@extends('admin.master')
@section('title', $title)

@section('extra')
@include('admin.veyrix.partials.styles')
@endsection

@php
    $typeLabels = ['salary' => 'Weekly Salary', 'one_stroke' => 'One Stroke', 'weekly_reward' => 'Weekly Reward', 'lottery' => 'Weekly Lottery'];
@endphp

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">
        @include('admin.veyrix.partials.flash')

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Weekly Royalty &amp; Pools</h2>
                <p class="vx-subtitle">Weekly Salary, Weekly Reward, Lottery (closed every Monday 00:10) and One Stroke (closed every day 00:15). You can also close a period by hand here.</p>
            </div>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>This week's business</span><b>${{ number_format($week->business, 2) }}</b><small>{{ $week->start->format('d M') }} – {{ $week->end->format('d M Y') }}</small></div>
            <div class="vx-stat"><span>Salary pool / stage</span><b>${{ number_format($week->salary_pool, 2) }}</b><small>{{ count($achievers) }} achiever(s) now</small></div>
            <div class="vx-stat"><span>Reward pool</span><b>${{ number_format($week->reward_pool, 2) }}</b><small>Top 3 by this week's new directs</small></div>
            <div class="vx-stat"><span>Lottery pool</span><b>${{ number_format($week->lottery_pool, 2) }}</b><small>1 winner</small></div>
        </div>

        <div class="vx-grid-2 mb-3">
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-calendar-week"></i></span><div><h3 class="vx-section-title">Close a week</h3><p class="vx-section-sub">Pays Weekly Salary, Weekly Reward and Lottery. Each pool is paid only once per week.</p></div></div>
                <form method="post" action="{{ URL::to('/') }}/admin/veyrix-close-week" class="vx-filters" style="margin-bottom:.6rem" onsubmit="return confirm('Close the week starting on the chosen date and pay its pools?')">
                    @csrf
                    <div><label>Any day of the week</label><input type="date" name="week" value="{{ $lastWeek->toDateString() }}" class="vx-input" required></div>
                    <button class="btn btn-primary btn-sm"><i class="ti ti-player-play"></i> Close week</button>
                </form>
                <form method="post" action="{{ URL::to('/') }}/admin/veyrix-close-week" onsubmit="return confirm('Close the RUNNING week now? Business after this moment will not count for it.')">
                    @csrf
                    <input type="hidden" name="which" value="current">
                    <button class="btn btn-outline-warning btn-sm"><i class="ti ti-flask"></i> Close running week now (demo test)</button>
                </form>
            </div>
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-calendar"></i></span><div><h3 class="vx-section-title">Close a day (One Stroke)</h3><p class="vx-section-sub">Shares {{ config('veyrix.one_stroke.pool_percent') }}% of the day's business among active One Stroke members.</p></div></div>
                <form method="post" action="{{ URL::to('/') }}/admin/veyrix-close-day" class="vx-filters" style="margin-bottom:.6rem" onsubmit="return confirm('Close the chosen day and pay One Stroke?')">
                    @csrf
                    <div><label>Date</label><input type="date" name="date" value="{{ now()->subDay()->toDateString() }}" class="vx-input" required></div>
                    <button class="btn btn-primary btn-sm"><i class="ti ti-player-play"></i> Close day</button>
                </form>
                <form method="post" action="{{ URL::to('/') }}/admin/veyrix-close-day" onsubmit="return confirm('Close TODAY now? Business after this moment will not count for today.')">
                    @csrf
                    <input type="hidden" name="which" value="today">
                    <button class="btn btn-outline-warning btn-sm"><i class="ti ti-flask"></i> Close today now (demo test)</button>
                </form>
            </div>
        </div>

        <div class="vx-stats">
            @foreach($typeLabels as $k => $label)
                <div class="vx-stat"><span>{{ $label }} paid</span><b>${{ number_format((float) ($poolTotals[$k]->paid ?? 0), 2) }}</b><small>Pool ${{ number_format((float) ($poolTotals[$k]->pool ?? 0), 2) }} · company ${{ number_format((float) ($poolTotals[$k]->company ?? 0), 2) }}</small></div>
            @endforeach
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-chart-bar"></i></span><div><h3 class="vx-section-title">Last 8 weeks</h3></div></div>
            <div class="vx-table-wrap"><table class="vx-table">
                <thead><tr><th>Week</th><th>Business</th><th>Status</th><th>Paid to members</th><th>To company</th></tr></thead>
                <tbody>
                    @foreach($weeks as $w)
                        <tr>
                            <td style="white-space:nowrap">{{ $w->start->format('d M') }} – {{ $w->end->format('d M Y') }}</td>
                            <td>${{ number_format($w->business, 2) }}</td>
                            <td>
                                @if($w->running)<span class="vx-badge vx-badge-level">Running</span>
                                @elseif($w->closed)<span class="vx-badge vx-badge-direct">Closed</span>
                                @else<span class="vx-badge vx-badge-off">Not closed</span>@endif
                            </td>
                            <td>${{ number_format($w->paid, 2) }}</td>
                            <td>${{ number_format($w->company, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-trophy"></i></span><div><h3 class="vx-section-title">Weekly Reward ranking (now)</h3><p class="vx-section-sub">New directs of this week (first slot bought this week), at least {{ config('veyrix.weekly_reward.min_directs', 2) }}, most first. Equal directs: who reached the count first. Top {{ count($rewardRanks) }} are paid when the week closes.</p></div></div>
            @if(empty($rewardRanking))
                <div class="vx-empty"><i class="ti ti-trophy"></i>No member has {{ config('veyrix.weekly_reward.min_directs', 2) }} new directs this week yet.</div>
            @else
                <div class="vx-table-wrap"><table class="vx-table">
                    <thead><tr><th>Rank</th><th>Member</th><th>Directs</th><th>Reached at</th><th>Prize now</th></tr></thead>
                    <tbody>
                        @foreach($rewardRanking as $i => $r)
                            @php $pctNow = $rewardRanks[$i + 1] ?? null; @endphp
                            <tr>
                                <td><span class="vx-badge {{ $pctNow !== null ? 'vx-badge-direct' : 'vx-badge-off' }}">#{{ $i + 1 }}</span></td>
                                <td>@include('admin.veyrix.partials.member', ['u' => $users->get($r->user_id)])</td>
                                <td>{{ $r->directs }}</td>
                                <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($r->reached_at)->format('d M Y, h:i A') }}</td>
                                <td>{{ $pctNow !== null ? '$'.number_format($week->business * $pctNow / 100, 2).' ('.rtrim(rtrim(number_format($pctNow, 2), '0'), '.').'%)' : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        <div class="vx-grid-2 mb-3">
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-award"></i></span><div><h3 class="vx-section-title">Salary achievers (now)</h3><p class="vx-section-sub">Stages @foreach($stages as $s => $need){{ $s }}: {{ $need }}{{ !$loop->last ? ' · ' : '' }}@endforeach directs</p></div></div>
                @forelse($achievers as $a)
                    <div class="vx-kv"><span>@include('admin.veyrix.partials.member', ['u' => $users->get($a->user_id)])</span><b>Stage {{ $a->stage }} · {{ $a->directs }} directs</b></div>
                @empty
                    <div class="vx-empty"><i class="ti ti-award"></i>Nobody has reached Stage 1 ({{ $stages[1] ?? 10 }} directs) yet.</div>
                @endforelse
            </div>
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-bolt"></i></span><div><h3 class="vx-section-title">One Stroke members</h3></div></div>
                @forelse($oneStroke as $o)
                    @php $pct = $o->cap > 0 ? min(100, round($o->earned / $o->cap * 100)) : 0; @endphp
                    <div class="vx-kv">
                        <span>@include('admin.veyrix.partials.member', ['u' => $o->user])</span>
                        <b style="min-width:170px">${{ number_format($o->earned, 2) }} / ${{ number_format($o->cap, 0) }} <div class="vx-bar vx-bar-gold mt-1"><span style="width:{{ $pct }}%"></span></div></b>
                    </div>
                @empty
                    <div class="vx-empty"><i class="ti ti-bolt"></i>No One Stroke member yet.</div>
                @endforelse
            </div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-list-check"></i></span><div><h3 class="vx-section-title">Pool runs</h3></div></div>
            <div class="vx-tabs mb-3">
                <a class="vx-tab {{ $type === '' ? 'active' : '' }}" href="{{ URL::to('/') }}/admin/veyrix-royalty">All</a>
                @foreach($typeLabels as $k => $label)
                    <a class="vx-tab {{ $type === $k ? 'active' : '' }}" href="{{ URL::to('/') }}/admin/veyrix-royalty?type={{ $k }}">{{ $label }}</a>
                @endforeach
            </div>
            @if($runs->isEmpty())
                <div class="vx-empty"><i class="ti ti-list-check"></i>No pool has been closed yet.</div>
            @else
                <div class="vx-table-wrap"><table class="vx-table" style="min-width:900px">
                    <thead><tr><th>#</th><th>Pool</th><th>Period</th><th>Business</th><th>Pool</th><th>Eligible</th><th>Paid</th><th>Company</th><th></th></tr></thead>
                    <tbody>
                        @foreach($runs as $r)
                            <tr>
                                <td>{{ $r->id }}</td>
                                <td><b>{{ $typeLabels[$r->type] ?? $r->type }}</b>{{ $r->stage ? ' · Stage '.$r->stage : '' }}</td>
                                <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($r->period_start)->format('d M') }}{{ $r->period_end && $r->period_end != $r->period_start ? ' – '.\Carbon\Carbon::parse($r->period_end)->format('d M Y') : ' '.\Carbon\Carbon::parse($r->period_start)->format('Y') }}</td>
                                <td>${{ number_format($r->business, 2) }}</td>
                                <td>${{ number_format($r->pool_amount, 2) }} <small style="color:#8298B5">({{ rtrim(rtrim(number_format((float) $r->pool_percent, 2), '0'), '.') }}%)</small></td>
                                <td>{{ $r->eligible_count }}</td>
                                <td style="color:#00D99A;font-weight:700">${{ number_format($r->paid_amount, 2) }}</td>
                                <td>${{ number_format($r->company_amount, 2) }}</td>
                                <td><a class="vx-link" href="{{ URL::to('/') }}/admin/veyrix-pool-run/{{ $r->id }}">Details</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
                <div class="vx-pagination">{{ $runs->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
