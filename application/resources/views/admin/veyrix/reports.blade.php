@extends('admin.master')
@section('title', $title)

@section('extra')
@include('admin.veyrix.partials.styles')
@endsection

@php
    $typeLabels = ['direct' => 'Direct', 'level' => 'Level', 'salary' => 'Weekly Salary', 'one_stroke' => 'One Stroke', 'weekly_reward' => 'Weekly Reward', 'lottery' => 'Weekly Lottery'];
    $incomeTotal = 0;
    foreach ($types as $k => $code) { $incomeTotal += (float) ($incomeByType[$code] ?? 0); }
    $max = max(1, max(array_column($daily, 'amount') ?: [0]));
    $n = max(1, count($daily));
    $w = 100 / $n;
    $actionLabels = ['mock_credit' => 'Added demo USDT', 'activate_slot' => 'Manual slot activation', 'close_week' => 'Closed week', 'close_day' => 'Closed day', 'settings' => 'Changed settings', 'settings_reset' => 'Reset settings'];
@endphp

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">
        @include('admin.veyrix.partials.flash')

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Reports</h2>
                <p class="vx-subtitle">{{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</p>
            </div>
            <form method="get" class="vx-filters" style="margin:0">
                <div><label>From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="vx-input"></div>
                <div><label>To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="vx-input"></div>
                <button class="btn btn-primary btn-sm"><i class="ti ti-refresh"></i> Show</button>
            </form>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>Business</span><b>${{ number_format($business, 2) }}</b><small>Slot IDs created</small></div>
            <div class="vx-stat"><span>Income paid</span><b>${{ number_format($incomeTotal, 2) }}</b><small>All Veyrix incomes</small></div>
            <div class="vx-stat"><span>Company income</span><b>${{ number_format($company->total, 2) }}</b><small>Share + unpaid pools + fees</small></div>
            <div class="vx-stat"><span>New members</span><b>{{ number_format($joined) }}</b><small>Withdrawn ${{ number_format($withdrawn, 2) }}</small></div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-chart-bar"></i></span><div><h3 class="vx-section-title">Daily business</h3><p class="vx-section-sub">{{ count($daily) }} day(s){{ count($daily) >= 92 ? ' (last 92 shown)' : '' }} · peak ${{ number_format($max, 2) }}</p></div></div>
            <svg class="vx-chart" viewBox="0 0 100 50" preserveAspectRatio="none" role="img" aria-label="Daily business">
                <defs><linearGradient id="vxBarGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#00D9FF"/><stop offset="1" stop-color="#087BFF"/></linearGradient></defs>
                @foreach($daily as $i => $d)
                    @php $h = $d['amount'] > 0 ? max(.6, $d['amount'] / $max * 46) : 0; @endphp
                    <rect class="bar" x="{{ $i * $w + $w * .15 }}" y="{{ 48 - $h }}" width="{{ $w * .7 }}" height="{{ $h }}" rx=".4"><title>{{ $d['date'] }}: ${{ number_format($d['amount'], 2) }} ({{ $d['ids'] }} IDs)</title></rect>
                @endforeach
                <line x1="0" y1="48" x2="100" y2="48" stroke="rgba(56,189,248,.35)" stroke-width=".2"/>
            </svg>
            <div class="d-flex justify-content-between" style="color:#8298B5;font-size:.72rem">
                <span>{{ $daily[0]['label'] ?? '' }}</span><span>{{ $daily[intdiv(count($daily), 2)]['label'] ?? '' }}</span><span>{{ end($daily)['label'] ?? '' }}</span>
            </div>
        </div>

        <div class="vx-grid-2 mb-3">
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-coin"></i></span><div><h3 class="vx-section-title">Income by type</h3></div></div>
                @foreach($types as $k => $code)
                    @php $v = (float) ($incomeByType[$code] ?? 0); $pct = $incomeTotal > 0 ? round($v / $incomeTotal * 100) : 0; @endphp
                    <div class="mb-2">
                        <div class="vx-kv" style="border:0;padding-bottom:.2rem"><span>{{ $typeLabels[$k] ?? $k }}</span><b>${{ number_format($v, 2) }} <small style="color:#8298B5">{{ $pct }}%</small></b></div>
                        <div class="vx-bar"><span style="width:{{ $pct }}%"></span></div>
                    </div>
                @endforeach
            </div>
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-building-bank"></i></span><div><h3 class="vx-section-title">Company income</h3></div></div>
                <div class="vx-kv"><span>Company share of slots</span><b>${{ number_format($company->slot_share, 2) }}</b></div>
                <div class="vx-kv"><span>Unpaid pool money</span><b>${{ number_format($company->pool_left, 2) }}</b></div>
                <div class="vx-kv"><span>5% payout fees (from members' income)</span><b>${{ number_format($company->payout_fee ?? 0, 2) }}</b></div>
                <div class="vx-kv"><span>Withdrawal fees</span><b>${{ number_format($company->withdraw_fee, 2) }}</b></div>
                <div class="vx-kv"><span><b style="color:#fff">Total</b></span><b style="color:#00D99A">${{ number_format($company->total, 2) }}</b></div>
            </div>
        </div>

        <div class="vx-grid-2 mb-3">
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-trophy"></i></span><div><h3 class="vx-section-title">Top earners</h3><p class="vx-section-sub">All time</p></div></div>
                @forelse($topEarners as $i => $r)
                    <div class="vx-kv"><span>{{ $i + 1 }}. @include('admin.veyrix.partials.member', ['u' => $r->user])</span><b>${{ number_format($r->t, 2) }}</b></div>
                @empty
                    <div class="vx-empty"><i class="ti ti-trophy"></i>No income yet.</div>
                @endforelse
            </div>
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-users"></i></span><div><h3 class="vx-section-title">Top sponsors</h3><p class="vx-section-sub">Directs who own a slot</p></div></div>
                @forelse($topSponsors as $i => $r)
                    <div class="vx-kv"><span>{{ $i + 1 }}. @include('admin.veyrix.partials.member', ['u' => $r->user])</span><b>{{ $r->c }} directs</b></div>
                @empty
                    <div class="vx-empty"><i class="ti ti-users"></i>No sponsor yet.</div>
                @endforelse
            </div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-history"></i></span><div><h3 class="vx-section-title">Admin activity</h3><p class="vx-section-sub">Last 30 actions</p></div></div>
            @if($logs->isEmpty())
                <div class="vx-empty"><i class="ti ti-history"></i>No admin action yet.</div>
            @else
                <div class="vx-table-wrap"><table class="vx-table">
                    <thead><tr><th>Date</th><th>Admin</th><th>Action</th><th>Member</th><th>Details</th></tr></thead>
                    <tbody>
                        @foreach($logs as $l)
                            <tr>
                                <td style="white-space:nowrap">{{ optional($l->created_at)->format('d M Y, h:i A') }}</td>
                                <td>#{{ $l->admin_id }}</td>
                                <td>{{ $actionLabels[$l->action] ?? str_replace('_', ' ', $l->action) }}</td>
                                <td>@include('admin.veyrix.partials.member', ['u' => $l->user])</td>
                                <td style="color:#9bb5d9">{{ $l->details }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>
    </div>
</div>
@endsection
