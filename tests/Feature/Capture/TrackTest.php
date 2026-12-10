<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Jobs\RecordTrackedEventJob;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Enums\TrackedEventName;
use RefactorCircus\Spotlight\Facades\Spotlight;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;

/*
 * Spotlight::track() (criteria 3, 5, 13, 14 and 36): the same capture as an
 * event, from code, for the given user or the signed-in one.
 */

it('records the event for the given user and returns it', function (): void {
    Carbon::setTestNow('2026-12-09 14:49:00');
    $user = Capture::user();

    $tracked = Spotlight::track('Report Exported', ['format' => 'csv'], $user);

    $rows = Capture::rows();

    expect($rows)->toHaveCount(1)
        ->and($tracked)->toBeInstanceOf(TrackedEventModel::class)
        ->and($tracked?->exists)->toBeTrue()
        ->and($tracked?->uuid)->toBe($rows[0]->uuid)
        ->and($rows[0]->event)->toBe('Report Exported')
        ->and($rows[0]->properties)->toBe(['format' => 'csv'])
        ->and($rows[0]->user_id)->toBe((string) $user->getKey())
        ->and($rows[0]->occurred_at->toDateTimeString())->toBe('2026-12-09 14:49:00');
});

it('records the event for the signed-in user when none is given', function (): void {
    $user = Capture::user();
    $this->actingAs($user);

    Spotlight::track('Report Exported');

    expect(Capture::rows()[0]->user_id)->toBe((string) $user->getKey());
});

it('stores a BackedEnum name as its value', function (): void {
    Spotlight::track(TrackedEventName::OrderCompleted, [], Capture::user());

    expect(Capture::rows()[0]->event)->toBe('Order Completed');
});

it('returns the event it queued, not yet stored, when recording is queued', function (): void {
    config()->set('spotlight.queue.sync', false);
    Queue::fake();
    $user = Capture::user();

    $tracked = Spotlight::track('Report Exported', ['format' => 'csv'], $user);

    expect($tracked)->toBeInstanceOf(TrackedEventModel::class)
        ->and($tracked?->exists)->toBeFalse()
        ->and(Str::isUuid((string) $tracked?->uuid))->toBeTrue()
        ->and($tracked?->event)->toBe('Report Exported')
        ->and($tracked?->user_id)->toBe((string) $user->getKey())
        ->and(Capture::rows())->toBe([]);
    Queue::assertPushed(RecordTrackedEventJob::class, fn (RecordTrackedEventJob $job): bool => $job->data->uuid === $tracked?->uuid);
});
