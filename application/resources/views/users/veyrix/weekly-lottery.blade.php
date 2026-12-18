@extends('users.master')

@php $fmtPct = fn ($p) => rtrim(rtrim(number_format($p, 2), '0'), '.'); @endphp

@section('extra')
@include('users.veyrix.partials.styles')
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Weekly Lottery</h2>
                <p class="vx-subtitle">Hold both the ${{ number_format($slotAmounts[$requiredSlots[0]] ?? 10, 0) }} and ${{ number_format($slotAmounts[$requiredSlots[1]] ?? 20, 0) }} slots to enter. One winner takes the whole {{ $fmtPct($percent) }}% pool every week.</p>
            </div>
            <span class="vx-chip"><i class="ti ti-ticket"></i> {{ $summary->lottery_eligible ? 'Entered' : 'Not entered' }}</span>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>Status</span><b style="color:{{ $summary->lottery_eligible ? '#00D99A' : '#FF8494' }}">{{ $summary->lottery_eligible ? 'Entered' : 'Not entered' }}</b><small>Slots {{ implode(' + ', $requiredSlots) }} needed</small></div>
            <div class="vx-stat"><span>Lottery Pool</span><b>${{ number_format($summary->lottery_pool, 2) }}</b><small>{{ $fmtPct($percent) }}% of ${{ number_format($week->business, 2) }} so far</small></div>
            <div class="vx-stat"><span>Entries</span><b>{{ $entries }}</b><small>Your chance: {{ $summary->lottery_eligible && $entries > 0 ? '1 in '.$entries : '—' }}</small></div>
            <div class="vx-stat"><span>Total Won</span><b>${{ number_format($summary->lottery_won, 2) }}</b><small>{{ $myWins->count() }} win(s)</small></div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-info-circle"></i></span>
                <div>
                    <h3 class="vx-section-title">Rules</h3>
                    <p class="vx-section-sub">Draw: {{ $week->end->format('l d M Y, h:i A') }} (end of the week)</p>
                </div>
            </div>
            <ul class="vx-info">
                <li><i class="ti ti-point-filled"></i><span>Entry: you own Slot {{ $requiredSlots[0] }} (${{ number_format($slotAmounts[$requiredSlots[0]] ?? 10, 0) }}) and Slot {{ $requiredSlots[1] }} (${{ number_format($slotAmounts[$requiredSlots[1]] ?? 20, 0) }}). One entry per member.</span></li>
                <li><i class="ti ti-point-filled"></i><span>Pool: {{ $fmtPct($percent) }}% of the weekly business (all slot IDs created Monday–Sunday).</span></li>
                <li><i class="ti ti-point-filled"></i><span>One random winner gets the whole pool, paid to the income wallet.</span></li>
            </ul>
            @unless($summary->lottery_eligible)
                <div class="vx-note mt-3"><i class="ti ti-alert-triangle"></i> Activate Slot {{ $requiredSlots[0] }} and Slot {{ $requiredSlots[1] }} from <a class="vx-link" href="{{ URL::to('/') }}/buy-robo">Activate Slot</a> to enter.</div>
            @endunless
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-list-numbers"></i></span>
                <div><h3 class="vx-section-title">Past draws</h3></div>
            </div>
            @if($results->isEmpty())
                <div class="vx-empty"><i class="ti ti-ticket"></i>No draw has been held yet.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table">
                        <thead><tr><th>Week</th><th>Business</th><th>Entries</th><th>Pool</th><th>Winner</th></tr></thead>
                        <tbody>
                            @foreach($results as $r)
                                @php $p = $r->payouts->first(); @endphp
                                <tr>
                                    <td style="white-space:nowrap">{{ $r->period_start->format('d M') }} – {{ $r->period_end->format('d M Y') }}</td>
                                    <td>${{ number_format($r->business, 2) }}</td>
                                    <td>{{ $r->eligible_count }}</td>
                                    <td>${{ number_format($r->pool_amount, 2) }}</td>
                                    <td>
                                        @if($p)
                                            <span class="vx-badge {{ (int) $p->user_id === (int) auth()->id() ? 'vx-badge-win' : 'vx-badge-level' }}">ID {{ $p->user->system_id ?? '—' }}{{ (int) $p->user_id === (int) auth()->id() ? ' (You)' : '' }}</span>
                                        @else
                                            <span style="color:#9bb5d9">No entries</span>
                                        @endif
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
