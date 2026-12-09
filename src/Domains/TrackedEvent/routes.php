<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Controllers\TrackedEventController;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Http\Controllers\UserController;

/*
 * Loaded inside Spotlight's API group (`spotlight.routes`). `POST /track`
 * authenticates with `spotlight.client.guards` in place of the group's
 * auth middleware, so a host can accept, say, web sessions there alone.
 */

$groupAuth = array_values(array_filter(
    (array) config('spotlight.routes.middleware', []),
    fn (mixed $middleware): bool => is_string($middleware) && ($middleware === 'auth' || str_starts_with($middleware, 'auth:')),
));

$guards = array_values(array_filter((array) config('spotlight.client.guards', ['api']), fn (mixed $guard): bool => is_string($guard) && $guard !== ''));
$clientAuth = 'auth'.($guards === [] ? '' : ':'.implode(',', $guards));

Route::middleware('spotlight.correlate')->group(function () use ($groupAuth, $clientAuth): void {
    $track = Route::post('track', [TrackedEventController::class, 'store'])->name('track.store');

    if ($groupAuth !== [$clientAuth]) {
        $track->withoutMiddleware($groupAuth)->middleware($clientAuth);
    }

    Route::get('events', [TrackedEventController::class, 'index'])->name('events.index');
    Route::get('events/{event}', [TrackedEventController::class, 'show'])->whereUuid('event')->name('events.show');
    Route::post('users/forget', [UserController::class, 'forget'])->name('users.forget');
});
