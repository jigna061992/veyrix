@if(session('vx_ok'))
    <div class="vx-flash vx-flash-ok"><i class="ti ti-circle-check"></i> {{ session('vx_ok') }}</div>
@endif
@if(session('vx_error'))
    <div class="vx-flash vx-flash-error"><i class="ti ti-alert-triangle"></i> {{ session('vx_error') }}</div>
@endif
@unless(config('veyrix.enabled'))
    <div class="vx-flash vx-flash-error"><i class="ti ti-alert-triangle"></i> The Veyrix module is switched off (VEYRIX_SLOTS_ENABLED=false). Members still use the old slot pages.</div>
@endunless
