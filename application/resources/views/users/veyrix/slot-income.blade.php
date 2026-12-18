@extends('users.master')

@section('extra')
@include('users.veyrix.partials.styles')
<style>
    .vx-totals { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .7rem; margin-bottom: 1rem; }
    .vx-total { padding: 1rem; border-radius: 14px; border: 1px solid rgba(56, 189, 248, .25); background: linear-gradient(150deg, #0b2865, #061747 70%); }
    .vx-total span { display: block; color: #9bb5d9; font-size: .74rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }
    .vx-total b { display: block; color: #fff; font-size: 1.5rem; font-weight: 800; margin-top: .2rem; }
    .vx-total small { color: #8298B5; font-size: .7rem; }
    @media (max-width: 1199.98px) { .vx-totals { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 767.98px) { .vx-totals { grid-template-columns: repeat(2, minmax(0, 1fr)); } .vx-total b { font-size: 1.25rem; } }
</style>
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">{{ $pageTitle ?? 'Slot Income' }}</h2>
                <p class="vx-subtitle">{{ $pageSub ?? '' }}</p>
            </div>
            <span class="vx-chip"><i class="ti ti-database"></i> {{ $rows->total() }} Records</span>
        </div>

        <div class="vx-tabs mb-3">
            @foreach(['' => 'All', 'direct' => 'Direct', 'level' => 'Level', 'rebirth' => 'Rebirth Fund'] as $t => $label)
                <a href="{{ URL::to('/') }}/slot-income{{ $t !== '' ? '?type='.$t : '' }}" class="vx-tab {{ ($type ?? '') === $t ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <div class="vx-totals">
            <div class="vx-total"><span>Direct Commission</span><b>${{ number_format($totals['direct'], 2) }}</b><small>40% of directs' slots</small></div>
            <div class="vx-total"><span>Level Commission</span><b>${{ number_format($totals['level'], 2) }}</b><small>From your tree, Level 1–4</small></div>
            <div class="vx-total"><span>5% Fee to Company</span><b style="color:#FF8A8A">-${{ number_format($totals['fee'], 2) }}</b><small>5% of every payout (gross ${{ number_format($totals['total_cash'], 2) }})</small></div>
            <div class="vx-total"><span>Total Received</span><b style="color:#00D99A">${{ number_format($totals['received'], 2) }}</b><small>Direct + Level after 5% fee</small></div>
            <div class="vx-total"><span>Used for Rebirth</span><b>${{ number_format($totals['rebirth_fund'], 2) }}</b><small>Level 4 last 5 IDs × 20%</small></div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-history"></i></span>
                <div>
                    <h3 class="vx-section-title">Commission History</h3>
                    <p class="vx-section-sub">Every commission credited to you, newest first.</p>
                </div>
            </div>

            @if($rows->isEmpty())
                <div class="vx-empty"><i class="ti ti-coin"></i>No commission yet.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead>
                            <tr><th>Date</th><th>Type</th><th>From</th><th>Slot</th><th>Rate</th><th>Gross</th><th>5% Fee</th><th>Received</th><th>Details</th></tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr>
                                    <td style="white-space:nowrap">{{ optional($row->created_at)->format('d M Y, h:i A') }}</td>
                                    <td>
                                        @if($row->commission_type === 'direct')
                                            <span class="vx-badge vx-badge-direct">Direct</span>
                                        @elseif($row->commission_type === 'level')
                                            <span class="vx-badge vx-badge-level">Level {{ $row->level }}</span>
                                        @else
                                            <span class="vx-badge vx-badge-rebirth">Rebirth L{{ $row->level }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $row->fromUser ? ($row->fromUser->system_id ? 'ID '.$row->fromUser->system_id : obscureAddress(explode('-', (string) $row->fromUser->username)[0])) : '—' }}</td>
                                    <td>Slot {{ $row->slot_number }}</td>
                                    <td>{{ rtrim(rtrim(number_format($row->percent, 3), '0'), '.') }}%</td>
                                    @php
                                        $log = $row->ewalletLog;
                                        $fee = $log ? (float) $log->admin_charge : 0.0;
                                        $net = $log ? (float) $log->amount : (float) $row->amount;
                                    @endphp
                                    <td style="color:#fff">${{ number_format($row->amount, 2) }}</td>
                                    @if($row->commission_type === 'rebirth')
                                        <td style="color:#8298B5">—</td>
                                        <td style="font-weight:800;color:#FFB547">${{ number_format($row->amount, 2) }}<br><small style="color:#8298B5;font-weight:600">to rebirth fund</small></td>
                                    @else
                                        <td style="color:#FF8A8A">{{ $fee > 0 ? '-$'.number_format($fee, 2) : '$0.00' }}</td>
                                        <td style="font-weight:800;color:#00D99A">${{ number_format($net, 2) }}</td>
                                    @endif
                                    <td style="min-width:240px;color:#9bb5d9">{{ preg_replace('/ · 5% fee .*$/u', '', (string) $row->description) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $rows->links() }}</div>
            @endif
        </div>

    </div>
</div>
@endsection
