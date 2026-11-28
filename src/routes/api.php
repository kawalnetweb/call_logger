<?php

use Illuminate\Support\Facades\Route;
use Lefroy\CallLogger\App\Http\Controllers\Api\AuthController;
use Lefroy\CallLogger\App\Http\Controllers\Api\CallController;
use Lefroy\CallLogger\App\Http\Controllers\Api\CallRequestController;
use Lefroy\CallLogger\App\Http\Controllers\Api\DeviceController;
use Lefroy\CallLogger\App\Http\Controllers\Api\EnquiryController;
use Lefroy\CallLogger\App\Http\Controllers\Api\FollowUpController;

// Not in the host's `api` group: its throttle is keyed by IP, which every phone
// on the office connection would share. The package's own limiters are used instead.
Route::prefix(config('call-logger.route_prefix'))->as('call-logger.api.')->group(function () {
    // Public: lets the app confirm a scanned setup QR code points at a call tracking CRM.
    Route::get('info', [DeviceController::class, 'info'])->middleware('throttle:30,1')->name('info');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:call-logger-login')->name('login');

    Route::middleware(['throttle:call-logger-api', 'auth:sanctum', 'call-logger.auth'])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::get('config', [DeviceController::class, 'config'])->name('config');
        Route::post('heartbeat', [DeviceController::class, 'heartbeat'])->name('heartbeat');

        Route::post('calls', [CallController::class, 'store'])->name('calls.store');
        Route::post('calls/{id}/recording', [CallController::class, 'uploadRecording'])->whereNumber('id')->name('calls.recording');
        Route::patch('calls/{id}', [CallController::class, 'update'])->whereNumber('id')->name('calls.update');

        // Click-to-call
        Route::post('push-token', [CallRequestController::class, 'pushToken'])->name('push-token');
        Route::get('call-requests', [CallRequestController::class, 'index'])->name('call-requests.index');
        Route::post('call-requests/{id}/dialed', [CallRequestController::class, 'dialed'])->whereNumber('id')->name('call-requests.dialed');

        // Follow-ups screen
        Route::get('follow-ups', [FollowUpController::class, 'index'])->name('follow-ups.index');
        Route::post('follow-ups', [FollowUpController::class, 'store'])->name('follow-ups.store');
        Route::get('follow-ups/options', [FollowUpController::class, 'options'])->name('follow-ups.options');
        Route::get('leads', [FollowUpController::class, 'leads'])->name('leads.search');
        Route::get('leads/assigned-today', [FollowUpController::class, 'assignedToday'])->name('leads.assigned-today');

        // Enquiries section
        Route::get('enquiries', [EnquiryController::class, 'index'])->name('enquiries.index');
        Route::get('enquiries/form', [EnquiryController::class, 'form'])->name('enquiries.form');
        Route::get('enquiries/lookup', [EnquiryController::class, 'lookup'])->name('enquiries.lookup');
        Route::post('enquiries', [EnquiryController::class, 'store'])->name('enquiries.store');
        Route::get('leads/{id}', [FollowUpController::class, 'show'])->whereNumber('id')->name('leads.show');
        Route::get('leads/{id}/assignment', [EnquiryController::class, 'assignment'])->whereNumber('id')->name('leads.assignment');
        Route::post('leads/{id}/assignment', [EnquiryController::class, 'assign'])->whereNumber('id')->name('leads.assign');
        Route::get('leads/{id}/register', [EnquiryController::class, 'registerForm'])->whereNumber('id')->name('leads.register-form');
        Route::post('leads/{id}/register', [EnquiryController::class, 'register'])->whereNumber('id')->name('leads.register');
    });
});
