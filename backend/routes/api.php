<?php

use App\Http\Controllers\V1\AvailabilityController;
use App\Http\Controllers\V1\BookingController;
use App\Http\Controllers\V1\VoiceSessionController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json(['status' => 'ok']);
});

Route::prefix('v1')->name('v1.')->middleware('throttle:api')->group(function () {
    Route::post('/demo/sessions', [VoiceSessionController::class, 'store'])
        ->name('demo.sessions.store');
    Route::get('/internal/voice/bookings/{booking}', [BookingController::class, 'show'])
        ->whereNumber('booking')
        ->name('bookings.show');
    Route::post('/internal/voice/bookings', [BookingController::class, 'store'])
        ->name('bookings.store');
    Route::post('/internal/voice/availability', [AvailabilityController::class, 'store'])
        ->name('availability.store');
});
