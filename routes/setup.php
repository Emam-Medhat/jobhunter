<?php

use App\Http\Controllers\SetupController;
use Illuminate\Support\Facades\Route;

// Registered only while SETUP_TOKEN is set. See app/Http/Controllers/SetupController.php and FREE-HOST.md.
if (class_exists(SetupController::class) && SetupController::token() !== '') {
    Route::middleware('throttle:10,1')->group(function () {
        Route::get('/_setup/{token}', [SetupController::class, 'show']);
        Route::post('/_setup/{token}', [SetupController::class, 'run']);
    });
}
