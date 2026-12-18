@extends('admin.master')
@section('title', $title)

@section('extra')
@include('admin.veyrix.partials.styles')
@endsection

@php
    $typeLabels = ['' => 'All', 'direct' => 'Direct', 'level' => 'Level', 'rebirth' => 'Rebirth fund', 'company' => 'Company'];
    $qs = request()->except(['type', 'page']);
@endphp

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">
        @include('admin.veyrix.partials.flash')

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Commission Report</h2>
                <p class="vx-subtitle">Every split of every slot purchase and rebirth: direct, levels, rebirth fund and company share.</p>
            </div>
            <a href="{{ URL::to('/') }}/admin/veyrix-settings" class="btn btn-outline-info btn-sm"><i class="ti ti-adjustments"></i> Settings</a>
        </div>

        <div class="vx-stats">
            @foreach(['direct' => 'Direct', 'level' => 'Level', 'rebirth' => 'Rebirth fund', 'company' => 'Company'] as $k => $label)
                <div class="vx-stat"><span>{{ $label }}</span><b>${{ number_format((float) ($byType[$k]->t ?? 0), 2) }}</b><small>{{ (int) ($byType[$k]->c ?? 0) }} entries{{ $k === 'company' ? ' · incl. 5% fees' : '' }}</small></div>
            @endforeach
            <div class="vx-stat"><span>5% Payout Fee</span><b>${{ number_format((float) ($feeTotal ?? 0), 2) }}</b><small>Company income from members' Direct + Level</small></div>
        </div>

        <div class="vx-card">
            <div class="vx-tabs mb-3">
                @foreach($typeLabels as $t => $label)
                    <a class="vx-tab {{ $type === $t ? 'active' : '' }}" href="{{ URL::to('/') }}/admin/veyrix-commissions?{{ http_build_query(array_merge($qs, $t !== '' ? ['type' => $t] : [])) }}">{{ $label }}</a>
                @endforeach
            </div>

            <form method="get" class="vx-filters">
                @if($type !== '')<input type="hidden" name="type" value="{{ $type }}">@endif
                <div><label>Receiver</label><input type="text" name="q" value="{{ request('q') }}" class="vx-input" placeholder="System ID, ID or wallet"></div>
                <div>
                    <label>Slot</label>
                    <select name="slot" class="vx-select">
                        <option value="">All</option>
                        @foreach($slotAmounts as $n => $a)
                            <option value="{{ $n }}" @selected((string) request('slot') === (string) $n)>Slot {{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div><label>From</label><input type="date" name="from" value="{{ request('from') }}" class="vx-input"></div>
                <div><label>To</label><input type="date" name="to" value="{{ request('to') }}" class="vx-input"></div>
                <button class="btn btn-primary btn-sm"><i class="ti ti-search"></i> Filter</button>
                <a href="{{ URL::to('/') }}/admin/veyrix-commissions" class="btn btn-outline-secondary btn-sm">Clear</a>
            </form>

            @if($rows->isEmpty())
                <div class="vx-empty"><i class="ti ti-coin"></i>No commission found.</div>
            @else
                <div class="vx-table-wrap">
                    <table class="vx-table" style="min-width:960px">
                        <thead><tr><th>#</th><th>Date</th><th>Type</th><th>Receiver</th><th>From</th><th>Slot</th><th>%</th><th>Gross</th><th>5% Fee</th><th>Member got</th><th>Note</th></tr></thead>
                        <tbody>
                            @foreach($rows as $c)
                                <tr>
                                    <td>{{ $c->id }}</td>
                                    <td style="white-space:nowrap">{{ optional($c->created_at)->format('d M Y, h:i A') }}</td>
                                    <td><span class="vx-badge vx-badge-{{ in_array($c->commission_type, ['direct', 'level', 'rebirth', 'company']) ? $c->commission_type : 'company' }}">{{ $typeLabels[$c->commission_type] ?? ucfirst($c->commission_type) }}{{ $c->level ? ' L'.$c->level : '' }}</span></td>
                                    <td>@include('admin.veyrix.partials.member', ['u' => $c->receiver, 'none' => 'Company'])</td>
                                    <td>@include('admin.veyrix.partials.member', ['u' => $c->fromUser])</td>
                                    <td>Slot {{ $c->slot_number }}</td>
                                    <td>{{ rtrim(rtrim(number_format((float) $c->percent, 2), '0'), '.') }}%</td>
                                    @php $log = $c->ewalletLog; @endphp
                                    <td style="font-weight:800;color:#00D99A">${{ number_format($c->amount, 2) }}</td>
                                    @if($log)
                                        <td style="color:#FF8A8A">{{ (float) $log->admin_charge > 0 ? '-$'.number_format((float) $log->admin_charge, 2) : '$0.00' }}</td>
                                        <td style="font-weight:700;color:#fff">${{ number_format((float) $log->amount, 2) }}</td>
                                    @else
                                        <td style="color:#8298B5">—</td><td style="color:#8298B5">—</td>
                                    @endif
                                    <td style="color:#9bb5d9;max-width:260px">{{ preg_replace('/ · 5% fee .*$/u', '', (string) $c->description) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="vx-pagination">{{ $rows->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
