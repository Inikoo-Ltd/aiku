<?php

/*
 * author Louis Perez
 * created on 15-01-2026-10h-44m
 * github: https://github.com/louis-perez
 * copyright 2026
*/

use App\Actions\SysAdmin\UI\Auth\Show2FA;
use App\Actions\SysAdmin\UI\Auth\Show2FARequired;
use App\Actions\SysAdmin\UI\Auth\ShowPasskeyCheck;
use App\Actions\SysAdmin\UI\Auth\Validate2FA;
use App\Actions\SysAdmin\UI\Auth\ValidateAndSave2FA;
use Illuminate\Support\Facades\Route;
use Laravel\Passkeys\Http\Controllers\PasskeyConfirmationController;
use App\Actions\UI\Profile\View2FAProfile;
use App\Http\Middleware\TwoFAMiddleware;

Route::middleware('auth')->group(function () {

    Route::get('passkey-check', ShowPasskeyCheck::class)->name('login.show_passkey');
    Route::get('passkeys/confirm/options', [PasskeyConfirmationController::class, 'index'])->middleware('throttle:6,1')->name('passkey.confirm-options');
    Route::post('passkeys/confirm', [PasskeyConfirmationController::class, 'store'])->middleware('throttle:6,1')->name('passkey.confirm');

    Route::get('two-factor', Show2FA::class)->name('login.show2fa');
    Route::post('two-factor', Validate2FA::class)->name('login.auth2fa');


    Route::get('profile/2fa-qrcode', View2FAProfile::class)->name('profile.2fa-qrcode');
    Route::get('two-factor/required', Show2FARequired::class)->middleware(TwoFAMiddleware::class)->name('login.require2fa');
    Route::post('two-factor/validate-save', ValidateAndSave2FA::class)->name('login.validate_save2fa');
});
