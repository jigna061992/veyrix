<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Routes (prefix /admin) — Veyrix admin panel
|--------------------------------------------------------------------------
| Old Finex / stake / ROI / reward / swap admin routes were removed on
| 2026-12-16 (backup: veyrix-file-backups/removed-old-modules-2026-12-16).
| Module guide: docs/veyrix-admin-modules.md
*/

Route::controller(App\Http\Controllers\Admin\LoginController::class)->group(function () {
    Route::get('login', 'index')->name('admin.login');
    Route::post('process-admin-login', 'login');
});

Route::middleware('adminauth:admin')->group(function () {
    Route::get('home', [App\Http\Controllers\Admin\DashboardController::class, 'index']);

    Route::controller(App\Http\Controllers\Admin\CommonController::class)->group(function () {
        Route::get('change-password', 'cpassword');
        Route::post('process-change-password', 'changePassword');
    });

    // Member tools used by the Veyrix member page: login as member, edit profile
    Route::controller(App\Http\Controllers\Admin\MemberController::class)->group(function () {
        Route::post('process-back-login', 'backLogin');
        Route::get('edit-{id}-profile', 'editmember');
        Route::post('process-update-member', 'updateMemberDetails');
    });

    // Support tickets
    Route::controller(App\Http\Controllers\Admin\TicketController::class)->group(function () {
        Route::get('support-ticket', 'index');
        Route::get('get-all-support-ticket', 'getAllSupportTicket');
        Route::post('process-view-ticket-message', 'AdminViewTicketMessage');
        Route::post('process-send-ticket-message', 'AdminSendTicketMessage');
    });

    // Veyrix admin pages
    Route::controller(App\Http\Controllers\Admin\VeyrixAdminController::class)->group(function () {
        Route::get('veyrix-members', 'members');
        Route::get('veyrix-member/{id}', 'member')->whereNumber('id');
        Route::get('veyrix-slots', 'slots');
        Route::get('veyrix-tree', 'tree');
        Route::get('veyrix-purchases', 'purchases');
        Route::get('veyrix-mock-ledger', 'mockLedger');
        Route::get('veyrix-settings', 'settings');
        Route::get('veyrix-commissions', 'commissions');
        Route::get('veyrix-rebirth', 'rebirth');
        Route::get('veyrix-royalty', 'royalty');
        Route::get('veyrix-pool-run/{id}', 'poolRun')->whereNumber('id');
        Route::get('veyrix-withdrawals', 'withdrawals');
        Route::get('veyrix-reports', 'reports');
    });

    // Veyrix chain mode: contract status (read-only) + read events now
    Route::get('veyrix-chain', [App\Http\Controllers\Admin\VeyrixChainAdminController::class, 'index']);
    Route::post('veyrix-chain/sync', [App\Http\Controllers\Admin\VeyrixChainAdminController::class, 'sync']);

    // Veyrix admin actions
    Route::controller(App\Http\Controllers\Admin\VeyrixAdminActionController::class)->group(function () {
        Route::post('veyrix-member/{id}/credit-mock', 'creditMock')->whereNumber('id');
        Route::post('veyrix-member/{id}/activate-slot', 'activateSlot')->whereNumber('id');
        Route::post('veyrix-close-week', 'closeWeek');
        Route::post('veyrix-close-day', 'closeDay');
        Route::post('veyrix-settings', 'saveSettings');
        Route::post('veyrix-settings/reset', 'resetSettings');
    });

    Route::get('logout', function () {
        Auth::guard('admin')->logout();

        return redirect('/admin/login');
    });
});
