@extends('admin.master')
@section('title', $title)

@section('extra')
@include('admin.veyrix.partials.styles')
@endsection

@php
    $sum = fn ($k) => array_sum(array_map(fn ($s) => $s->$k, $stats));
@endphp

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">
        @include('admin.veyrix.partials.flash')

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Slot Management</h2>
                <p class="vx-subtitle">{{ count($stats) }} slots · {{ $tree['width'] ?? 2 }}×{{ $tree['depth'] ?? 4 }} tree ({{ $capacity }} positions per ID). Slot {{ $openEnd }} is open-end.</p>
            </div>
            <a href="{{ URL::to('/') }}/admin/veyrix-tree" class="btn btn-primary btn-sm"><i class="ti ti-binary-tree"></i> Tree Viewer</a>
        </div>

        <div class="vx-stats">
            <div class="vx-stat"><span>Slot purchases</span><b>{{ number_format($sum('purchases')) }}</b><small>${{ number_format($sum('paid'), 2) }} paid</small></div>
            <div class="vx-stat"><span>IDs in trees</span><b>{{ number_format($sum('ids')) }}</b><small>{{ number_format($sum('rebirths')) }} rebirth IDs</small></div>
            <div class="vx-stat"><span>Active trees</span><b>{{ number_format($sum('active_trees')) }}</b><small>{{ number_format($sum('completed_trees')) }} completed</small></div>
            <div class="vx-stat"><span>Total business</span><b>${{ number_format($sum('business'), 2) }}</b><small>Paid + rebirth IDs</small></div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head">
                <span class="vx-section-icon"><i class="ti ti-layout-grid"></i></span>
                <div><h3 class="vx-section-title">Slots</h3><p class="vx-section-sub">Prices come from config/veyrix.php (slots). Click a row to see its purchases.</p></div>
            </div>
            <div class="vx-table-wrap">
                <table class="vx-table" style="min-width:860px">
                    <thead><tr><th>Slot</th><th>Price</th><th>Holders</th><th>Purchases</th><th>Paid</th><th>IDs</th><th>Rebirth IDs</th><th>Active / Completed trees</th><th>Business</th><th></th></tr></thead>
                    <tbody>
                        @foreach($stats as $s)
                            <tr>
                                <td><b>Slot {{ $s->slot }}</b></td>
                                <td>${{ number_format($s->amount, 0) }}</td>
                                <td>{{ $s->holders }}</td>
                                <td>{{ $s->purchases }}</td>
                                <td>${{ number_format($s->paid, 2) }}</td>
                                <td>{{ $s->ids }}</td>
                                <td>{{ $s->rebirths }}</td>
                                <td>{{ $s->active_trees }} / {{ $s->completed_trees }}</td>
                                <td style="color:#00D99A;font-weight:700">${{ number_format($s->business, 2) }}</td>
                                <td><a class="vx-link" href="{{ URL::to('/') }}/admin/veyrix-purchases?slot={{ $s->slot }}">Purchases</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td>Total</td><td></td><td></td><td>{{ $sum('purchases') }}</td><td>${{ number_format($sum('paid'), 2) }}</td><td>{{ $sum('ids') }}</td><td>{{ $sum('rebirths') }}</td><td>{{ $sum('active_trees') }} / {{ $sum('completed_trees') }}</td><td>${{ number_format($sum('business'), 2) }}</td><td></td></tr></tfoot>
                </table>
            </div>
        </div>

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-info-circle"></i></span><div><h3 class="vx-section-title">How a slot ID works</h3></div></div>
            <div class="vx-kv"><span>Buy order</span><b>Sequential — Slot N needs Slot N-1</b></div>
            <div class="vx-kv"><span>Direct commission</span><b>{{ config('veyrix.direct_percent') }}% to the sponsor</b></div>
            <div class="vx-kv"><span>Level commission</span><b>@foreach((array) config('veyrix.level_percents') as $l => $p)L{{ $l }} {{ $p }}%{{ !$loop->last ? ' · ' : '' }}@endforeach</b></div>
            <div class="vx-kv"><span>Rebirth</span><b>Level {{ config('veyrix.rebirth.level', 4) }} positions {{ config('veyrix.rebirth.from_position', 12) }}–{{ 2 ** (int) ($tree['depth'] ?? 4) }} fund a new ID</b></div>
            <div class="vx-kv"><span>Change percentages</span><b><a class="vx-link" href="{{ URL::to('/') }}/admin/veyrix-settings">Commission Settings</a></b></div>
        </div>
    </div>
</div>
@endsection
