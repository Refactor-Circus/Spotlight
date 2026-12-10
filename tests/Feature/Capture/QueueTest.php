<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\RecordTrackedEventData;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Jobs\RecordTrackedEventJob;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Tests\Fixtures\Capture;
use RefactorCircus\Spotlight\Tests\Fixtures\Shop\Events\ProductViewedEvent;
use Workbench\App\Models\User;

/*
 * Capture before the queue (criteria 13 and 14): the event is captured on
 * the request, with no database or network work, and written by a queued
 * RecordTrackedEventJob once any open transaction commits; with
 * `queue.sync` on it is written inline instead. None of these tests run in
 * a wrapping RefreshDatabase transaction.
 */

beforeEach(function (): void {
    Capture::hostPackages();
    config()->set('spotlight.queue.sync', false);
});

/**
 * The one job pushed so far.
 */
function pushedRecordJob(): RecordTrackedEventJob
{
    $jobs = Queue::pushed(RecordTrackedEventJob::class);

    expect($jobs)->toHaveCount(1);

    /** @var RecordTrackedEventJob */
    return $jobs->first();
}

it('does no database work between the dispatch and the job being pushed', function (): void {
    $this->withoutAuditing();
    Queue::fake();
    $user = Capture::user();
    Passport::actingAs($user);

    /** @var list<string> $queries */
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    event(new ProductViewedEvent(properties: ['sku' => 'A-1']));

    expect($queries)->toBe([]);
    Queue::assertPushed(RecordTrackedEventJob::class, 1);
});

it('assigns the uuid and occurred_at at capture, not when the job runs', function (): void {
    Queue::fake();
    Carbon::setTestNow('2026-12-09 14:49:00');

    event(new ProductViewedEvent(Capture::user()));

    $job = pushedRecordJob();

    Carbon::setTestNow('2026-12-09 15:30:00');
    app()->call([$job, 'handle']);

    $row = Capture::rows()[0];

    expect($row->uuid)->toBe($job->data->uuid)
        ->and($row->occurred_at->toDateTimeString())->toBe('2026-12-09 14:49:00');
});

it('writes in a job on the configured connection and queue', function (): void {
    Queue::fake();
    config()->set('spotlight.queue.connection', 'analytics-redis');
    config()->set('spotlight.queue.queue', 'analytics');

    event(new ProductViewedEvent(Capture::user()));

    Queue::assertPushedOn('analytics', RecordTrackedEventJob::class, fn (RecordTrackedEventJob $job): bool => $job->connection === 'analytics-redis');
    expect(Capture::rows())->toBe([]);
});

it('writes inline and pushes nothing with queue.sync on', function (): void {
    Queue::fake();
    config()->set('spotlight.queue.sync', true);

    event(new ProductViewedEvent(Capture::user()));

    Queue::assertNothingPushed();
    expect(Capture::rows())->toHaveCount(1);
});

it('pushes the job only once the open transaction commits, and never on rollback', function (): void {
    Queue::fake();
    $user = Capture::user();

    DB::beginTransaction();
    event(new ProductViewedEvent($user));
    Queue::assertNothingPushed();
    DB::rollBack();
    Queue::assertNothingPushed();

    DB::beginTransaction();
    event(new ProductViewedEvent($user));
    Queue::assertNothingPushed();
    DB::commit();

    Queue::assertPushed(RecordTrackedEventJob::class, 1);
});

it('records inline only once the open transaction commits, and never on rollback', function (): void {
    config()->set('spotlight.queue.sync', true);
    $user = Capture::user();

    DB::transaction(function () use ($user): void {
        event(new ProductViewedEvent($user));

        expect(TrackedEventModel::query()->count())->toBe(0);
    });

    expect(Capture::rows())->toHaveCount(1);

    DB::beginTransaction();
    event(new ProductViewedEvent($user));
    DB::rollBack();

    expect(Capture::rows())->toHaveCount(1);
});

it('retries the job with tries and backoff', function (): void {
    $job = new RecordTrackedEventJob(queuedRecordData());

    expect($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([10, 60])
        ->and($job->afterCommit)->toBeTrue();
});

it('reports the exception when the job finally fails', function (): void {
    Exceptions::fake();
    $failure = new RuntimeException('The database is down.');

    (new RecordTrackedEventJob(queuedRecordData()))->failed($failure);

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e === $failure);
});

it('serialises only the redacted data, never a model or the event', function (): void {
    Queue::fake();
    $user = Capture::user();

    event(new ProductViewedEvent($user, ['sku' => 'A-1', 'password' => 'hunter2']));

    $payload = serialize(pushedRecordJob());

    expect($payload)->not->toContain(serializedObject(ProductViewedEvent::class))
        ->and($payload)->not->toContain(serializedObject(User::class))
        ->and($payload)->not->toContain(serializedObject(TrackedEventModel::class))
        ->and($payload)->not->toContain('ModelIdentifier')
        ->and($payload)->not->toContain('hunter2')
        ->and($payload)->toContain(serializedObject(RecordTrackedEventData::class));
});

/**
 * How `serialize()` writes an object of the class.
 */
function serializedObject(string $class): string
{
    return 'O:'.strlen($class).':"'.$class.'"';
}

function queuedRecordData(): RecordTrackedEventData
{
    return new RecordTrackedEventData(
        uuid: '0193b5d4-0000-7000-8000-000000000002',
        event: 'Product Viewed',
        properties: [],
        userType: 'user',
        userKey: '1',
        context: [],
        occurredAt: now()->toImmutable(),
    );
}
