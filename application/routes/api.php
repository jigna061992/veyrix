<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes (prefix /api)
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::controller(App\Http\Controllers\Users\SignupController::class)->group(function () {
    Route::post('check-sponsor-id', 'checkSponorid');
    Route::post('submit-sign-up', 'submitSignup');
});
