<?php

use App\Http\Controllers\Settings\AvatarController;
use App\Http\Controllers\Settings\CabinetTokenController;
use App\Http\Controllers\Settings\CardController;
use App\Http\Controllers\Settings\CostumeController;
use App\Http\Controllers\Settings\CustomizeController;
use App\Http\Controllers\Settings\DeviceController;
use App\Http\Controllers\Settings\GameSettingsController;
use App\Http\Controllers\Settings\NotificationController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::get('settings', fn () => redirect()->route('profile.edit'));

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('settings/cards', [CardController::class, 'store'])->middleware('throttle:12,1')->name('cards.store');
    Route::patch('settings/online-status', [ProfileController::class, 'updateOnlineStatus'])->name('online-status.update');

    Route::get('settings/customize', [CustomizeController::class, 'edit'])->name('customize.edit');
    Route::patch('settings/customize', [CustomizeController::class, 'update'])->name('customize.update');
    Route::patch('settings/donchan-name', [CustomizeController::class, 'updateName'])->name('donchan-name.update');
    Route::patch('settings/donchan-title', [CustomizeController::class, 'updateTitle'])->name('donchan-title.update');
    Route::patch('settings/donchan-title-parts', [CustomizeController::class, 'updateTitleParts'])->name('donchan-title-parts.update');
    Route::patch('settings/donchan-official-title', [CustomizeController::class, 'updateOfficialTitle'])
        ->name('donchan-official-title.update');

    Route::get('settings/costumes', [CostumeController::class, 'edit'])->name('costumes.edit');
    Route::patch('settings/costumes', [CostumeController::class, 'update'])->name('costumes.update');

    Route::get('settings/avatar', [AvatarController::class, 'edit'])->name('avatar.edit');
    Route::post('settings/avatar', [AvatarController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('avatar.update');

    Route::get('settings/game', [GameSettingsController::class, 'edit'])->name('game-settings.edit');
    Route::patch('settings/game', [GameSettingsController::class, 'update'])->name('game-settings.update');

    Route::get('settings/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::delete('settings/devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');

    Route::get('settings/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('settings/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::delete('settings/notifications', [NotificationController::class, 'clear'])->name('notifications.clear');
    Route::delete('settings/notifications/{notification}', [NotificationController::class, 'destroy'])->whereUuid('notification')->name('notifications.destroy');

});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::get('settings/cabinets', [CabinetTokenController::class, 'index'])->name('cabinet-tokens.index');
    Route::post('settings/cabinets/terms', [CabinetTokenController::class, 'acceptTerms'])->name('cabinet-tokens.terms');
    Route::post('settings/cabinets', [CabinetTokenController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('cabinet-tokens.store');
    Route::patch('settings/cabinets/{cabinet}/revoke', [CabinetTokenController::class, 'revoke'])->name('cabinet-tokens.revoke');
});
