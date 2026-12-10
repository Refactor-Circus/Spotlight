<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\PruneTrackedEventsAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventsPrunedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Events\TrackedEventsPruningActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;
use RefactorCircus\Spotlight\Support\Tables;
use RefactorCircus\Spotlight\Tests\Fixtures\Delivery;
use RefactorCircus\Spotlight\Tests\Fixtures\Destinations;

/*
 * spotlight:prune (criterion 29): tracked events older than
 * `retention_days` are deleted the way `model:prune` deletes them
 * (MassPrunable's pruneAll(), in chunks of 1000 on the indexed
 * `occurred_at`), delivered or not; a null retention keeps everything.
 */

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 12:00:00');
    config()->set('spotlight.retention_days', 30);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/**
 * Insert many tracked events at once, all at the given moment.
 */
function insertTrackedEvents(int $count, Carbon $occurredAt): void
{
    $rows = [];

    for ($i = 0; $i < $count; $i++) {
        $rows[] = [
            'uuid' => (string) Str::uuid7(),
            'user_type' => 'user',
            'user_id' => '1',
            'event' => 'Order Completed',
            'properties' => '{}',
            'context' => '{}',
            'occurred_at' => $occurredAt->format('Y-m-d H:i:s'),
            'created_at' => $occurredAt->format('Y-m-d H:i:s'),
        ];
    }

    foreach (array_chunk($rows, 200) as $chunk) {
        Tables::db()->table(Tables::name('tracked_events'))->insert($chunk);
    }
}

/**
 * One event 40 days old and one 10 days old.
 *
 * @return array{old: TrackedEventModel, recent: TrackedEventModel}
 */
function oldAndRecent(): array
{
    return [
        'old' => Destinations::events(1, ['occurred_at' => now()->subDays(40)])->firstOrFail(),
        'recent' => Destinations::events(1, ['occurred_at' => now()->subDays(10)])->firstOrFail(),
    ];
}

it('deletes tracked events older than retention_days and keeps the rest', function (): void {
    ['recent' => $recent] = oldAndRecent();

    $deleted = app(PruneTrackedEventsAction::class)->execute();

    expect($deleted)->toBe(1)
        ->and(TrackedEventModel::query()->pluck('uuid')->all())->toBe([$recent->uuid]);
});

it('does nothing while retention_days is null', function (): void {
    $this->withoutAuditing();
    config()->set('spotlight.retention_days', null);
    oldAndRecent();
    $deletes = 0;

    DB::listen(function (QueryExecuted $query) use (&$deletes): void {
        $deletes += str_starts_with(strtolower($query->sql), 'delete') ? 1 : 0;
    });

    expect(app(PruneTrackedEventsAction::class)->execute())->toBe(0)
        ->and(TrackedEventModel::query()->count())->toBe(2)
        ->and($deletes)->toBe(0);
});

it('deletes in chunks of 1000, each filtered on occurred_at', function (): void {
    $this->withoutAuditing();
    insertTrackedEvents(2500, now()->subDays(40));
    $table = Tables::name('tracked_events');
    $deletes = [];

    DB::listen(function (QueryExecuted $query) use ($table, &$deletes): void {
        if (str_starts_with(strtolower($query->sql), 'delete') && str_contains($query->sql, $table)) {
            $deletes[] = $query->sql;
        }
    });

    $deleted = app(PruneTrackedEventsAction::class)->execute();

    expect($deleted)->toBe(2500)
        ->and(TrackedEventModel::query()->count())->toBe(0)
        ->and(count($deletes))->toBeGreaterThanOrEqual(3);

    foreach ($deletes as $sql) {
        expect($sql)->toContain('occurred_at')->toContain('limit 1000');
    }
});

it('prunes events no destination has received yet: retention wins', function (): void {
    Delivery::segment();
    ['recent' => $recent] = oldAndRecent();

    app(PruneTrackedEventsAction::class)->execute();

    expect(Delivery::position('segment'))->toBe(0)
        ->and(TrackedEventModel::query()->pluck('uuid')->all())->toBe([$recent->uuid]);
});

it('gives the same result through model:prune', function (): void {
    ['recent' => $recent] = oldAndRecent();
    insertTrackedEvents(1200, now()->subDays(31));

    Artisan::call('model:prune', ['--model' => TrackedEventModel::class]);

    expect(TrackedEventModel::query()->pluck('uuid')->all())->toBe([$recent->uuid]);
});

it('dispatches the pruning and pruned action events', function (): void {
    oldAndRecent();
    Event::fake([TrackedEventsPruningActionEvent::class, TrackedEventsPrunedActionEvent::class]);

    app(PruneTrackedEventsAction::class)->execute();

    Event::assertDispatched(TrackedEventsPruningActionEvent::class, fn (TrackedEventsPruningActionEvent $event): bool => $event->retentionDays === 30);
    Event::assertDispatched(TrackedEventsPrunedActionEvent::class, fn (TrackedEventsPrunedActionEvent $event): bool => $event->deleted === 1 && $event->retentionDays === 30);
});

describe('the command', function (): void {
    it('prunes and says how many events it deleted', function (): void {
        ['recent' => $recent] = oldAndRecent();

        $this->artisan('spotlight:prune')
            ->expectsOutputToContain('Pruned 1 tracked event')
            ->assertSuccessful()
            ->run();

        expect(TrackedEventModel::query()->pluck('uuid')->all())->toBe([$recent->uuid]);
    });

    it('says retention is off when retention_days is null', function (): void {
        config()->set('spotlight.retention_days', null);
        oldAndRecent();

        $this->artisan('spotlight:prune')
            ->expectsOutputToContain('nothing pruned')
            ->assertSuccessful()
            ->run();

        expect(TrackedEventModel::query()->count())->toBe(2);
    });
});
