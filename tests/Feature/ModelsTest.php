<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;
use RefactorCircus\Keystone\Models\Concerns\DispatchesModelEvents;
use RefactorCircus\Keystone\Testing\FakePermissions;
use RefactorCircus\Spotlight\Domains\Destination\Events\DestinationCursorCreatingEvent;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventCreatingEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use Workbench\Database\Factories\UserFactory;

/*
 * The models (the Tables design, criterion 18): tables and connection from
 * config, the tracked event's columns and casts, retention through
 * MassPrunable, every lifecycle hook as its own event, and the bundled
 * policies' permissions (criterion 32).
 */

const SPOTLIGHT_MODEL_HOOKS = ['retrieved', 'creating', 'created', 'updating', 'updated', 'saving', 'saved', 'deleting', 'deleted', 'replicating'];

/**
 * Record every lifecycle event fired, as `{Model}.{hook}`.
 *
 * @return ArrayObject<int, string>
 */
function recordSpotlightLifecycle(): ArrayObject
{
    /** @var ArrayObject<int, string> $fired */
    $fired = new ArrayObject;

    Event::listen(ModelLifecycleEvent::class, function (ModelLifecycleEvent $event) use ($fired): void {
        $fired->append(class_basename($event->model()).'.'.$event->hook());
    });

    return $fired;
}

it('reads each model\'s table from spotlight.tables', function (string $model, string $key, string $default): void {
    expect((new $model)->getTable())->toBe($default);

    config()->set("spotlight.tables.{$key}", 'acme_'.$key);

    expect((new $model)->getTable())->toBe('acme_'.$key);
})->with([
    [TrackedEventModel::class, 'tracked_events', 'spotlight_tracked_events'],
    [DestinationCursorModel::class, 'destination_cursors', 'spotlight_destination_cursors'],
]);

