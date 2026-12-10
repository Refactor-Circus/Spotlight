<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\RecordTrackedEventAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\RecordTrackedEventData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventRecordingActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Jobs\RecordTrackedEventJob;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use Workbench\App\Models\User;

/*
 * RecordTrackedEventAction (criteria 3 and 15): it writes the captured data
 * as one row, idempotently on the uuid, so a retried job never stores a
 * second row, and announces itself with its event pair.
 */

function actionRecordData(User $user, string $uuid = '0193b5d4-0000-7000-8000-0000000000a1'): RecordTrackedEventData
{
    return new RecordTrackedEventData(
        uuid: $uuid,
        event: 'Order Completed',
        properties: ['order_id' => 'ord_1', 'items' => [['sku' => 'A-1']]],
        userType: $user->getMorphClass(),
        userKey: (string) $user->getKey(),
        context: ['surface' => 'http', 'correlation_id' => '0193b5d4-0000-7000-8000-0000000000c1'],
        occurredAt: Carbon::parse('2026-12-09 14:49:00')->toImmutable(),
    );
}

it('stores the data as one row and returns it', function (): void {
    Carbon::setTestNow('2026-12-09 14:50:00');
    $user = Capture::user();

    $tracked = app(RecordTrackedEventAction::class)->execute(actionRecordData($user));

    $rows = Capture::rows();

    expect($rows)->toHaveCount(1)
        ->and($tracked)->toBeInstanceOf(TrackedEventModel::class)
        ->and($tracked->is($rows[0]))->toBeTrue()
        ->and($rows[0]->uuid)->toBe('0193b5d4-0000-7000-8000-0000000000a1')
        ->and($rows[0]->event)->toBe('Order Completed')
        ->and($rows[0]->properties)->toBe(['order_id' => 'ord_1', 'items' => [['sku' => 'A-1']]])
        ->and($rows[0]->context)->toBe(['surface' => 'http', 'correlation_id' => '0193b5d4-0000-7000-8000-0000000000c1'])
        ->and($rows[0]->user?->is($user))->toBeTrue()
        ->and($rows[0]->occurred_at->toDateTimeString())->toBe('2026-12-09 14:49:00')
        ->and($rows[0]->created_at?->toDateTimeString())->toBe('2026-12-09 14:50:00');
});

it('stores one row when the same data is recorded twice', function (): void {
    $user = Capture::user();
    $action = app(RecordTrackedEventAction::class);

    $first = $action->execute(actionRecordData($user));
    $second = $action->execute(actionRecordData($user));

    expect(Capture::rows())->toHaveCount(1)
        ->and($second->is($first))->toBeTrue();
});

it('stores one row when a job is retried with the same data', function (): void {
    $job = new RecordTrackedEventJob(actionRecordData(Capture::user()));

    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);

    expect(Capture::rows())->toHaveCount(1);
});

it('dispatches its starting event with the data and its finished event with the row', function (): void {
    Event::fake([TrackedEventRecordingActionEvent::class, TrackedEventRecordedActionEvent::class]);
    $data = actionRecordData(Capture::user());

    $tracked = app(RecordTrackedEventAction::class)->execute($data);

    Event::assertDispatched(TrackedEventRecordingActionEvent::class, fn (TrackedEventRecordingActionEvent $event): bool => $event->data === $data);
    Event::assertDispatched(TrackedEventRecordedActionEvent::class, fn (TrackedEventRecordedActionEvent $event): bool => $event->trackedEvent->is($tracked));
});

it('announces the recorded event only once the surrounding transaction commits', function (): void {
    $user = Capture::user();
    $heard = 0;

    Event::listen(TrackedEventRecordedActionEvent::class, function () use (&$heard): void {
        $heard++;
    });

    DB::transaction(function () use ($user, &$heard): void {
        app(RecordTrackedEventAction::class)->execute(actionRecordData($user));

        expect($heard)->toBe(0);
    });

    expect($heard)->toBe(1);
});
