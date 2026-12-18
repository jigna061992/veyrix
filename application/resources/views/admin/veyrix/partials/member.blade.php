{{-- Link to a member's admin page: needs $u (User with id, system_id, username) or null. --}}
@if($u)
    <a class="vx-member" href="{{ URL::to('/') }}/admin/veyrix-member/{{ $u->id }}">ID {{ $u->system_id ?: $u->id }}<small>{{ obscureAddress(explode('-', (string) $u->username)[0]) }}</small></a>
@else
    <span style="color:#8298B5">{{ $none ?? '—' }}</span>
@endif
