@extends('admin.master')
@section('title', $title)

@section('extra')
@include('admin.veyrix.partials.styles')
<style>
    .vx-set-row { display: grid; grid-template-columns: minmax(0, 1fr) 150px; gap: .6rem; align-items: center; padding: .55rem 0; border-bottom: 1px solid rgba(56, 189, 248, .1); }
    .vx-set-row:last-child { border-bottom: 0; }
    .vx-set-row label { color: #DCE8F7; font-weight: 700; font-size: .86rem; margin: 0; }
    .vx-set-row small { display: block; color: #8298B5; font-size: .72rem; font-weight: 500; }
    .vx-set-row .vx-input { min-width: 0; width: 100%; text-align: right; }
    .vx-set-row.changed label { color: #FFB547; }
    .vx-unit { color: #8298B5; font-size: .75rem; }
</style>
@endsection

@section('content')
<div class="pc-container">
    <div class="pc-content vx-page">
        @include('admin.veyrix.partials.flash')

        <div class="vx-heading">
            <div>
                <h2 class="vx-title">Commission Settings</h2>
                @if(!empty($chainMode))
                    <p class="vx-subtitle">Read only: in chain mode the VeyrixCore smart contract pays everything with fixed percentages. Nobody (not even admin) can change them.</p>
                @else
                    <p class="vx-subtitle">Change percentages and limits. New values apply to purchases and pool closings made after saving. Orange = changed from the default.</p>
                @endif
            </div>
            <span class="vx-chip"><i class="ti ti-flask"></i> Module {{ $enabled ? 'ON' : 'OFF' }} · {{ ucfirst($mode) }} mode</span>
        </div>

        @if(!empty($chainMode))
            <div class="vx-note mb-3"><i class="ti ti-lock"></i> <b>Chain mode — fixed in the contract.</b> These are the values written in the VeyrixCore contract. The contract has no owner or admin, so they cannot be edited here. 5% of every member payout (direct, level, pools) goes to the company at payout time; there is no separate withdrawal. Changing a value means deploying a new contract.</div>
        @endif

        <form method="post" action="{{ URL::to('/') }}/admin/veyrix-settings" onsubmit="return confirm('Save these settings? They apply to new purchases and pool closings.')">
            @csrf
            <div class="vx-grid-2 mb-3">
                @foreach($groups as $group => $fields)
                    <div class="vx-card">
                        <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-adjustments"></i></span><div><h3 class="vx-section-title">{{ $group }}</h3></div></div>
                        @foreach($fields as $f)
                            <div class="vx-set-row {{ $f->changed ? 'changed' : '' }}">
                                <label for="f_{{ $loop->parent->index }}_{{ $loop->index }}">
                                    {{ $f->label }} @if($f->type === 'percent')<span class="vx-unit">(%)</span>@endif
                                    <small>Default {{ $f->default }}{{ $f->type === 'percent' ? '%' : '' }} · range {{ $f->min }}–{{ $f->max }}</small>
                                </label>
                                <input id="f_{{ $loop->parent->index }}_{{ $loop->index }}" type="number" class="vx-input" name="{{ str_replace('.', '__', $f->key) }}" value="{{ $f->value }}" min="{{ $f->min }}" max="{{ $f->max }}" step="{{ $f->type === 'int' ? 1 : 'any' }}" required @disabled(!empty($chainMode))>
                            </div>
                        @endforeach
                    </div>
                @endforeach

                <div class="vx-card">
                    <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-lock"></i></span><div><h3 class="vx-section-title">Fixed (config file)</h3><p class="vx-section-sub">These change the tree structure, so they stay in config/veyrix.php.</p></div></div>
                    <div class="vx-kv"><span>Tree</span><b>{{ $tree['width'] ?? 2 }} × {{ $tree['depth'] ?? 4 }}</b></div>
                    <div class="vx-kv"><span>Rebirth</span><b>{{ !empty($rebirth['enabled']) ? 'Level '.($rebirth['level'] ?? 4).', from position '.($rebirth['from_position'] ?? 12) : 'Off' }}</b></div>
                    <div class="vx-kv"><span>Slot prices</span><b style="font-weight:600">@foreach($slotAmounts as $n => $a)S{{ $n }} ${{ number_format($a, 0) }}{{ !$loop->last ? ', ' : '' }}@endforeach</b></div>
                    <div class="vx-kv"><span>Payment mode</span><b>{{ $mode }} (VEYRIX_PAYMENT_MODE)</b></div>
                </div>
            </div>

            @if(empty($chainMode))
            <div class="d-flex flex-wrap gap-2 mb-4">
                <button class="btn btn-primary"><i class="ti ti-device-floppy"></i> Save settings</button>
            </div>
            @endif
        </form>

        @if(empty($chainMode))
        <form method="post" action="{{ URL::to('/') }}/admin/veyrix-settings/reset" class="mb-4" onsubmit="return confirm('Reset every setting to the config file defaults?')">
            @csrf
            <button class="btn btn-outline-danger btn-sm"><i class="ti ti-restore"></i> Reset all to defaults</button>
        </form>
        @endif

        <div class="vx-card">
            <div class="vx-section-head"><span class="vx-section-icon"><i class="ti ti-history"></i></span><div><h3 class="vx-section-title">Change history</h3></div></div>
            @forelse($logs as $l)
                <div class="vx-kv"><span>{{ optional($l->created_at)->format('d M Y, h:i A') }} · admin #{{ $l->admin_id }}</span><b style="font-weight:600">{{ $l->details }}</b></div>
            @empty
                <div class="vx-empty"><i class="ti ti-history"></i>No change yet — defaults in use.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
