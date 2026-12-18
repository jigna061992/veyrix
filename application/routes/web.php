<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes — Veyrix member panel
|--------------------------------------------------------------------------
| Old Finex / stake / ROI / reward routes were removed on 2026-12-16
| (backup: veyrix-file-backups/removed-old-modules-2026-12-16).
*/

Route::controller(App\Http\Controllers\Users\SigninController::class)->group(function () {
    Route::get('/', 'signin')->name('home');
    Route::get('sign-in', 'signin')->name('sign-in');
    Route::get('forgot-password', 'forgotpass')->name('forgot-password');
    // Public read-only dashboard lookup by System ID or wallet (Login page tabs)
    Route::get('view-member-dashboard', 'publicMemberDashboard')->name('view-member-dashboard');
    Route::post('sign-in-message', 'signinMessage');
    Route::post('submit-sign-in', 'submitSignin');
    Route::post('submit-forgot-password', 'submitForgotPassword');
});

Route::controller(App\Http\Controllers\Users\SignupController::class)->group(function () {
    Route::get('sign-up', 'signup')->name('sign-up');
    Route::post('check-sponsor-id', 'checkSponorid');
    Route::post('submit-sign-up', 'submitSignup');
});

Route::group(['middleware' => 'auth'], function () {
    Route::get('dashboard', [App\Http\Controllers\Users\DashboardController::class, 'index'])->name('dashboard');

    Route::controller(App\Http\Controllers\Users\UserController::class)->group(function () {
        Route::get('update-profile', 'index')->name('update-profile');
        Route::get('change-password', 'restpass')->name('change-password');
        Route::get('secure-account', 'secureaccount')->name('secure-account');
        Route::post('submit-update-profile', 'submitUpdateProfile');
        Route::post('submit-update-password', 'submitUpdatePassword');
        Route::post('submit-2fa-code', 'submit2Fa');
    });

    // My Team
    Route::controller(App\Http\Controllers\Users\ReportController::class)->group(function () {
        Route::get('my-referral', 'myreferral')->name('my-referral');
        Route::get('downline-report/{leg}', 'downlinerep')->name('downline-report');
        Route::get('get-referral-report', 'getReferralList');
        Route::get('get-downline-report', 'getDownlineList');
    });

    // Veyrix slots
    Route::controller(App\Http\Controllers\Users\VeyrixSlotController::class)->group(function () {
        Route::get('slots', 'activate')->name('veyrix-slots');
        Route::get('buy-robo', 'activate')->name('buy-robo'); // old URL kept: many links use it
        Route::post('process-veyrix-slot-purchase', 'submit');
        Route::post('process-veyrix-mock-usdt-faucet', 'faucet');
        Route::get('slot-tree', 'tree')->name('veyrix-slot-tree');
        Route::get('slot-income', 'income')->name('veyrix-slot-income');
    });

    // Veyrix incomes: Rebirth, One Stroke, Weekly Salary / Reward / Lottery, Wallet, Withdraw
    // Chain mode: read new VeyrixCore events now (after a wallet transaction)
    Route::post('veyrix-chain/sync', [App\Http\Controllers\Users\VeyrixChainController::class, 'sync'])->middleware('throttle:30,1');
    // Chain mode: live Mock USDT balance of the member's wallet (dashboard)
    Route::get('veyrix-chain/wallet-balance', [App\Http\Controllers\Users\VeyrixChainController::class, 'walletBalance'])->middleware('throttle:60,1');

    Route::controller(App\Http\Controllers\Users\VeyrixIncomeController::class)->group(function () {
        Route::get('slot-rebirth', 'rebirth')->name('veyrix-rebirth');
        Route::get('one-stroke', 'oneStroke')->name('veyrix-one-stroke');
        Route::post('process-veyrix-one-stroke', 'oneStrokeSubmit');
        Route::get('weekly-salary', 'salary')->name('veyrix-weekly-salary');
        Route::get('weekly-reward', 'weeklyReward')->name('veyrix-weekly-reward');
        Route::get('weekly-lottery', 'lottery')->name('veyrix-weekly-lottery');
        Route::get('veyrix-wallet', 'wallet')->name('veyrix-wallet');
        Route::get('veyrix-withdraw', 'withdraw')->name('veyrix-withdraw');
        Route::post('process-veyrix-withdraw', 'withdrawSubmit');
    });

    // Support
    Route::controller(App\Http\Controllers\Users\TicketController::class)->group(function () {
        Route::get('create-ticket', 'index')->name('create-ticket');
        Route::post('submit-create-ticket', 'createTicket');
        Route::get('ticket/{status}/{title}', 'ticketindex');
        Route::get('get-ticket-history', 'getTicketList');
        Route::post('process-view-ticket-message', 'ViewTicketMessage');
        Route::post('process-send-ticket-message', 'SendTicketMessage');
    });

    Route::get('sign-out', function () {
        Auth::logout();

        return redirect('sign-in');
    });
});
