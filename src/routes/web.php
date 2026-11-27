<?php

use Illuminate\Support\Facades\Route;
use Netweb\CallLogger\App\Http\Controllers\CallLogController;
use Netweb\CallLogger\App\Http\Controllers\ClickToCallController;
use Netweb\CallLogger\App\Http\Controllers\ConnectController;
use Netweb\CallLogger\App\Http\Controllers\DeviceListController;

Route::middleware(config('call-logger.connect_page.middleware'))->group(function () {
    Route::get(config('call-logger.connect_page.path'), [ConnectController::class, 'show'])
        ->name('call-logger.connect');

    $calls = trim(config('call-logger.connect_page.calls_path', 'call-tracker/calls'), '/');
    Route::get($calls, [CallLogController::class, 'index'])->name('call-logger.calls');
    Route::get("{$calls}/{id}/recording", [CallLogController::class, 'recording'])
        ->whereNumber('id')->name('call-logger.calls.recording');

    Route::post('call-tracker/leads/{id}/call', [ClickToCallController::class, 'store'])
        ->whereNumber('id')->middleware('throttle:10,1')->name('call-logger.leads.call');

    Route::get('call-tracker/devices', [DeviceListController::class, 'index'])->name('call-logger.devices');
    Route::post('call-tracker/devices/{id}/toggle', [DeviceListController::class, 'toggle'])
        ->whereNumber('id')->name('call-logger.devices.toggle');
});

// Public: the privacy policy linked from the Google Play listing.
Route::middleware('web')->get('call-tracker/privacy', fn() => view('call-logger::privacy', [
    'appName' => config('call-logger.app_name', 'Lefroy Call Tracker'),
    'contact' => config('call-logger.privacy_contact'),
    'retentionMonths' => (int) (\Netweb\CallLogger\App\Models\CallLoggerSetting::allSettings()['retention_months'] ?? 0),
]))->name('call-logger.privacy');
