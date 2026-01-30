<?php

use App\Http\Controllers\Api\EventController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/events', [EventController::class, 'index'])
        ->name('api.events.index');
    Route::post('/events', [EventController::class, 'store'])
        ->name('api.events.store');
});
