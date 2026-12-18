@extends('admin.master')
@section('title', $title)

@php
    $wallet = explode('-', (string) $member->username)[0];
    $next = (int) $progress['next_slot'];
    $poolLabels = ['salary' => 'Weekly Salary', 'one_stroke' => 'One Stroke', 'weekly_reward' => 'Weekly Reward', 'lottery' => 'Weekly Lottery'];
@endphp

@section('extra')
@include('admin.veyrix.partials.styles')
<style>
    .vx-slot-dots { display: flex; flex-wrap: wrap; gap: .35rem; }
    .vx-slot-dot { min-width: 44px; text-align: center; padding: .3rem .4rem; border-radius: 9px; font-size: .72rem; font-weight: 800; border: 1px solid rgba(130, 152, 181, .3); color: #8298B5; }
    .vx-slot-dot.on { border-color: rgba(0, 217, 154, .5); color: #00D99A; background: rgba(0, 217, 154, .1); }
    .vx-slot-dot.next { border-color: rgba(0, 217, 255, .6); color: #00D9FF; }
</style>
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">
        @include('admin.veyrix.partials.flash')

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Member ID {{ $member->system_id ?: $member->id }}</h2>
                <p class="vx-subtitle" style="word-break:break-all">{{ $wallet }} · joined {{ optional($member->created_at)->format('d M Y, h:i A') }}</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ URL::to('/') }}/admin/veyrix-members" class="btn btn-outline-secondary btn-sm"><i class="ti ti-arrow-left"></i> Members</a>
                <a href="{{ URL::to('/') }}/admin/edit-{{ $member->id }}-profile" class="btn btn-outline-secondary btn-sm"><i class="ti ti-edit"></i> Edit profile</a>
                <button type="button" class="btn btn-outline-info btn-sm" id="vxLoginAs" data-id="{{ $member->id }}"><i class="ti ti-login"></i> Login as member</button>
            </div>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>Status</span><b style="color:{{ $progress['current_slot'] > 0 ? '#00D99A' : '#FF8494' }}">{{ $progress['current_slot'] > 0 ? 'Active' : 'Inactive' }}</b><small>Slot {{ $progress['current_slot'] }} / {{ count($progress['slots']) }}</small></div>
            <div class="vx-stat"><span>Directs</span><b>{{ $directs->count() }}</b><small>{{ $activeDirects }} with a slot</small></div>
            <div class="vx-stat"><span>Total Income</span><b>${{ number_format($incomeTotal, 2) }}</b><small>Balance ${{ number_format($balance, 2) }}</small></div>
            <div class="vx-stat"><span>Invested</span><b>${{ number_format($purchases->sum('amount'), 2) }}</b><small>{{ $purchases->count() }} purchase(s)</small></div>
        </div>

        <div class="vx-grid-2 mb-3">
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-id"></i></span><div><h3 class="vx-section-title">Profile</h3></div></div>
                <div class="vx-kv"><span>Internal ID</span><b>{{ $member->id }}</b></div>
                <div class="vx-kv"><span>System ID</span><b>{{ $member->system_id ?: '—' }}</b></div>
                <div class="vx-kv"><span>Wallet</span><b style="word-break:break-all">{{ $wallet }}</b></div>
                <div class="vx-kv"><span>Sponsor</span><b>@include('admin.veyrix.partials.member', ['u' => $member->referral, 'none' => 'Top (no sponsor)'])</b></div>
                <div class="vx-kv"><span>Upline chain</span><b>{{ $member->referral_uplines ?: '—' }}</b></div>
                <div class="vx-kv"><span>Activated on</span><b>{{ $member->activation_date ? \Carbon\Carbon::parse($member->activation_date)->format('d M Y, h:i A') : '—' }}</b></div>
                <div class="vx-kv"><span>One Stroke</span><b>{{ $oneStroke ? '$'.number_format($oneStroke->earned, 2).' / $'.number_format($oneStroke->cap, 2).' ('.$oneStroke->status.')' : 'No' }}</b></div>
                @if($demoMode)<div class="vx-kv"><span>Demo wallet</span><b>{{ number_format($mockBalance, 2) }} Mock USDT</b></div>@endif
            </div>

            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-coin"></i></span><div><h3 class="vx-section-title">Income</h3></div></div>
                <div class="vx-kv"><span>Direct Commission</span><b>${{ number_format($income['direct'], 2) }}</b></div>
                <div class="vx-kv"><span>Level Commission</span><b>${{ number_format($income['level'], 2) }}</b></div>
                @foreach($poolLabels as $k => $label)
                    <div class="vx-kv"><span>{{ $label }}</span><b>${{ number_format($poolTotals[$k] ?? 0, 2) }}</b></div>
                @endforeach
                <div class="vx-kv"><span>Rebirth fund used</span><b style="color:#FFB547">${{ number_format($income['rebirth_fund'], 2) }}</b></div>
                <div class="vx-kv"><span>Withdrawn</span><b>${{ number_format($withdrawals->sum('amount'), 2) }}</b></div>
            </div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-layout-grid"></i></span>
                <div><h3 class="vx-section-title">Slots</h3><p class="vx-section-sub">Green = active. Click to open the tree.</p></div>
            </div>
            <div class="vx-slot-dots mb-3">
                @foreach($progress['slots'] as $s)
                    @if($s->state === 'purchased')
                        <a class="vx-slot-dot on" href="{{ URL::to('/') }}/admin/veyrix-tree?member={{ $member->id }}&slot={{ $s->slot_number }}" title="${{ number_format($s->amount, 0) }} · {{ $s->filled }}/30 · {{ $s->rebirths }} rebirth">S{{ $s->slot_number }}</a>
                    @else
                        <span class="vx-slot-dot {{ $s->state === 'ready' ? 'next' : '' }}" title="${{ number_format($s->amount, 0) }}">S{{ $s->slot_number }}</span>
                    @endif
                @endforeach
            </div>

            @if($demoMode)
                <div class="vx-grid-2">
                    <form method="post" action="{{ URL::to('/') }}/admin/veyrix-member/{{ $member->id }}/activate-slot" onsubmit="return confirm('Activate Slot {{ $next }} for this member? The admin pays — commissions are paid to the uplines as usual.')">
                        @csrf
                        <label style="color:#9bb5d9;font-size:.75rem;font-weight:800;text-transform:uppercase">Manual activation (demo)</label>
                        <p style="color:#9bb5d9;font-size:.8rem" class="mb-2">Activates the member's next slot. The admin pays the price; tree placement and commissions run as normal.</p>
                        <button class="btn btn-primary btn-sm" @disabled($next <= 0)><i class="ti ti-bolt"></i> {{ $next > 0 ? 'Activate Slot '.$next.' ($'.number_format($progress['next_slot_amount'], 0).')' : 'All slots active' }}</button>
                    </form>
                    <form method="post" action="{{ URL::to('/') }}/admin/veyrix-member/{{ $member->id }}/credit-mock">
                        @csrf
                        <label style="color:#9bb5d9;font-size:.75rem;font-weight:800;text-transform:uppercase">Add demo USDT</label>
                        <div class="d-flex flex-wrap gap-2 mt-1">
                            <input type="number" name="amount" min="0.01" step="0.01" class="vx-input" placeholder="Amount" required style="max-width:140px">
                            <input type="text" name="note" maxlength="120" class="vx-input" placeholder="Note (optional)">
                            <button class="btn btn-outline-info btn-sm"><i class="ti ti-droplet"></i> Add</button>
                        </div>
                    </form>
                </div>
            @endif
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-receipt"></i></span><div><h3 class="vx-section-title">Slot purchases</h3></div></div>
            @if($purchases->isEmpty())
                <div class="vx-empty"><i class="ti ti-receipt"></i>No purchase.</div>
            @else
                <div class="vx-table-wrap"><table class="vx-table">
                    <thead><tr><th>Date</th><th>Slot</th><th>Amount</th><th>Mode</th><th>Transaction</th></tr></thead>
                    <tbody>
                        @foreach($purchases as $p)
                            <tr>
                                <td style="white-space:nowrap">{{ optional($p->created_at)->format('d M Y, h:i A') }}</td>
                                <td>Slot {{ $p->slot_number }}</td>
                                <td>${{ number_format($p->amount, 2) }}</td>
                                <td><span class="vx-badge vx-badge-company">{{ ucfirst($p->payment_mode) }}</span></td>
                                <td style="color:#9bb5d9">{{ substr($p->tx_hash, 0, 12) }}…{{ substr($p->tx_hash, -6) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-users"></i></span><div><h3 class="vx-section-title">Direct referrals ({{ $directs->count() }})</h3></div></div>
            @if($directs->isEmpty())
                <div class="vx-empty"><i class="ti ti-users"></i>No direct referral.</div>
            @else
                <div class="vx-table-wrap"><table class="vx-table">
                    <thead><tr><th>Member</th><th>Current Slot</th><th>Joined</th></tr></thead>
                    <tbody>
                        @foreach($directs as $d)
                            <tr>
                                <td>@include('admin.veyrix.partials.member', ['u' => $d])</td>
                                <td>{!! (int) $d->current_slot > 0 ? 'Slot '.(int) $d->current_slot : '<span class="vx-badge vx-badge-off">Inactive</span>' !!}</td>
                                <td>{{ optional($d->created_at)->format('d M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-coin"></i></span><div><h3 class="vx-section-title">Latest commissions</h3><p class="vx-section-sub">Last 30</p></div></div>
            @if($commissions->isEmpty())
                <div class="vx-empty"><i class="ti ti-coin"></i>No commission.</div>
            @else
                <div class="vx-table-wrap"><table class="vx-table">
                    <thead><tr><th>Date</th><th>Type</th><th>From</th><th>Slot</th><th>Amount</th></tr></thead>
                    <tbody>
                        @foreach($commissions as $c)
                            <tr>
                                <td style="white-space:nowrap">{{ optional($c->created_at)->format('d M Y, h:i A') }}</td>
                                <td><span class="vx-badge vx-badge-{{ $c->commission_type === 'direct' ? 'direct' : ($c->commission_type === 'level' ? 'level' : 'rebirth') }}">{{ ucfirst($c->commission_type) }}{{ $c->level ? ' L'.$c->level : '' }}</span></td>
                                <td>@include('admin.veyrix.partials.member', ['u' => $c->fromUser])</td>
                                <td>Slot {{ $c->slot_number }}</td>
                                <td style="font-weight:800;color:#00D99A">${{ number_format($c->amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        <div class="vx-grid-2 mb-3">
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-trophy"></i></span><div><h3 class="vx-section-title">Pool payouts</h3></div></div>
                @forelse($payouts as $p)
                    <div class="vx-kv"><span>{{ $poolLabels[$p->type] ?? $p->type }}{{ $p->stage ? ' · Stage '.$p->stage : '' }}{{ $p->rank ? ' · #'.$p->rank : '' }} <small style="color:#8298B5">{{ optional(optional($p->run)->period_start)->format('d M Y') }}</small></span><b>${{ number_format($p->amount, 2) }}</b></div>
                @empty
                    <div class="vx-empty"><i class="ti ti-trophy"></i>No pool payout.</div>
                @endforelse
            </div>
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-arrow-down-circle"></i></span><div><h3 class="vx-section-title">Withdrawals</h3></div></div>
                @forelse($withdrawals as $w)
                    <div class="vx-kv"><span>{{ optional($w->created_at)->format('d M Y, h:i A') }}</span><b>${{ number_format($w->amount, 2) }} → ${{ number_format($w->net_amount, 2) }}</b></div>
                @empty
                    <div class="vx-empty"><i class="ti ti-arrow-down-circle"></i>No withdrawal.</div>
                @endforelse
            </div>
        </div>

        <div class="vx-grid-2">
            @if($demoMode)
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-wallet"></i></span><div><h3 class="vx-section-title">Demo wallet (last 20)</h3></div></div>
                @forelse($ledger as $l)
                    <div class="vx-kv"><span>{{ optional($l->created_at)->format('d M, h:i A') }} · {{ $l->description }}</span><b style="color:{{ $l->direction === 'credit' ? '#00D99A' : '#FF8494' }}">{{ $l->direction === 'credit' ? '+' : '−' }}{{ number_format($l->amount, 2) }}</b></div>
                @empty
                    <div class="vx-empty"><i class="ti ti-wallet"></i>No movement.</div>
                @endforelse
            </div>
            @endif
            <div class="vx-card">
                <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-history"></i></span><div><h3 class="vx-section-title">Admin actions on this member</h3></div></div>
                @forelse($logs as $l)
                    <div class="vx-kv"><span>{{ optional($l->created_at)->format('d M Y, h:i A') }} · {{ str_replace('_', ' ', $l->action) }}</span><b style="font-weight:600">{{ $l->details }}</b></div>
                @empty
                    <div class="vx-empty"><i class="ti ti-history"></i>No admin action yet.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection

@section('jscontent')
<script>
    // Uses the existing admin "login as member" endpoint (MemberController@backLogin), then opens the member dashboard.
    document.getElementById('vxLoginAs').addEventListener('click', function () {
        var id = this.getAttribute('data-id');
        var body = new URLSearchParams({ _token: document.getElementById('token').value, id: id });
        fetch('{{ URL::to('/') }}/admin/process-back-login', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' }, body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res && res.success) { window.open('{{ URL::to('/') }}/dashboard', '_blank'); }
                else { alert('Could not log in as this member (' + ((res && res.error_code) || 'error') + ').'); }
            })
            .catch(function () { alert('Network error.'); });
    });
</script>
@endsection