it('uses the spotlight connection unless the model is given one', function (string $model): void {
    expect((new $model)->getConnectionName())->toBeNull();

    // A real connection, so the teardown's rollback can run on it.
    config()->set('database.connections.analytics', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    config()->set('spotlight.database.connection', 'analytics');

    expect((new $model)->getConnectionName())->toBe('analytics')
        ->and((new $model)->setConnection('testing')->getConnectionName())->toBe('testing');
})->with([TrackedEventModel::class, DestinationCursorModel::class]);

it('stores a tracked event for its user, with array properties and context', function (): void {
    $user = UserFactory::new()->create();
    Carbon::setTestNow('2026-12-10 09:30:00');

    $event = TrackedEventModel::factory()->forUser($user)->create([
        'event' => 'Order Completed',
        'properties' => ['order_id' => 'A-1', 'total' => 42.5, 'items' => [['sku' => 'X']]],
        'context' => ['surface' => 'http', 'source_event' => 'App\\Events\\OrderCompleted'],
        'occurred_at' => now()->subMinute(),
    ]);

    $stored = TrackedEventModel::query()->findOrFail($event->id);

    expect($stored->id)->toBeInt()
        ->and($stored->uuid)->toBe($event->uuid)
        ->and($stored->user_type)->toBe($user->getMorphClass())
        ->and($stored->user_id)->toBe((string) $user->getKey())
        ->and($stored->user?->is($user))->toBeTrue()
        ->and($stored->properties)->toBe(['order_id' => 'A-1', 'total' => 42.5, 'items' => [['sku' => 'X']]])
        ->and($stored->context)->toBe(['surface' => 'http', 'source_event' => 'App\\Events\\OrderCompleted'])
        ->and($stored->occurred_at->toDateTimeString())->toBe('2026-12-10 09:29:00')
        ->and($stored->created_at?->toDateTimeString())->toBe('2026-12-10 09:30:00')
        ->and($stored->getAttributes())->not->toHaveKey('updated_at');
});

it('assigns a uuid when none is given, and keeps one that is', function (): void {
    $generated = TrackedEventModel::factory()->create(['uuid' => null]);
    $given = TrackedEventModel::factory()->create(['uuid' => '0195f3b0-0000-7000-8000-0000000000aa']);

    expect(Str::isUuid($generated->uuid))->toBeTrue()
        ->and($given->uuid)->toBe('0195f3b0-0000-7000-8000-0000000000aa')
        ->and($given->id)->toBeInt();
});

it('routes tracked events by uuid, never by the internal id', function (): void {
    $event = TrackedEventModel::factory()->create();

    expect($event->getRouteKeyName())->toBe('uuid')
        ->and($event->getRouteKey())->toBe($event->uuid)
        ->and($event->getIncrementing())->toBeTrue()
        ->and($event->getKeyType())->toBe('int');
});

it('keys a cursor by destination, starting at position 0', function (): void {
    $cursor = DestinationCursorModel::query()->create(['destination' => 'segment']);
    $stored = DestinationCursorModel::query()->findOrFail('segment');

    expect($cursor->getKeyName())->toBe('destination')
        ->and($cursor->getIncrementing())->toBeFalse()
        ->and($stored->position)->toBe(0)
        ->and($stored->last_run_id)->toBeNull();

    $stored->update(['position' => 120, 'last_run_id' => '01JF0000000000000000000000']);

    expect($stored->fresh()?->position)->toBe(120)
        ->and($stored->fresh()?->last_run_id)->toBe('01JF0000000000000000000000');
});

it('fires every lifecycle hook of each model as its own event', function (string $model, string $prefix): void {
    $fired = recordSpotlightLifecycle();

    $record = $model::factory()->create();
    $loaded = $model::query()->findOrFail($record->getKey());
    $loaded->forceFill($model === TrackedEventModel::class ? ['event' => 'Order Refunded'] : ['position' => 5])->save();
    $loaded->replicate();
    $loaded->delete();

    $expected = array_map(fn (string $hook): string => "{$prefix}Model.{$hook}", SPOTLIGHT_MODEL_HOOKS);

    expect(array_values(array_unique($fired->getArrayCopy())))->toEqualCanonicalizing($expected);

    $map = (fn (): array => $this->dispatchesEvents)->call(new $model);

    foreach (SPOTLIGHT_MODEL_HOOKS as $hook) {
        expect($map[$hook] ?? null)->toBe(str_replace('\\Models\\'.$prefix.'Model', '\\Events\\'.$prefix.ucfirst($hook).'Event', $model));
    }

    expect(class_uses_recursive($model))->toContain(DispatchesModelEvents::class);
})->with([
    'tracked event' => [TrackedEventModel::class, 'TrackedEvent'],
    'destination cursor' => [DestinationCursorModel::class, 'DestinationCursor'],
]);

it('hands each lifecycle event its model under the entity\'s name', function (): void {
    $events = [];

    Event::listen(TrackedEventCreatingEvent::class, function (TrackedEventCreatingEvent $event) use (&$events): void {
        $events[] = $event;
    });
    Event::listen(DestinationCursorCreatingEvent::class, function (DestinationCursorCreatingEvent $event) use (&$events): void {
        $events[] = $event;
    });

    $tracked = TrackedEventModel::factory()->create();
    $cursor = DestinationCursorModel::factory()->create();

    expect($events)->toHaveCount(2)
        ->and($events[0]->trackedEvent)->toBe($tracked)
        ->and($events[0]->model())->toBe($tracked)
        ->and($events[0]->hook())->toBe('creating')
        ->and($events[1]->destinationCursor)->toBe($cursor)
        ->and($events[1]->model())->toBe($cursor);
});

it('lets a creating listener stop a tracked event being stored', function (): void {
    Event::listen(TrackedEventCreatingEvent::class, fn (): bool => false);

    expect(TrackedEventModel::factory()->make()->save())->toBeFalse()
        ->and(TrackedEventModel::query()->count())->toBe(0);
});

it('prunes tracked events older than retention_days, by occurred_at', function (): void {
    Carbon::setTestNow('2026-12-10 12:00:00');
    config()->set('spotlight.retention_days', 30);

    $old = TrackedEventModel::factory()->create(['occurred_at' => now()->subDays(31)]);
    $kept = TrackedEventModel::factory()->create(['occurred_at' => now()->subDays(29)]);

    expect(class_uses_recursive(TrackedEventModel::class))->toContain(MassPrunable::class)
        ->and((new TrackedEventModel)->prunable()->toRawSql())->toContain('occurred_at')
        ->and((new TrackedEventModel)->pruneAll())->toBe(1)
        ->and(TrackedEventModel::query()->pluck('uuid')->all())->toBe([$kept->uuid])
        ->and(TrackedEventModel::query()->whereKey($old->id)->exists())->toBeFalse();
});

it('keeps every tracked event when retention_days is null', function (): void {
    config()->set('spotlight.retention_days', null);

    TrackedEventModel::factory()->create(['occurred_at' => now()->subYears(10)]);

    expect((new TrackedEventModel)->pruneAll())->toBe(0)
        ->and(TrackedEventModel::query()->count())->toBe(1);
});

it('lets only holders of spotlight.events.view read tracked events', function (): void {
    $permissions = FakePermissions::install();
    $reader = UserFactory::new()->create();
    $other = UserFactory::new()->create();
    $own = TrackedEventModel::factory()->forUser($other)->create();

    $permissions->grant($reader, 'spotlight.events.view');

    expect(Gate::forUser($reader)->allows('viewAny', TrackedEventModel::class))->toBeTrue()
        ->and(Gate::forUser($reader)->allows('view', $own))->toBeTrue()
        ->and(Gate::forUser($other)->allows('viewAny', TrackedEventModel::class))->toBeFalse()
        // Stored properties may hold PII: even a user's own events need the permission.
        ->and(Gate::forUser($other)->allows('view', $own))->toBeFalse()
        ->and(Gate::forUser(null)->allows('viewAny', TrackedEventModel::class))->toBeFalse();
});

it('lets only holders of spotlight.users.forget forget a user', function (): void {
    $permissions = FakePermissions::install();
    $admin = UserFactory::new()->create();
    $reader = UserFactory::new()->create();

    $permissions->grant($admin, 'spotlight.users.forget')->grant($reader, 'spotlight.events.view');

    expect(Gate::forUser($admin)->allows('forget', TrackedEventModel::class))->toBeTrue()
        ->and(Gate::forUser($reader)->allows('forget', TrackedEventModel::class))->toBeFalse();
});

it('lets only holders of spotlight.destinations.view read destinations', function (): void {
    $permissions = FakePermissions::install();
    $reader = UserFactory::new()->create();
    $other = UserFactory::new()->create();
    $cursor = DestinationCursorModel::factory()->create();

    $permissions->grant($reader, 'spotlight.destinations.view')->grant($other, 'spotlight.events.view');

    expect(Gate::forUser($reader)->allows('viewAny', DestinationCursorModel::class))->toBeTrue()
        ->and(Gate::forUser($reader)->allows('view', $cursor))->toBeTrue()
        ->and(Gate::forUser($other)->allows('viewAny', DestinationCursorModel::class))->toBeFalse()
        ->and(Gate::forUser($other)->allows('view', $cursor))->toBeFalse();
});
