<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<link rel="shortcut icon" href="{{ URL::to('/') }}/assets/images/logo-lg.png" />

	<title>Login - : {{ env('APP_NAME') }}</title>

	<link rel="stylesheet" href="{{ URL::asset('assets/admin/js/jquery-ui/css/no-theme/jquery-ui-1.10.3.custom.min.css') }}"  id="style-resource-1">
	<link rel="stylesheet" href="{{ URL::asset('assets/admin/css/font-icons/entypo/css/entypo.css') }}"  id="style-resource-2">
	<link rel="stylesheet" href="{{ URL::asset('assets/admin/css/font-icons/entypo/css/animation.css') }}"  id="style-resource-3">
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Noto+Sans:400,700,400italic"  id="style-resource-4">
	<link rel="stylesheet" href="{{ URL::asset('assets/admin/css/neon.css') }}"  id="style-resource-5">
	<link rel="stylesheet" href="{{ URL::asset('assets/admin/css/custom.css') }}"  id="style-resource-6">
	<link rel="stylesheet" href="{{ URL::to('/') }}/assets/css/veyrix-auth-theme.css?v={{ time() }}">

	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.css" integrity="sha512-3pIirOrwegjM6erE5gPSwkUzO+3cTjpnV9lexlNZqvupR64iZBnOOTiiLPb9M36zpMScbmUNIcHUqKD47M719g==" crossorigin="anonymous" referrerpolicy="no-referrer" />
	
	<script src="{{ URL::asset('assets/admin/js/jquery-1.10.2.min.js') }}"></script>

	<style>
		.errorDiv{
		    background: red;
			line-height: 36px;
			border-radius: 8px;
			color: #fff;
		}
		/* Veyrix text wordmark — same treatment as admin/master.blade.php
		   and the member-facing sidebar, replacing the broken brand-logonew.png
		   reference (that file doesn't exist) here too. */
		.fx-brand {
			display: inline-flex;
			flex-direction: column;
			text-decoration: none !important;
			line-height: 1.05;
		}
		.fx-brand-name {
			font-weight: 800;
			font-size: 2rem;
			letter-spacing: 0.02em;
			background: linear-gradient(90deg, #0B3C8F, #087BFF 30%, #ffffff 50%, #00D9FF 70%, #0B3C8F);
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
			font-size: 0.68rem;
			font-weight: 700;
			letter-spacing: 0.1em;
			text-transform: uppercase;
			color: #9c9488;
			margin-top: 2px;
		}
		@keyframes vx-text-shine {
			0% { background-position: 200% 0; }
			100% { background-position: -200% 0; }
		}
		/* neon.css pulls .lockscreen-input up by -155px, calibrated for the
		   template's original small circular avatar thumb — our wide logo
		   box is much bigger, so that same negative margin was dragging the
		   whole login form (including the Log in button) up underneath the
		   header area, making the button visually unclickable. Not needed
		   any more now that the "avatar overlapping the header" look doesn't
		   apply to a wide logo. */
		.login-page .login-form .form-group.lockscreen-input {
			margin-top: 0;
		}
		/* .login-header is just the template's decorative "0% / logging
		   in..." demo progress bar — our real login (login.1.0.js) never
		   triggers the classes that would animate it, so at rest it was
		   only ever an empty ~110px dark box. The old negative margin above
		   used to hide that gap by pulling the form up over it; removing
		   the header outright is simpler and has the same end result. */
		.login-page .login-header {
			display: none;
		}
	</style>
</head>
<body class="page-body login-page is-lockscreen login-form-fall vx-auth">

<div class="login-container">

    <div class="login-header">

		<div class="login-content">
		  	<!-- progress bar indicator -->
			<div class="login-progressbar-indicator">
				<h3>0%</h3>
				<span>logging in...</span>
			</div>
	    </div>

    </div>

	<div class="login-form" id="login-form">

		<div class="login-content">

			<div name="form_lockscreen" id="form_lockscreen">
				<input type="hidden" value="{{ URL::to('/') }}" id="basePath"/>
				<input type="hidden" id="token" value="<?php echo csrf_token() ?>"/>

				<div class="form-group lockscreen-input">
					<div class="lockscreen-thumb">
					  <div class="fx-brand vx-admin-brand" style="align-items: center; border-radius: 14px; padding: 16px 20px;">
						<img src="{{ URL::to('/') }}/assets/images/veyrix-logo.png" alt="Veyrix" style="height: 92px; max-width: 70vw; width: auto; display: block;">
						<span class="fx-brand-tag">Admin Panel</span>
					  </div>
					  <div class="lockscreen-progress-indicator">0%</div>
				    </div>

					<div class="lockscreen-details">
						<h4>Administrator</h4>
						<span data-login-text="logging in..." id="login_text">logged off</span>
					</div>
				</div>

				<div id="errorDiv" class="form-group errorDiv" style="display:none;">
					<span id="errorMsg">
						Error goes here...
					</span>
				</div>

		        <div class="form-group">
                  <div class="input-group">
                    <div class="input-group-addon"> <i class="entypo-user"></i> </div>
                    <input type="text" class="form-control" name="username" id="username" placeholder="Username" autocomplete="off" />
                  </div>
				</div>
		          <br>
				<div class="form-group">
	              <div class="input-group">
                    <div class="input-group-addon"> <i class="entypo-key"></i> </div>
		            <input type="password" class="form-control" name="password" id="password" placeholder="Password" autocomplete="off" />
                  </div>
		        </div>
			    <div class="form-group">
					<button id="btnLogin" type="submit" class="btn btn-primary btn-block btn-login" style="text-align: center;">
						Log in
						<i class="entypo-login"></i>
					</button>
				</div>
		    </div>
	    </div>
	</div>

</div>

<script src="{{ URL::asset('assets/admin/js/gsap/main-gsap.js') }}" id="script-resource-1"></script>
<script src="{{ URL::asset('assets/admin/js/jquery-ui/js/jquery-ui-1.10.3.minimal.min.js') }}" id="script-resource-2"></script>
<script src="{{ URL::asset('assets/admin/js/bootstrap.min.js') }}" id="script-resource-3"></script>
<script src="{{ URL::asset('assets/admin/js/joinable.js') }}" id="script-resource-4"></script>
<script src="{{ URL::asset('assets/admin/js/resizeable.js') }}" id="script-resource-5"></script>
<script src="{{ URL::asset('assets/admin/js/neon-api.js') }}" id="script-resource-6"></script>
<script src="{{ URL::asset('assets/admin/js/jquery.validate.min.js') }}" id="script-resource-7"></script>
<script src="{{ URL::asset('assets/admin/js/neon-login.js') }}" id="script-resource-8"></script>
<script src="{{ URL::asset('assets/admin/js/neon-custom.js') }}" id="script-resource-9"></script>
<script src="{{ URL::asset('assets/admin/js/neon-demo.js') }}" id="script-resource-10"></script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js" integrity="sha512-VEd+nq25CkR676O+pLBnDW09R7VQX9Mdiij052gVCp5yVH3jGtH70Ho/UUv4mJDsEdTvqRCFZg0NKGiojGnUCw==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

<script src="{{ URL::asset('assets/admin/js/custom/common.js') }}"></script>
<script src="{{ URL::asset('assets/admin/js/custom/login.1.0.js') }}?v=2"></script>

</body>
</html>