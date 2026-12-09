<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Spotlight\Domains\Destination\Http\Controllers\DestinationController;

/*
 * Loaded inside Spotlight's API group (`spotlight.routes`).
 */

Route::middleware('spotlight.correlate')->group(function (): void {
    Route::get('destinations', [DestinationController::class, 'index'])->name('destinations.index');
});
