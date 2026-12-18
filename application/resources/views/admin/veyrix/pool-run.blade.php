@extends('admin.master')
@section('title', $title)

@section('extra')
@include('admin.veyrix.partials.styles')
@endsection

@php
    $typeLabels = ['salary' => 'Weekly Salary', 'one_stroke' => 'One Stroke', 'weekly_reward' => 'Weekly Reward', 'lottery' => 'Weekly Lottery'];
    $start = \Carbon\Carbon::parse($run->period_start);
    $end = $run->period_end ? \Carbon\Carbon::parse($run->period_end) : $start;
@endphp

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">
        @include('admin.veyrix.partials.flash')

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">{{ $typeLabels[$run->type] ?? $run->type }}{{ $run->stage ? ' · Stage '.$run->stage : '' }}</h2>
                <p class="vx-subtitle">Run #{{ $run->id }} · {{ $start->format('d M Y') }}{{ $end->ne($start) ? ' – '.$end->format('d M Y') : '' }} · closed {{ optional($run->created_at)->format('d M Y, h:i A') }}</p>
            </div>
            <a href="{{ URL::to('/') }}/admin/veyrix-royalty?type={{ $run->type }}" class="btn btn-outline-secondary btn-sm"><i class="ti ti-arrow-left"></i> Pool runs</a>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>Business</span><b>${{ number_format($run->business, 2) }}</b><small>Period turnover</small></div>
            <div class="vx-stat"><span>Pool</span><b>${{ number_format($run->pool_amount, 2) }}</b><small>{{ rtrim(rtrim(number_format((float) $run->pool_percent, 2), '0'), '.') }}% of business</small></div>
            <div class="vx-stat"><span>Paid</span><b>${{ number_format($run->paid_amount, 2) }}</b><small>{{ $payouts->count() }} of {{ $run->eligible_count }} eligible</small></div>
            <div class="vx-stat"><span>To company</span><b>${{ number_format($run->company_amount, 2) }}</b><small>Unpaid part of the pool</small></div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-users"></i></span><div><h3 class="vx-section-title">Payouts</h3></div></div>
            @if($payouts->isEmpty())
                <div class="vx-empty"><i class="ti ti-users"></i>Nobody was eligible — the whole pool went to the company.</div>
            @else
                <div class="vx-table-wrap"><table class="vx-table">
                    <thead><tr>@if($run->type === 'weekly_reward')<th>Rank</th>@endif<th>Member</th><th>Amount</th><th>Note</th></tr></thead>
                    <tbody>
                        @foreach($payouts as $p)
                            <tr>
                                @if($run->type === 'weekly_reward')<td><span class="vx-badge vx-badge-win">#{{ $p->rank }}</span></td>@endif
                                <td>@include('admin.veyrix.partials.member', ['u' => $p->user])</td>
                                <td style="font-weight:800;color:#00D99A">${{ number_format($p->amount, 2) }}</td>
                                <td style="color:#9bb5d9">{{ $p->description }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr>@if($run->type === 'weekly_reward')<td></td>@endif<td>Total</td><td>${{ number_format($payouts->sum('amount'), 2) }}</td><td></td></tr></tfoot>
                </table></div>
            @endif
        </div>
    </div>
</div>
@endsection
