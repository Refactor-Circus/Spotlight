<?php

declare(strict_types=1);

use RefactorCircus\Keen\Contracts\UnauditedActionEvent;
use RefactorCircus\Spotlight\Domains\Destination\Events\DestinationReplayedActionEvent;
use RefactorCircus\Spotlight\Domains\Destination\Events\DestinationReplayingActionEvent;
use RefactorCircus\Spotlight\Domains\Destination\Events\DestinationReplayingFailedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\EventTrackedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\EventTrackingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\EventTrackingFailedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordingFailedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventsPrunedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventsPruningActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventsPruningFailedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\UserForgettingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\UserForgettingFailedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\UserForgottenActionEvent;

/*
 * Keen auditing (criterion 17, D-019, D-031): the high-volume record and
 * track action events implement Keen's `UnauditedActionEvent`, and the
 * administrative ones (forget, replay, prune) do not, so Keen audits them.
 * Every Spotlight `*ActionEvent` must be listed here with its expectation,
 * so a new one cannot slip through unconsidered.
 */

/**
 * Every Spotlight action event class, by its file under src/.
 *
 * @return list<class-string>
 */
function spotlightActionEvents(): array
{
    $root = dirname(__DIR__, 2).'/src/';
    $classes = [];

    foreach ((array) glob($root.'Domains/*/Events/*ActionEvent.php') as $path) {
        $classes[] = 'RefactorCircus\\Spotlight\\'.str_replace(['/', '.php'], ['\\', ''], substr((string) $path, strlen($root)));
    }

    sort($classes);

    /** @var list<class-string> $classes */
    return $classes;
}

/**
 * Whether each action event is unaudited. Groups add their own events here.
 *
 * @return array<class-string, bool>
 */
function spotlightAuditExpectations(): array
{
    return [
        TrackedEventRecordingActionEvent::class => true,
        TrackedEventRecordingFailedActionEvent::class => true,
        TrackedEventRecordedActionEvent::class => true,
        EventTrackingActionEvent::class => true,
        EventTrackingFailedActionEvent::class => true,
        EventTrackedActionEvent::class => true,
        // Administrative: Keen audits them.
        UserForgettingActionEvent::class => false,
        UserForgettingFailedActionEvent::class => false,
        UserForgottenActionEvent::class => false,
        DestinationReplayingActionEvent::class => false,
        DestinationReplayingFailedActionEvent::class => false,
        DestinationReplayedActionEvent::class => false,
        TrackedEventsPruningActionEvent::class => false,
        TrackedEventsPruningFailedActionEvent::class => false,
        TrackedEventsPrunedActionEvent::class => false,
    ];
}

it('lists every Spotlight action event with its audit expectation', function (): void {
    expect(spotlightActionEvents())->toEqualCanonicalizing(array_keys(spotlightAuditExpectations()));
});

it('marks the record and track events unaudited and leaves the administrative ones audited', function (string $event, bool $unaudited): void {
    expect(is_subclass_of($event, UnauditedActionEvent::class))->toBe($unaudited);
})->with(fn (): array => array_map(
    fn (string $event, bool $unaudited): array => [$event, $unaudited],
    array_keys(spotlightAuditExpectations()),
    array_values(spotlightAuditExpectations()),
));
