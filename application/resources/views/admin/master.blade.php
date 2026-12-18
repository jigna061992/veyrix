@php use Illuminate\Support\Facades\Auth; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <title>@yield('title', $title ?? 'Admin') - Admin Panel | {{ env('APP_NAME') }}</title>

    <!-- [Meta] -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0, minimal-ui">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">

    <!-- [Favicon] icon -->
    <link rel="icon" type="image/png" href="{{ URL::to('/') }}/assets/images/logo-lg.png">

    <!-- [Font] Family -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/fonts/inter/inter.css" id="main-font-link" />

    <!-- [Icons] -->
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/fonts/tabler-icons.min.css">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/fonts/feather.css">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/fonts/fontawesome.css">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/fonts/material.css">

    <!-- [Template CSS Files] (same as the user panel) -->
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/style.css" id="main-style-link">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/style-preset.css">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/plugins/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/common/alert/cute-style.css">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/bg-animation.css">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/gold-theme.css">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/veyrix-base.css?v=1">

    <style>
        .blockUI { z-index: 10000 !important; }
        .pc-header .user-avtar { width: 25px; border-radius: 50%; }
        .pc-header {
            background: var(--gt-bg-elevated, #251841);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.18);
            --pc-header-color: var(--gt-text, #ece5f7);
        }
        .pc-header .header-wrapper { position: relative; }

        /* Admin badge in the top bar */
        .fx-admin-chip {
            display: inline-flex; align-items: center; gap: .4rem; padding: .3rem .7rem;
            border: 1px solid rgba(56, 189, 248, .55); border-radius: 999px;
            background: rgba(56, 189, 248, .12); color: #7fdcff; font-size: .72rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase;
        }
        .fx-admin-chip::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: #38bdf8; box-shadow: 0 0 10px #38bdf8; }
        .fx-admin-user { display: inline-flex; align-items: center; gap: .55rem; color: var(--gt-text, #ece5f7); text-decoration: none; }
        .fx-admin-avatar {
            width: 32px; height: 32px; border-radius: 50%; display: grid; place-items: center; color: #fff; font-weight: 800; font-size: .85rem;
            background: linear-gradient(145deg, #2d73ff, #1ab6ff); box-shadow: 0 0 14px rgba(56, 189, 248, .45);
        }
    </style>
    @section('extra')
    @show
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/veyrix-user-theme.css?v={{ time() }}">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/veyrix-admin-theme.css?v={{ time() }}">

<style>
/* =========================================
   VEYRIX ADMIN SIDEBAR SCROLL FIX
   (same as the user panel sidebar)
========================================= */
.pc-sidebar { height: 100vh !important; max-height: 100vh !important; overflow: hidden !important; }
.pc-sidebar .navbar-wrapper { height: 100%; max-height: 100vh; display: flex !important; flex-direction: column; overflow: hidden; }
.pc-sidebar .m-header { flex: 0 0 auto; }
/* Veyrix logo in the sidebar header (explicit, so it does not depend on the theme css) */
.pc-sidebar .m-header { height: auto !important; min-height: 84px; padding: 14px 18px !important; display: flex; align-items: center; justify-content: center; }
.pc-sidebar .m-header .b-brand { display: flex; align-items: center; justify-content: center; width: 100%; }
.pc-sidebar .m-header .vx-logo-link { display: flex; align-items: center; justify-content: center; width: 100%; }
.pc-sidebar .m-header .vx-logo { display: block !important; width: auto !important; max-width: 100% !important; height: 56px !important; object-fit: contain; filter: drop-shadow(0 0 10px rgba(56, 189, 248, .45)); }

.pc-sidebar .navbar-content {
    flex: 1 1 auto; min-height: 0; height: auto !important; overflow-y: auto !important; overflow-x: hidden !important;
    overscroll-behavior: contain; -webkit-overflow-scrolling: touch;
}
@supports not selector(::-webkit-scrollbar) {
    .pc-sidebar .navbar-content { scrollbar-width: thin; scrollbar-color: rgba(56, 189, 248, .55) transparent; }
}
.pc-sidebar .navbar-content::-webkit-scrollbar { width: 5px; }
.pc-sidebar .navbar-content::-webkit-scrollbar-button { display: none; }
.pc-sidebar .navbar-content::-webkit-scrollbar-track { background: transparent; }
.pc-sidebar .navbar-content::-webkit-scrollbar-thumb { background: rgba(56, 189, 248, .55); border-radius: 10px; }
.pc-sidebar .navbar-content::-webkit-scrollbar-thumb:hover { background: #38bdf8; }
.pc-sidebar .pc-navbar { min-height: max-content; padding-bottom: 20px; }
/* =========================================
   VEYRIX ADMIN MOBILE: centered logo, bell + profile, bottom tab bar
========================================= */
.vx-mob-logo { display: none; }
.vx-bell { position: relative; }
.vx-bell i { font-size: 1.35rem; color: #cfe6ff; }
.vx-bell-badge {
    position: absolute; top: 2px; right: 0; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px;
    background: #ff3b5c; color: #fff; font-size: .66rem; font-weight: 800; line-height: 18px; text-align: center;
    box-shadow: 0 0 10px rgba(255, 59, 92, .6);
}
.vx-bottom-nav { display: none; }
/* the theme hides spans inside the profile link below 576px; keep the admin avatar */
.pc-header .header-user-profile .pc-head-link > span.fx-admin-avatar { display: grid !important; }
@media (max-width: 1024px) {
    .pc-header .header-wrapper { min-height: 64px; }
    .vx-mob-logo {
        display: flex; align-items: center; position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%);
        z-index: 2; text-decoration: none;
    }
    .vx-mob-logo img { height: 44px; width: auto; filter: drop-shadow(0 0 10px rgba(56, 189, 248, .55)); }
    .vx-bottom-nav {
        display: grid; grid-template-columns: repeat(4, 1fr); position: fixed; left: 0; right: 0; bottom: 0; z-index: 1020;
        padding: 6px 6px calc(6px + env(safe-area-inset-bottom)); background: linear-gradient(180deg, rgba(8, 21, 47, .96), #050b20);
        border-top: 1px solid rgba(56, 189, 248, .35); box-shadow: 0 -6px 24px rgba(0, 0, 0, .45), 0 -1px 18px rgba(56, 189, 248, .18);
        backdrop-filter: blur(8px);
    }
    .vx-bottom-nav a {
        display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; padding: 6px 2px; border-radius: 12px;
        color: #9bb5d9; text-decoration: none; font-size: .72rem; font-weight: 700; line-height: 1.1; text-align: center;
    }
    .vx-bottom-nav a i { font-size: 1.45rem; }
    .vx-bottom-nav a.active { color: #38bdf8; background: rgba(56, 189, 248, .12); text-shadow: 0 0 10px rgba(56, 189, 248, .6); }
    .vx-bottom-nav a.active i { filter: drop-shadow(0 0 6px rgba(56, 189, 248, .8)); }
    body { padding-bottom: calc(70px + env(safe-area-inset-bottom)); }
}
@media (max-width: 1024px) {
    .pc-sidebar { max-height: 100vh !important; }
    .pc-sidebar .navbar-content { overflow-y: auto !important; -webkit-overflow-scrolling: touch; }
}
</style>
</head>
<body data-pc-preset="preset-8" data-pc-sidebar-caption="true" data-pc-direction="ltr" data-pc-theme_contrast="" data-pc-theme="light">

    <div class="glow-container">
       <div class="ball"></div>
       <div class="ball" style="--delay:-12s;--size:0.35;--speed:25s;"></div>
       <div class="ball" style="--delay:-10s;--size:0.3;--speed:15s;"></div>
    </div>

    <input type="hidden" value="{{ URL::to('/') }}" id="basePath"/>
    <input type="hidden" id="token" name="_token" value="{{ csrf_token() }}"/>

    <!-- [ Pre-loader ] start -->
    <div class="loader-bg">
        <div class="loader-track">
            <div class="loader-fill"></div>
        </div>
    </div>
    <!-- [ Pre-loader ] End -->

    <!-- [ Sidebar Menu ] start -->
    <nav class="pc-sidebar">
        <div class="navbar-wrapper">
            <div class="m-header">
                <div class="b-brand text-primary">
                    <a href="{{ URL::to('/') }}/admin/home" class="vx-logo-link">
                        <img src="{{ URL::to('/') }}/assets/images/veyrix-logo.png" alt="Veyrix" class="vx-logo">
                    </a>
                </div>
            </div>

            <div class="navbar-content">
                <a href="{{ URL::to('/') }}/admin/change-password" class="card pc-user-card text-decoration-none" style="cursor: pointer;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-shrink-0">
                                <img src="{{ URL::to('/') }}/assets/images/user/avatar-1.jpg" alt="admin-image" class="user-avtar wid-45 rounded-circle" />
                            </div>
                            <div class="flex-grow-1 ms-3 me-2">
                                <h6 class="mb-0" style="text-transform: capitalize;">{{ Auth::user()->username ?? 'Admin' }}</h6>
                                <small><i class="ti ti-lock" style="font-size: 0.72rem;"></i> Change Password</small>
                            </div>
                            <span class="btn btn-icon btn-link-secondary avtar">
                                <i class="ti ti-chevron-right"></i>
                            </span>
                        </div>
                    </div>
                </a>

                <ul class="pc-navbar">
                    <li class="pc-item pc-caption">
                        <label>Admin Navigation</label>
                    </li>

                    @php
                        $vxA = fn ($path) => request()->is('admin/'.$path) ? 'active' : '';
                        $vxOpen = fn (...$paths) => collect($paths)->contains(fn ($p) => request()->is('admin/'.$p)) ? 'pc-trigger active' : '';
                        $vxSub = fn (...$paths) => collect($paths)->contains(fn ($p) => request()->is('admin/'.$p)) ? 'display:block' : '';
                    @endphp
                    <li class="pc-item {{ $vxA('home') }}">
                        <a href="{{ URL::to('/') }}/admin/home" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-layout-dashboard"></i></span>
                            <span class="pc-mtext">Dashboard</span>
                        </a>
                    </li>
                    <li class="pc-item pc-hasmenu {{ $vxOpen('veyrix-members', 'veyrix-member/*') }}">
                        <a href="javascript:" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-users"></i></span>
                            <span class="pc-mtext">Member Management</span>
                            <span class="pc-arrow"><i data-feather="chevron-right"></i></span>
                        </a>
                        <ul class="pc-submenu" style="{{ $vxSub('veyrix-members', 'veyrix-member/*') }}">
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/admin/veyrix-members">All Members</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/admin/veyrix-members?status=active">Active Members</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/admin/veyrix-members?status=inactive">Inactive Members</a></li>
                        </ul>
                    </li>
                    <li class="pc-item pc-hasmenu {{ $vxOpen('veyrix-slots', 'veyrix-tree') }}">
                        <a href="javascript:" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-layout-grid"></i></span>
                            <span class="pc-mtext">Slot Management</span>
                            <span class="pc-arrow"><i data-feather="chevron-right"></i></span>
                        </a>
                        <ul class="pc-submenu" style="{{ $vxSub('veyrix-slots', 'veyrix-tree') }}">
                            <li class="pc-item {{ $vxA('veyrix-slots') }}"><a class="pc-link" href="{{ URL::to('/') }}/admin/veyrix-slots">Slots Overview</a></li>
                            <li class="pc-item {{ $vxA('veyrix-tree') }}"><a class="pc-link" href="{{ URL::to('/') }}/admin/veyrix-tree">Tree Viewer</a></li>
                        </ul>
                    </li>
                    <li class="pc-item pc-hasmenu {{ $vxOpen('veyrix-purchases', 'veyrix-mock-ledger') }}">
                        <a href="javascript:" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-credit-card"></i></span>
                            <span class="pc-mtext">Payment &amp; Stake Management</span>
                            <span class="pc-arrow"><i data-feather="chevron-right"></i></span>
                        </a>
                        <ul class="pc-submenu" style="{{ $vxSub('veyrix-purchases', 'veyrix-mock-ledger') }}">
                            <li class="pc-item {{ $vxA('veyrix-purchases') }}"><a class="pc-link" href="{{ URL::to('/') }}/admin/veyrix-purchases">Slot Purchases</a></li>
                            <li class="pc-item {{ $vxA('veyrix-mock-ledger') }}"><a class="pc-link" href="{{ URL::to('/') }}/admin/veyrix-mock-ledger">Mock USDT Ledger</a></li>
                        </ul>
                    </li>
                    <li class="pc-item pc-hasmenu {{ $vxOpen('veyrix-settings', 'veyrix-commissions') }}">
                        <a href="javascript:" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-percentage"></i></span>
                            <span class="pc-mtext">Commission Settings</span>
                            <span class="pc-arrow"><i data-feather="chevron-right"></i></span>
                        </a>
                        <ul class="pc-submenu" style="{{ $vxSub('veyrix-settings', 'veyrix-commissions') }}">
                            <li class="pc-item {{ $vxA('veyrix-settings') }}"><a class="pc-link" href="{{ URL::to('/') }}/admin/veyrix-settings">Settings</a></li>
                            <li class="pc-item {{ $vxA('veyrix-commissions') }}"><a class="pc-link" href="{{ URL::to('/') }}/admin/veyrix-commissions">Commission Report</a></li>
                        </ul>
                    </li>
                    <li class="pc-item {{ $vxA('veyrix-rebirth') }}">
                        <a href="{{ URL::to('/') }}/admin/veyrix-rebirth" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-refresh"></i></span>
                            <span class="pc-mtext">Rebirth &amp; Auto Upgrade</span>
                        </a>
                    </li>
                    <li class="pc-item {{ $vxOpen('veyrix-royalty', 'veyrix-pool-run/*') ? 'active' : '' }}">
                        <a href="{{ URL::to('/') }}/admin/veyrix-royalty" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-calendar-stats"></i></span>
                            <span class="pc-mtext">Weekly Royalty</span>
                        </a>
                    </li>
                    <li class="pc-item {{ $vxA('veyrix-withdrawals') }}">
                        <a href="{{ URL::to('/') }}/admin/veyrix-withdrawals" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-arrow-up-circle"></i></span>
                            <span class="pc-mtext">Withdrawal Management</span>
                        </a>
                    </li>
                    <li class="pc-item {{ $vxA('veyrix-chain') }}">
                        <a href="{{ URL::to('/') }}/admin/veyrix-chain" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-link"></i></span>
                            <span class="pc-mtext">Blockchain</span>
                        </a>
                    </li>
                    <li class="pc-item {{ $vxA('veyrix-reports') }}">
                        <a href="{{ URL::to('/') }}/admin/veyrix-reports" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-chart-bar"></i></span>
                            <span class="pc-mtext">Reports</span>
                        </a>
                    </li>
                    <li class="pc-item {{ $vxA('support-ticket') }}">
                        <a href="{{ URL::to('/') }}/admin/support-ticket" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-headset"></i></span>
                            <span class="pc-mtext">Support Tickets</span>
                        </a>
                    </li>
                    <li class="pc-item mb-3">
                        <a href="{{ URL::to('/') }}/admin/logout" class="pc-link">
                            <span class="pc-micon"><i class="ti ti-logout"></i></span>
                            <span class="pc-mtext">Logout</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <!-- [ Sidebar Menu ] end -->

    <!-- [ Header Topbar ] start -->
    <header class="pc-header">
        <div class="header-wrapper">
            <div class="me-auto pc-mob-drp">
                <ul class="list-unstyled">
                    <li class="pc-h-item pc-sidebar-collapse">
                        <a href="#" class="pc-head-link ms-0" id="sidebar-hide">
                            <i class="ti ti-menu-2"></i>
                        </a>
                    </li>
                    <li class="pc-h-item pc-sidebar-popup">
                        <a href="#" class="pc-head-link ms-0" id="mobile-collapse">
                            <i class="ti ti-menu-2"></i>
                        </a>
                    </li>
                </ul>
            </div>
            <a href="{{ URL::to('/') }}/admin/home" class="vx-mob-logo" aria-label="Veyrix home">
                <img src="{{ URL::to('/') }}/assets/images/veyrix-logo.png" alt="Veyrix">
            </a>
            @php
                // open support tickets = admin notifications (0 = Open)
                try { $vxOpenTickets = \App\Models\Ticket::where('status_master_id', 0)->count(); } catch (\Throwable $e) { $vxOpenTickets = 0; }
            @endphp
            <div class="ms-auto">
                <ul class="list-unstyled">
                    <li class="pc-h-item d-none d-lg-inline-flex align-items-center me-3">
                        <span class="fx-admin-chip">Admin</span>
                    </li>
                    <li class="pc-h-item">
                        <a href="{{ URL::to('/') }}/admin/support-ticket" class="pc-head-link vx-bell me-1" title="{{ $vxOpenTickets }} open support ticket(s)">
                            <i class="ti ti-bell"></i>
                            @if($vxOpenTickets > 0)<span class="vx-bell-badge">{{ $vxOpenTickets > 99 ? '99+' : $vxOpenTickets }}</span>@endif
                        </a>
                    </li>
                    <li class="dropdown pc-h-item header-user-profile">
                        <a class="pc-head-link dropdown-toggle arrow-none me-0" data-bs-toggle="dropdown" href="#" role="button" aria-haspopup="false" data-bs-auto-close="outside" aria-expanded="false">
                            <span class="fx-admin-avatar">{{ strtoupper(substr(Auth::user()->username ?? 'A', 0, 1)) }}</span>
                        </a>
                        <div class="dropdown-menu dropdown-user-profile dropdown-menu-end pc-h-dropdown">
                            <div class="dropdown-header d-flex align-items-center justify-content-between">
                                <h5 class="m-0" style="text-transform: capitalize;">{{ Auth::user()->username ?? 'Admin' }}</h5>
                            </div>
                            <div class="dropdown-body">
                                <div class="profile-notification-scroll position-relative">
                                    <a href="{{ URL::to('/') }}/admin/change-password" class="dropdown-item"><i class="ti ti-lock"></i> <span>Change Password</span></a>
                                    <a href="{{ URL::to('/') }}" class="dropdown-item" target="_blank" rel="noopener"><i class="ti ti-world"></i> <span>Live Site</span></a>
                                    <hr class="border-secondary border-opacity-50" />
                                    <a href="{{ URL::to('/') }}/admin/logout" class="dropdown-item"><i class="ti ti-logout"></i> <span>Logout</span></a>
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </header>
    <!-- [ Header ] end -->

    <!-- [ Main Content ] start -->
    @yield('content')
    <!-- [ Main Content ] end -->

    @php $vxTab = fn (...$paths) => collect($paths)->contains(fn ($p) => request()->is('admin/'.$p)) ? 'active' : ''; @endphp
    <nav class="vx-bottom-nav" aria-label="Admin quick menu">
        <a href="{{ URL::to('/') }}/admin/home" class="{{ $vxTab('home') }}"><i class="ti ti-home"></i><span>Home</span></a>
        <a href="{{ URL::to('/') }}/admin/veyrix-members" class="{{ $vxTab('veyrix-members', 'veyrix-member/*', 'edit-*-profile') }}"><i class="ti ti-users"></i><span>Members</span></a>
        <a href="{{ URL::to('/') }}/admin/veyrix-reports" class="{{ $vxTab('veyrix-reports') }}"><i class="ti ti-chart-bar"></i><span>Business</span></a>
        <a href="{{ URL::to('/') }}/admin/veyrix-purchases" class="{{ $vxTab('veyrix-purchases') }}"><i class="ti ti-activity"></i><span>Slot Activity</span></a>
    </nav>

    <footer class="pc-footer">
        <div class="footer-wrapper container-fluid">
            <div class="row">
                <div class="col my-1">
                    <p class="m-0">Copyright &#169; {{ date("Y") }} VEYRIX Admin Panel. All Rights Reserved.</p>
                </div>
            </div>
        </div>
    </footer>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>

    <!-- Required Js -->
    <script src="{{ URL::to('/') }}/assets/js/plugins/popper.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/simplebar.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/bootstrap.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/fonts/custom-font.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/pcoded.0.1.js?v=3"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/feather.min.js"></script>

    <script src="{{ URL::to('/') }}/assets/js/plugins/jquery.dataTables.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/dataTables.bootstrap5.min.js"></script>

    <script>var url = "{{ URL::to('/') }}";</script>
    <script src="{{ URL::to('/') }}/assets/common/alert/cute-alert.js"></script>
    <script src="{{ URL::to('/') }}/assets/common/js/jquery.blockUI.js"></script>

    @yield('jscontent')
</body>
</html>