@php use Illuminate\Support\Facades\Auth; @endphp

<!DOCTYPE html>
<html lang="en">
<head>
    <title>{{ $page_titel }}</title>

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

    <!-- [Tabler Icons] https://tablericons.com -->
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/fonts/tabler-icons.min.css" >

    <!-- [Feather Icons] https://feathericons.com -->
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/fonts/feather.css" >

    <!-- [Font Awesome Icons] https://fontawesome.com/icons -->
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/fonts/fontawesome.css" >

    <!-- [Material Icons] https://fonts.google.com/icons -->
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/fonts/material.css" >

    <!-- [Template CSS Files] -->
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/style.css" id="main-style-link" >
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/style-preset.css" >

    <!-- data tables css -->
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/plugins/dataTables.bootstrap5.min.css">

    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/common/alert/cute-style.css" >

    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/bg-animation.css" >

    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/gold-theme.css" >
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/veyrix-base.css?v=1" >

    <style>
        .pc-header .pc-head-link .pc-h-badge {
            position: absolute;
            top: 7px;
            right: 7px;
            border-radius: 50%;
            font-size: 5px;
            z-index: 9;
        }
        
        .blockUI {
            z-index: 10000 !important;
        }

        .pc-header .user-avtar {
            width: 25px;
            border-radius: 50%;
        }

        /* Finex text logo (replaces old image logo) */
        .fx-brand {
            display: inline-flex;
            flex-direction: column;
            align-items: flex-start;
            text-decoration: none !important;
            line-height: 1.05;
        }
        .fx-brand-name {
            font-weight: 800;
            font-size: 1.55rem;
            letter-spacing: 0.02em;
            background: linear-gradient(90deg, var(--gt-gold-3, #4a2f7a), var(--gt-gold-2, #8b3fd6) 30%, #ffffff 50%, var(--gt-gold-1, #e84fc9) 70%, var(--gt-gold-3, #4a2f7a));
            background-size: 200% auto;
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            animation: vx-text-shine 3.5s linear infinite;
        }
        @media (prefers-reduced-motion: reduce) {
            .fx-brand-name { animation: none; }
        }
        .fx-brand-tag {
            font-size: 0.62rem;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--gt-text-muted, #9c9488);
            margin-top: 2px;
        }
        .auth-main .fx-brand { align-items: center; }
        .auth-main .fx-brand-name { font-size: 2rem; }
        .auth-main .fx-brand-tag { font-size: 0.7rem; letter-spacing: 0.14em; }

        /* Top bar — same dark app background everywhere now (matches
           --gt-bg-elevated used by the sidebar/cards, not a separate white
           bar). --pc-header-color (NOT --gt-text) is the var .pc-head-link's
           icon color actually reads, so overriding just that keeps the
           hamburger/wallet icons readable on this dark background WITHOUT
           also touching the Connect Wallet dropdown panel's own text — that
           panel reads --gt-text/--gt-card-bg, a completely separate pair
           this rule never touches, so it stays exactly as before. */
        .pc-header {
            background: var(--gt-bg-elevated, #251841);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.18);
            --pc-header-color: var(--gt-text, #ece5f7);
        }
        .pc-header .header-wrapper {
            position: relative;
        }
        .pc-header-brand {
            display: none;
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            line-height: 0;
        }
        .pc-header-brand-logo {
            height: 56px;
            width: auto;
            display: block;
        }
        .pc-header-brand-text {
            display: none;
        }
        /* Mobile top bar: drop the "MF" mark image, show just the
           Veyrix wordmark as text, spanning the full header width
           instead of the small fixed-size logo image. */
        @media (max-width: 575.98px) {
            .pc-header-brand {
                display: block;
            }
            .pc-header-brand-logo {
                display: none !important;
            }
            .pc-header-brand {
                width: 100%;
                left: 0;
                transform: translateY(-50%);
                line-height: normal;
            }
            .pc-header-brand-text {
                display: block;
                width: 100%;
                text-align: center;
                font-weight: 800;
                font-size: 1.9rem;
                line-height: 1.3;
                letter-spacing: 0.02em;
                white-space: nowrap;
                background: linear-gradient(90deg, var(--gt-gold-3, #4a2f7a), var(--gt-gold-2, #8b3fd6) 30%, #ffffff 50%, var(--gt-gold-1, #e84fc9) 70%, var(--gt-gold-3, #4a2f7a));
                background-size: 200% auto;
                -webkit-background-clip: text;
                background-clip: text;
                -webkit-text-fill-color: transparent;
                /* Same shine animation as the sidebar's .fx-brand-name wordmark
                   (keyframes defined in veyrix-base.css, already loaded above). */
                animation: vx-text-shine 3.5s linear infinite;
            }
            @media (prefers-reduced-motion: reduce) {
                .pc-header-brand-text { animation: none; }
            }
        }

        /* Mobile app tabs: the sidebar remains available from the menu button,
           while the six most-used destinations stay one tap away at the bottom. */
        .fx-mobile-tabs { display: none; }
        @media (max-width: 767.98px) {
            .fx-mobile-tabs {
                position: fixed;
                display: grid;
                grid-template-columns: repeat(5, minmax(0, 1fr));
                align-items: center;
                gap: 2px;
                left: max(8px, env(safe-area-inset-left));
                right: max(8px, env(safe-area-inset-right));
                bottom: max(8px, env(safe-area-inset-bottom));
                z-index: 1035;
                padding: 8px 6px;
                border: 1px solid rgba(152, 126, 214, .25);
                border-radius: 26px;
                background: rgba(15, 14, 28, .96);
                box-shadow: 0 12px 36px rgba(0, 0, 0, .52), inset 0 1px 0 rgba(255,255,255,.05);
                backdrop-filter: blur(16px);
            }
            .fx-mobile-tab {
                display: flex;
                min-width: 0;
                min-height: 58px;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 3px;
                border-radius: 15px;
                color: #7f8ba3;
                font-size: .58rem;
                font-weight: 700;
                line-height: 1.05;
                text-align: center;
                text-decoration: none;
            }
            .fx-mobile-tab i { font-size: 1.35rem; line-height: 1; }
            .fx-mobile-tab.active { color: #cdb5ff; background: linear-gradient(135deg, rgba(115, 64, 201, .46), rgba(75, 43, 137, .22)); box-shadow: inset 0 0 0 1px rgba(163, 110, 255, .55), 0 0 18px rgba(123, 66, 221, .14); }
            .pc-container { padding-bottom: 88px; }
            .pc-footer { padding-bottom: 96px; }
            /* Hidden whenever the slide-out sidebar is actually on screen —
               see the fx-mobile-tabs-visibility script below, which sets this
               class by checking the sidebar's real position instead of
               guessing the theme's own open/closed class name. */
            .fx-mobile-tabs.fx-hide-for-sidebar { display: none !important; }
        }
    </style>
    @section('extra')
    @show
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/veyrix-user-theme.css?v={{ time() }}">
    
<style>
/* =========================================
   VEYRIX USER SIDEBAR SCROLL FIX
   Does not modify theme-user.css
========================================= */

.pc-sidebar {
    height: 100vh !important;
    max-height: 100vh !important;
    overflow: hidden !important;
}

.pc-sidebar .navbar-wrapper {
    height: 100%;
    max-height: 100vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

.pc-sidebar .m-header {
    flex: 0 0 auto;
}

.pc-sidebar .navbar-content {
    flex: 1 1 auto;
    min-height: 0;
    height: auto !important;
    overflow-y: auto !important;
    overflow-x: hidden !important;
    overscroll-behavior: contain;
    -webkit-overflow-scrolling: touch;
}

/* Firefox only: Chrome/Edge would draw a default scrollbar with arrow buttons
   when these standard properties are set, ignoring the slim style below. */
@supports not selector(::-webkit-scrollbar) {
    .pc-sidebar .navbar-content {
        scrollbar-width: thin;
        scrollbar-color: rgba(56, 189, 248, .55) transparent;
    }
}

/* Chrome, Edge and Safari scrollbar */
.pc-sidebar .navbar-content::-webkit-scrollbar {
    width: 5px;
}

.pc-sidebar .navbar-content::-webkit-scrollbar-button {
    display: none;
}

.pc-sidebar .navbar-content::-webkit-scrollbar-track {
    background: transparent;
}

.pc-sidebar .navbar-content::-webkit-scrollbar-thumb {
    background: rgba(56, 189, 248, .55);
    border-radius: 10px;
}

.pc-sidebar .navbar-content::-webkit-scrollbar-thumb:hover {
    background: #38bdf8;
}

/* Ensure menu items are not compressed */
.pc-sidebar .pc-navbar {
    min-height: max-content;
    padding-bottom: 20px;
}

/* Mobile sidebar */
@media (max-width: 1024px) {
    .pc-sidebar {
        max-height: 100vh !important;
    }

    .pc-sidebar .navbar-content {
        overflow-y: auto !important;
        -webkit-overflow-scrolling: touch;
    }
}
</style>

    @if($publicReadOnlyView ?? false)
    {{-- Public read-only member lookup (SigninController::publicMemberDashboard())
    has no working sidebar links for a visitor who isn't really logged in —
    every link there needs the visitor's own session. Sidebar is removed
    entirely below, so the header/content offsets that normally reserve
    space for it are collapsed to 0 here too. --}}
    <style>
        .pc-header { left: 0 !important; }
        .pc-container, .pc-footer { margin-left: 0 !important; }
    </style>
    @endif
</head>
<body data-pc-preset="preset-8" data-pc-sidebar-caption="true" data-pc-direction="ltr" data-pc-theme_contrast="" data-pc-theme="light">
    
    <div class="glow-container">
       <div class="ball"></div>
       <div class="ball" style="--delay:-12s;--size:0.35;--speed:25s;"></div>
       <div class="ball" style="--delay:-10s;--size:0.3;--speed:15s;"></div> 
    </div>

    <input type="hidden" value="{{ URL::to('/') }}" id="basePath"/>
    <input type="hidden" id="token" value="{{ csrf_token() }}"/>

    <!-- [ Pre-loader ] start -->
    <div class="loader-bg">
        <div class="loader-track">
            <div class="loader-fill"></div>
        </div>
    </div>
    <!-- [ Pre-loader ] End -->
    
    <!-- [ Sidebar Menu ] start -->
    @unless($publicReadOnlyView ?? false)
    <nav class="pc-sidebar">
        <!--<video preload="none" class="background-video" autoplay muted loop>-->
        <!--    <source src="{{ URL::to('/') }}/assets/menu-bg.mp4" type="video/mp4">-->
        <!--    <source src="{{ URL::to('/') }}/assets/menu-bg.mp4" type="video/ogg">-->
        <!--</video>-->
        
        <div class="navbar-wrapper">
            <div class="m-header">
                <!-- <div class="b-brand text-primary">
                   <a href="{{ URL::to('/') }}/dashboard" class="fx-brand">
                        <span class="fx-brand-name">Veyrix</span>
                        <span class="fx-brand-tag">Real Smart Confident</span>
                   </a>
                </div> -->
                <div class="b-brand text-primary">
                    <a href="{{ URL::to('/') }}/dashboard" class="vx-logo-link">
                            <img src="{{ URL::to('/') }}/assets/images/veyrix-logo.png" alt="Veyrix" class="vx-logo">
                    </a>
                </div>
            </div>
            
            <div class="navbar-content">
                <a href="{{ URL::to('/') }}/update-profile" class="card pc-user-card text-decoration-none" style="cursor: pointer;">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-shrink-0">
                                <img src="{{ URL::to('/') }}/assets/images/user/avatar-1.jpg" alt="user-image" class="user-avtar wid-45 rounded-circle" />
                            </div>
                            <div class="flex-grow-1 ms-3 me-2">
                                <h6 class="mb-0">{{ obscureAddress(Auth::user()->username) }}</h6>
                                <small><i class="ti ti-edit" style="font-size: 0.72rem;"></i> Edit Profile</small>
                            </div>
                            <span class="btn btn-icon btn-link-secondary avtar">
                                <i class="ti ti-chevron-right"></i>
                            </span>
                        </div>
                    </div>
                </a>

                <ul class="pc-navbar">
                    <li class="pc-item pc-caption">
                        <label>Navigation</label>
                    </li>

                    <li class="pc-item">
                        <a href="{{ URL::to('/') }}/dashboard" class="pc-link">
                            <span class="pc-micon"><svg class="pc-icon"><use xlink:href="#custom-status-up"></use></svg></span>
                            <span class="pc-mtext">Dashboard</span>
                        </a>
                    </li>
                    <li class="pc-item pc-hasmenu">
                        <a href="javascript:" class="pc-link">
                            <span class="pc-micon"><svg class="pc-icon"><use xlink:href="#custom-notification-status"></use></svg></span>
                            <span class="pc-mtext">My Slots</span>
                            <span class="pc-arrow"><i data-feather="chevron-right"></i></span>
                        </a>
                        <ul class="pc-submenu">
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/slots">Activate Slot</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/one-stroke">One Stroke (Slot 1–7)</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/slot-tree">Slot Tree</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/slot-rebirth">Rebirth</a></li>
                        </ul>
                    </li>
                    <li class="pc-item pc-hasmenu">
                        <a href="javascript:" class="pc-link">
                            <span class="pc-micon"><svg class="pc-icon"><use xlink:href="#custom-profile-2user-outline"></use></svg></span>
                            <span class="pc-mtext">My Team</span>
                            <span class="pc-arrow"><i data-feather="chevron-right"></i></span>
                        </a>
                        <ul class="pc-submenu">
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/my-referral">Direct Referrals</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/downline-report/A">Team Level</a></li>
                        </ul>
                    </li>
                    <li class="pc-item pc-hasmenu">
                        <a href="javascript:" class="pc-link">
                            <span class="pc-micon"><svg class="pc-icon"><use xlink:href="#custom-cpu-charge"></use></svg></span>
                            <span class="pc-mtext">My Income</span>
                            <span class="pc-arrow"><i data-feather="chevron-right"></i></span>
                        </a>
                        <ul class="pc-submenu">
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/slot-income">All Slot Income</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/slot-income?type=direct">Direct Commission</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/slot-income?type=level">Level Commission</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/weekly-salary">Weekly Salary</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/one-stroke">One Stroke Reward</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/weekly-reward">Weekly Reward</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/weekly-lottery">Weekly Lottery</a></li>
                        </ul>
                    </li>
                    <li class="pc-item pc-hasmenu">
                        <a href="javascript:" class="pc-link">
                            <span class="pc-micon"><svg class="pc-icon"><use xlink:href="#custom-direct-inbox"></use></svg></span>
                            <span class="pc-mtext">Wallet</span>
                            <span class="pc-arrow"><i data-feather="chevron-right"></i></span>
                        </a>
                        <ul class="pc-submenu">
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/veyrix-wallet">Wallet &amp; Transactions</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/veyrix-withdraw">Withdraw</a></li>
                        </ul>
                    </li>
                    <li class="pc-item pc-hasmenu">
                        <a href="javascript:" class="pc-link">
                            <span class="pc-micon"><svg class="pc-icon"><use xlink:href="#custom-24-support"></use></svg></span>
                            <span class="pc-mtext">Support</span>
                            <span class="pc-arrow"><i data-feather="chevron-right"></i></span>
                        </a>
                        <ul class="pc-submenu">
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/create-ticket">Create Ticket</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/ticket/I/Open-Ticket">Open Ticket</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/ticket/II/On-Hold-Ticket">On-Hold Ticket</a></li>
                            <li class="pc-item"><a class="pc-link" href="{{ URL::to('/') }}/ticket/III/Close-Ticket">Close Ticket</a></li>
                        </ul>
                    </li>
                    <li class="pc-item mb-3">
                        <a href="{{ URL::to('/') }}/sign-out" class="pc-link">
                            <span class="pc-micon"><svg class="pc-icon"><use xlink:href="#custom-logout-1-outline"></use></svg></span>
                            <span class="pc-mtext">Logout</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    @endunless
    <!-- [ Sidebar Menu ] end -->

    <!-- [ Header Topbar ] start -->
    <header class="pc-header">
        <div class="header-wrapper">
            <a href="{{ URL::to('/') }}/dashboard" class="pc-header-brand">
                <img src="{{ URL::to('/') }}/assets/images/veyrix-logo.png" alt="Veyrix" class="pc-header-brand-logo">
                <span class="pc-header-brand-text">Veyrix</span>
            </a>
            <!-- [Mobile Media Block] start -->
            <div class="me-auto pc-mob-drp">
                <ul class="list-unstyled">
                    @unless($publicReadOnlyView ?? false)
                    <!-- ======= Menu collapse Icon ===== -->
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
                    @endunless
                </ul>
            </div>
            <!-- [Mobile Media Block end] -->
            <div class="ms-auto">
                <ul class="list-unstyled">
                    <!-- <li class="dropdown pc-h-item">
                        <a class="pc-head-link dropdown-toggle arrow-none me-0" data-bs-toggle="dropdown" href="#" role="button" aria-haspopup="false" aria-expanded="false">
                            <svg class="pc-icon">
                                <use xlink:href="#custom-sun-1"></use>
                            </svg>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end pc-h-dropdown">
                            <a href="#!" class="dropdown-item" onclick="layout_change('dark')">
                                <svg class="pc-icon">
                                    <use xlink:href="#custom-moon"></use>
                                </svg>
                                <span>Dark</span>
                            </a>
                            <a href="#!" class="dropdown-item" onclick="layout_change('light')">
                                <svg class="pc-icon">
                                    <use xlink:href="#custom-sun-1"></use>
                                </svg>
                                <span>Light</span>
                            </a>
                        </div>
                    </li> -->

                   <!--<li class="pc-h-item">-->
                   <!--      <a href="javascript:" class="pc-head-link me-0" data-bs-toggle="offcanvas" data-bs-target="#announcement" aria-controls="announcement">-->
                   <!--         <svg class="pc-icon">-->
                   <!--             <use xlink:href="#custom-flash"></use>-->
                   <!--         </svg>-->
                   <!--     </a>-->
                   <!-- </li>-->

                    <!-- <li class="dropdown pc-h-item">
                        <a href="javascript:" class="pc-head-link me-0" data-bs-target="#connectmodal" data-bs-toggle="modal">
                            <i class="fas fa-wallet"></i>
                            <span class="badge bg-danger pc-h-badge" id="wallet_status">&nbsp;</span>
                        </a>
                    </li> -->
            
                    <li class="dropdown pc-h-item header-user-profile">
                        <a class="pc-head-link dropdown-toggle arrow-none me-0" data-bs-toggle="dropdown" href="#" role="button" aria-haspopup="false" data-bs-auto-close="outside" aria-expanded="false">
                            <img id="wallet" src="{{ URL::to('/') }}/assets/images/d-wallet.png" alt="user-image" class="user-avtar" />
                        </a>
                        <div class="dropdown-menu dropdown-user-profile dropdown-menu-end pc-h-dropdown">
                            <div class="dropdown-header d-flex align-items-center justify-content-between">
                                <h5 class="m-0">Connect Wallet</h5>
                            </div>
                            <div class="dropdown-body">
                                <div class="profile-notification-scroll position-relative" style="max-height: calc(100vh - 225px)">
                                    <div class="d-flex mb-1">
                                        <div class="flex-shrink-0">
                                            <img src="{{ URL::to('/') }}/assets/images/bnb-logo.png" alt="BNB" class="user-avtar wid-35" />
                                        </div>
                                        <div class="flex-grow-1 ms-3">
                                            <h6 class="mb-1 wallet"></h6>
                                            <span class="main_balance">0.00000000 BNB</span>
                                        </div>
                                    </div>
                                
                                    <hr class="border-secondary border-opacity-50" />
                                    <div class="connect-wallet">  
                                        <div class="d-grid mb-3">
                                            <a href="javascript:connectwallet()" class="btn btn-primary">
                                                <svg class="pc-icon me-2">
                                                    <use xlink:href="#custom-logout-1-outline"></use>
                                                </svg>
                                                Connect Wallet
                                            </a>
                                        </div>
                                    </div>    
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>
            </div> 
        </div>    
    </header>

    <div class="offcanvas pc-announcement-offcanvas offcanvas-end" tabindex="-1" id="announcement" aria-labelledby="announcementLabel">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title" id="announcementLabel">What's new announcement?</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
            <!--<p class="text-span">Today</p>
            <div class="card mb-3">
                <div class="card-body">
                    <div class="align-items-center d-flex flex-wrap gap-2 mb-3">
                        <div class="badge bg-light-success f-12">Big News</div>
                        <p class="mb-0 text-muted">2 min ago</p>
                        <span class="badge dot bg-warning"></span>
                    </div>

                    <h5 class="mb-3">Able Pro is Redesigned</h5>
                    <p class="text-muted">Able Pro is completely renowed with high aesthetics User Interface.</p>
                    <img src="{{ URL::to('/') }}/assets/images/layout/img-announcement-1.png" alt="img" class="img-fluid mb-3" />

                    <div class="row">
                        <div class="col-12">
                            <div class="d-grid">
                                <a class="btn btn-outline-secondary" href="https://1.envato.market/c/1289604/275988/4415?subId1=phoenixcoded&amp;u=https%3A%2F%2Fthemeforest.net%2Fitem%2Fable-pro-responsive-bootstrap-4-admin-template%2F19300403" target="_blank">Check Now</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>-->
        </div>
    </div>
    <!-- [ Header ] end -->

    <!-- [ Main Content ] start -->
    @yield('content')
    <!-- [ Main Content ] end -->

    @unless($publicReadOnlyView ?? false)
    <nav class="fx-mobile-tabs" aria-label="Mobile navigation">
        <a href="{{ URL::to('/') }}/dashboard" class="fx-mobile-tab {{ request()->is('dashboard') ? 'active' : '' }}"><i class="ti ti-home"></i><span>Dashboard</span></a>
        <a href="{{ URL::to('/') }}/my-referral" class="fx-mobile-tab {{ request()->is('my-referral') ? 'active' : '' }}"><i class="ti ti-users"></i><span>Team</span></a>
        <a href="{{ URL::to('/') }}/slots" class="fx-mobile-tab {{ request()->is('slots', 'buy-robo') ? 'active' : '' }}"><i class="ti ti-arrow-up-circle"></i><span>Activate</span></a>
        <a href="{{ URL::to('/') }}/slot-tree" class="fx-mobile-tab {{ request()->is('slot-tree') ? 'active' : '' }}"><i class="ti ti-layout-grid"></i><span>My Slots</span></a>
        <a href="{{ URL::to('/') }}/veyrix-wallet" class="fx-mobile-tab {{ request()->is('veyrix-wallet') ? 'active' : '' }}"><i class="ti ti-wallet"></i><span>Wallet</span></a>
    </nav>
    <script>
        // Bottom tabs must stay hidden while the slide-out sidebar is open
        // (it would otherwise sit on top of / under the sidebar overlay).
        // A MutationObserver on .pc-sidebar/body wasn't enough — pcoded.0.1.js
        // apparently toggles something this didn't catch — so this instead
        // just keeps re-checking the sidebar's actual on-screen box every
        // frame, which is correct no matter what the theme changes to show it.
        (function () {
            var sidebar = document.querySelector('.pc-sidebar');
            var tabs = document.querySelector('.fx-mobile-tabs');
            if (!sidebar || !tabs) { return; }

            function isSidebarOnScreen() {
                var rect = sidebar.getBoundingClientRect();
                if (rect.width === 0 || rect.height === 0) { return false; }
                var style = window.getComputedStyle(sidebar);
                if (style.visibility === 'hidden' || style.display === 'none' || parseFloat(style.opacity) === 0) { return false; }
                return rect.right > 0 && rect.left < window.innerWidth;
            }

            // Debounced: a real sidebar open/close is a CSS transition lasting
            // 150-300ms, so only acting once a state has held for 150ms avoids
            // ever toggling display:none on the tabs mid-tap from a one-frame
            // layout blip (e.g. right as a new page finishes rendering) — that
            // was silently swallowing taps on the tabs, Dashboard included
            // (a touch's click never fires if its target gets display:none
            // between touchstart and touchend).
            var appliedHidden = false;
            var pendingHidden = null;
            var pendingSince = 0;

            function loop(now) {
                var current = isSidebarOnScreen();
                if (current !== appliedHidden) {
                    if (pendingHidden !== current) {
                        pendingHidden = current;
                        pendingSince = now;
                    } else if (now - pendingSince > 150) {
                        appliedHidden = current;
                        tabs.classList.toggle('fx-hide-for-sidebar', appliedHidden);
                    }
                } else {
                    pendingHidden = null;
                }
                requestAnimationFrame(loop);
            }
            requestAnimationFrame(loop);
        })();
    </script>
    @endunless
    
    <footer class="pc-footer">
        <div class="footer-wrapper container-fluid">
            <div class="row">
                <div class="col my-1">
                    <p class="m-0">Copyright &#169; {{ date("Y") }} Veyrix. All Rights Reserved.</p>
                </div>
            </div>
        </div>
    </footer> 

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>

    <!-- [Page Specific JS] start -->
    <script src="{{ URL::to('/') }}/assets/js/plugins/apexcharts.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/pages/dashboard-default.js"></script>
    <!-- [Page Specific JS] end -->

    <!-- Required Js -->
    <script src="{{ URL::to('/') }}/assets/js/plugins/popper.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/simplebar.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/bootstrap.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/fonts/custom-font.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/pcoded.0.1.js?v=3"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/feather.min.js"></script> 

    <script src="{{ URL::to('/') }}/assets/js/plugins/jquery.dataTables.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/dataTables.bootstrap5.min.js"></script>

    <script src="{{ URL::to('/') }}/assets/common/alert/cute-alert.js"></script>

    <script src="{{ URL::to('/') }}/assets/common/js/QuickRequest.min.js"></script>

    <script src="{{ URL::to('/') }}/assets/common/js/web3.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/common/js/ethers-v4.min.js"></script>
    
    <script src="{{ URL::to('/') }}/assets/common/js/jquery.blockUI.js"></script>
    <script>
        // Finex BSC network defaults for wallet connect (testnet=97, mainnet=56)
        window.bscChainId = {{ (int) config('blockchain.chain_id', 97) }};
        window.finexUsdtAddress = @json(config('blockchain.usdt_address', ''));
        window.finexVaultAddress = @json(config('blockchain.vault_address', ''));
    </script>
    <script src="{{ URL::to('/') }}/assets/common/js/common.0.9.js?v=1"></script>

    @php
        $vxChainOn = !($publicReadOnlyView ?? false) && app(\App\Services\Veyrix\Chain\VeyrixChain::class)->enabled();
    @endphp
    @if($vxChainOn)
        {{-- Chain mode: wallet helper for every member page (no secret in the config) --}}
        @php
            $vxChainCfg = app(\App\Services\Veyrix\Chain\VeyrixChain::class)->jsConfig();
            // the sponsor to join with when the member is not on the contract yet
            if (Auth::check()) {
                $vxChainCfg['sponsorWallet'] = app(\App\Services\Veyrix\Chain\VeyrixChain::class)->sponsorWalletFor(Auth::user());
            }
        @endphp
        <script>window.veyrixChain = @json($vxChainCfg);</script>
        <script src="{{ URL::to('/') }}/assets/common/js/veyrix-chain.0.1.js?v=3"></script>
        @include('users.veyrix.partials.chain-join')
    @endif

    @yield('jscontent')
</body>
</html>