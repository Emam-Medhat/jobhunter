<?php

use App\Http\Controllers\SetupController;
use Illuminate\Support\Facades\Route;

// Registered only while SETUP_TOKEN is set. See app/Http/Controllers/SetupController.php and FREE-HOST.md.
// No throttle middleware: the throttle store is the database cache table, which does not exist before the first migration.
// The 24+ character token compared in constant time is the guard.
if (class_exists(SetupController::class) && SetupController::token() !== '') {
    Route::get('/_setup/{token}', [SetupController::class, 'show']);
    Route::post('/_setup/{token}', [SetupController::class, 'run']);
}
