<!DOCTYPE html>
<html lang="en">
<head>
    <title>{{ $page_titel }}</title>

    <!-- [Meta] -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=0, minimal-ui">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    
    <!-- [Favicon] icon -->
    <link rel="icon" type="image/png" href="{{ URL::to('/') }}/assets/images/logo-lg.png"> <!-- [Font] Family -->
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

    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/common/alert/cute-style.css" >

    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/bg-animation.css" >

    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/gold-theme.css" >
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/veyrix-base.css?v=1" >
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/veyrix-user-theme.css?v={{ time() }}">
    <link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/veyrix-auth-theme.css?v={{ time() }}">

    <style>
        .toggle-password {
            float: right;
            cursor: pointer;
            margin-right: 20px;
            margin-top: -33px;
        }
        .fx-brand {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            text-decoration: none !important;
            line-height: 1.05;
        }
        .fx-brand-logo {
            height: 92px;
            width: auto;
            max-width: 100%;
            display: block;
        }
        .fx-brand-name {
            font-weight: 800;
            font-size: 2.1rem;
            letter-spacing: 0.02em;
            background: linear-gradient(90deg, var(--gt-gold-3, #061a5c), var(--gt-gold-2, #1e6bff) 30%, #ffffff 50%, var(--gt-gold-1, #19c8ff) 70%, var(--gt-gold-3, #061a5c));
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
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--gt-text-muted, #8fa8d8);
            margin-top: 4px;
        }
        .auth-form .card {
            border-radius: 1rem;
            backdrop-filter: blur(6px);
            /* Experiment: Veyrix glass card (dark blue), just for this
               page — redefining the same --gt-* variables gold-theme.css's
               card/heading/form-control rules already read from (exactly how
               veyrix-base.css itself reskins the whole site) scopes the swap to
               only this card, without touching the dark theme anywhere else. */
            --gt-card-bg: rgba(8, 24, 84, .62);
            --gt-card-border: #1e6bff;
            --gt-heading: #ffffff;
            --gt-text: #eaf2ff;
            --gt-text-muted: #8fa8d8;
            --gt-bg-elevated: #061a5c;
            --gt-border: rgba(30,107,255,.55);
            --gt-border-light: rgba(30,107,255,.7);
        }
        /* gold-theme.css's .form-control:hover hardcodes a dark literal
           (#1e1912) instead of reading --gt-bg-elevated like every other
           input state does — invisible on the old dark theme, but on this
           white card it turned the field black-on-black the instant your
           mouse passed over it while typing. Needs a selector this specific
           to win over that hardcoded rule. */
        .auth-form .card .form-control:hover {
            background-color: rgba(3, 11, 46, .75);
            color: #ffffff;
        }
        /* Connect Wallet (own account) / System ID / Wallet Address (public
           read-only lookup of ANY member, confirmed intentional — see
           SigninController::publicMemberDashboard()) — three switchable
           panes on the same login screen. */
        .fx-login-tabs {
            display: flex;
            gap: 0.4rem;
            margin-bottom: 1.25rem;
            background: rgba(30,107,255, 0.08);
            border-radius: 10px;
            padding: 0.3rem;
        }
        .fx-login-tab {
            flex: 1;
            text-align: center;
            padding: 0.5rem 0.4rem;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 700;
            cursor: pointer;
            color: var(--gt-text-muted, #8fa8d8);
            border: none;
            background: transparent;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .fx-login-tab.active {
            background: linear-gradient(120deg, #1e6bff, #19c8ff);
            color: #ffffff;
        }
        .fx-login-pane { display: none; }
        .fx-login-pane.active { display: block; }
        .fx-lookup-search-inline {
            display: flex;
            gap: 0.5rem;
        }
        .fx-lookup-search-inline .form-control { flex: 1; }
    </style>
</head>
<!-- [Head] end -->
<!-- [Body] Start -->

<body class="vx-auth" data-pc-preset="preset-8" data-pc-sidebar-caption="true" data-pc-direction="ltr" data-pc-theme_contrast="" data-pc-theme="light">
   
    <div class="glow-container">
       <div class="ball"></div>
       <div class="ball" style="--delay:-12s;--size:0.35;--speed:25s;"></div>
       <div class="ball" style="--delay:-10s;--size:0.3;--speed:15s;"></div> 
    </div>

    <input type="hidden" value="{{ URL::to('/') }}" id="basePath"/>
    <input type="hidden" id="token" value="{{ csrf_token() }}"/>
    
    <div class="loader-bg">
        <div class="loader-track">
            <div class="loader-fill"></div>
        </div>
    </div>

    <div class="auth-main">
        <div class="auth-wrapper v1">
            <div class="auth-form">
                <div class="card my-5">
                    <div class="card-body">
                        <div class="text-center">
                           <x-logo />
                        </div>

                        <div class="saprator my-3">
                            <span>Veyrix</span>
                        </div>

                        @if(session('lookup_error'))
                            <div class="alert alert-danger">{{ session('lookup_error') }}</div>
                        @endif

                        <!--<div class="fx-login-tabs">-->
                            <!--<button type="button" class="fx-login-tab active" data-pane="pane-connect">Connect Wallet</button>-->
                            <!--<button type="button" class="fx-login-tab" data-pane="pane-system-id">System ID</button>-->
                            <!--<button type="button" class="fx-login-tab" data-pane="pane-wallet-address">Wallet Address</button>-->
                        <!--</div>-->

                        <div id="pane-connect" class="fx-login-pane active">
                            <h4 class="text-center f-w-500 mb-3">Login your account</h4>

                            <x-input type="text" name="userwallet" id="userwallet" placeholder="Connect wallet address" value="" />

                            <div class="d-grid mt-4">
                                <button type="button" class="btn btn-info btn-connect">Connect Wallet</button>
                                <button type="button" class="btn btn-primary btn-submit" style="display: none;">Login</button>
                            </div>
                        </div>

                        <div id="pane-system-id" class="fx-login-pane">
                            <h4 class="text-center f-w-500 mb-1">View any member's dashboard</h4>
                           
                            <form method="GET" action="{{ URL::to('/') }}/view-member-dashboard" class="fx-lookup-search-inline">
                                <input type="text" name="system_id" class="form-control" placeholder="Enter System ID" maxlength="6" required>
                                <button type="submit" class="btn btn-primary"><i class="ti ti-search"></i></button>
                            </form>
                        </div>

                        <div id="pane-wallet-address" class="fx-login-pane">
                            <h4 class="text-center f-w-500 mb-1">View any member's dashboard</h4>
                            
                            <form method="GET" action="{{ URL::to('/') }}/view-member-dashboard" class="fx-lookup-search-inline">
                                <input type="text" name="wallet" class="form-control" placeholder="0x..." required>
                                <button type="submit" class="btn btn-primary"><i class="ti ti-search"></i></button>
                            </form>
                        </div>

                        <div class="d-flex justify-content-between align-items-end mt-4">
                            <h6 class="f-w-500 mb-0">Don't have an Account?</h6> <a href="{{ URL::to('/') }}/sign-up" class="link-primary">Create Account</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Required Js -->
    
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>

    <script src="{{ URL::to('/') }}/assets/js/plugins/popper.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/simplebar.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/bootstrap.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/fonts/custom-font.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/pcoded.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/plugins/feather.min.js"></script>

    <script src="{{ URL::to('/') }}/assets/common/js/ScrollMagic.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/common/js/particles.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/common/js/particles_set.0.3.js"></script>
    <script src="{{ URL::to('/') }}/assets/common/alert/cute-alert.js"></script>
    <script src="{{ URL::to('/') }}/assets/common/js/web3.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/common/js/ethers-v4.min.js"></script>
    <script src="{{ URL::to('/') }}/assets/common/js/jquery.blockUI.js"></script>
    <script src="{{ URL::to('/') }}/assets/common/js/common.0.8.js"></script>
    <script src="{{ URL::to('/') }}/assets/js/users/sign-in.0.5.js?v=3"></script>
    
    <script>
        $(".fx-login-tab").click(function () {
            var pane = $(this).data("pane");
            $(".fx-login-tab").removeClass("active");
            $(this).addClass("active");
            $(".fx-login-pane").removeClass("active");
            $("#" + pane).addClass("active");
        });

        $(".toggle-password").click(function() {
            
            $(this).toggleClass("fa-eye fa-eye-slash");
            
            input = $(this).parent().find("input");
            
            if (input.attr("type") == "password") {
                
                input.attr("type", "text");
                
            } else {
                
                input.attr("type", "password");
                
            }
        });
    </script>
</body>
</html>