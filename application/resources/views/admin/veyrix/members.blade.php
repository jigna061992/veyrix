@extends('admin.master')
@section('title', 'Member Management')

@section('extra')
@include('admin.veyrix.partials.styles')
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">
        @include('admin.veyrix.partials.flash')

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Member Management</h2>
                <p class="vx-subtitle">Every registered member with slot, team and income. Click a member for full details and actions.</p>
            </div>
            <span class="vx-chip"><i class="ti ti-users"></i> {{ number_format($counts->all) }} members · {{ number_format($counts->active) }} active</span>
        </div>

        <div class="vx-card">
            <form method="get" class="vx-filters">
                <div><label>Search</label><input type="text" name="q" value="{{ $q }}" class="vx-input" placeholder="System ID, ID or wallet" style="min-width:240px"></div>
                <div>
                    <label>Status</label>
                    <select name="status" class="vx-select">
                        <option value="">All</option>
                        <option value="active" @selected($status === 'active')>Active (has a slot)</option>
                        <option value="inactive" @selected($status === 'inactive')>Inactive (registered only)</option>
                    </select>
                </div>
                <button class="btn btn-primary btn-sm"><i class="ti ti-search"></i> Filter</button>
                @if($q !== '' || $status !== '')<a href="{{ URL::to('/') }}/admin/veyrix-members" class="btn btn-outline-secondary btn-sm">Clear</a>@endif
            </form>

            @if($members->isEmpty())
                <div class="vx-empty"><i class="ti ti-users"></i>No member found.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table" style="min-width:980px">
                        <thead><tr><th>#</th><th>Member</th><th>Sponsor</th><th>Directs</th><th>Current Slot</th><th>Invested</th><th>Income</th><th>Balance</th><th>Status</th><th>Joined</th></tr></thead>
                        <tbody>
                            @foreach($members as $m)
                                <tr>
                                    <td>{{ $m->id }}</td>
                                    <td>@include('admin.veyrix.partials.member', ['u' => $m])</td>
                                    <td>@include('admin.veyrix.partials.member', ['u' => $m->referral, 'none' => 'Top'])</td>
                                    <td>{{ $m->directs }}</td>
                                    <td>{{ (int) $m->current_slot > 0 ? 'Slot '.$m->current_slot : '—' }}</td>
                                    <td>${{ number_format((float) $m->self_investment, 2) }}</td>
                                    <td style="color:#00D99A;font-weight:700">${{ number_format((float) $m->income, 2) }}</td>
                                    <td>${{ number_format((float) $m->income - (float) $m->debits, 2) }}</td>
                                    <td>
                                        @if((int) $m->current_slot > 0)
                                            <span class="vx-badge vx-badge-direct">Active</span>
                                        @else
                                            <span class="vx-badge vx-badge-off">Inactive</span>
                                        @endif
                                    </td>
                                    <td style="white-space:nowrap">{{ optional($m->created_at)->format('d M Y') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="vx-pagination">{{ $members->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
