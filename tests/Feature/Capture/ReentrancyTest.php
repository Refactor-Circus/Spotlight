<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Support\Reentrancy;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;

/*
 * The re-entrancy guard (criterion 12): nothing is captured while Spotlight
 * records, so a listener that tracks from inside recording cannot loop, and
 * the flag is cleared in a `finally`, so a failure does not leave capture
 * off. (The delivery half is tested with the flow.)
 */

beforeEach(function (): void {
    Capture::hostPackages();
});

it('captures nothing dispatched while an event is being recorded', function (): void {
    $user = Capture::user();
    $nested = 0;

    Event::listen(TrackedEventRecordingActionEvent::class, function () use ($user, &$nested): void {
        $nested++;
        event(new ProductViewedEvent($user, ['nested' => true]));
        Spotlight::track('Nested', [], $user);
    });
    Event::listen(TrackedEventRecordedActionEvent::class, function () use ($user): void {
        event(new ProductViewedEvent($user, ['nested' => true]));
    });

    event(new ProductViewedEvent($user));

    expect($nested)->toBe(1)
        ->and(Capture::rows())->toHaveCount(1)
        ->and(Capture::rows()[0]->properties)->toBe([]);

    // Capture works again once recording is over.
    event(new ProductViewedEvent($user));

    expect(Capture::rows())->toHaveCount(2);
});

it('captures again after recording threw', function (): void {
    Exceptions::fake();
    $user = Capture::user();
    $throw = true;

    Event::listen(TrackedEventRecordingActionEvent::class, function () use (&$throw): void {
        if ($throw) {
            $throw = false;

            throw new RuntimeException('A listener failed while recording.');
        }
    });

    event(new ProductViewedEvent($user));

    expect(Capture::rows())->toBe([])
        ->and(app(Reentrancy::class)->active())->toBeFalse();
    Exceptions::assertReportedCount(1);

    event(new ProductViewedEvent($user));

    expect(Capture::rows())->toHaveCount(1);
});

it('clears the flag when the guarded work throws', function (): void {
    $reentrancy = app(Reentrancy::class);

    expect(fn (): mixed => $reentrancy->during(function (): never {
        expect(app(Reentrancy::class)->active())->toBeTrue();

        throw new RuntimeException('Delivery failed.');
    }))->toThrow(RuntimeException::class, 'Delivery failed.')
        ->and($reentrancy->active())->toBeFalse();
});

it('returns null from Spotlight::track() while the guard is up', function (): void {
    $user = Capture::user();

    $tracked = app(Reentrancy::class)->during(fn (): mixed => Spotlight::track('Nested', [], $user));

    expect($tracked)->toBeNull()
        ->and(Capture::rows())->toBe([]);
});
