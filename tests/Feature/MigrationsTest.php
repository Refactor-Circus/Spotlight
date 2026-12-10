<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * The create migration (the Tables design, criterion 18): a bigint
 * auto-increment id beside a unique uuid, the lookup indexes, the cursor
 * table keyed by destination, and table names from spotlight.tables.
 */

function spotlightMigration(): Migration
{
    /** @var Migration $migration */
    $migration = require dirname(__DIR__, 2).'/database/migrations/2026_12_10_000001_create_spotlight_tables.php';

    return $migration;
}

/**
 * @return array<string, mixed>
 */
function spotlightColumn(string $table, string $name): array
{
    $column = collect(Schema::getColumns($table))->firstWhere('name', $name);

    expect($column)->toBeArray("[{$table}.{$name}] is missing.");

    /** @var array<string, mixed> $column */
    return $column;
}

it('creates the tracked events and destination cursors tables', function (): void {
    expect(Schema::hasTable('spotlight_tracked_events'))->toBeTrue()
        ->and(Schema::hasTable('spotlight_destination_cursors'))->toBeTrue();
});

it('gives each table the Tables design\'s columns', function (string $table, array $columns): void {
    expect(Schema::getColumnListing($table))->toEqualCanonicalizing($columns);
})->with([
    ['spotlight_tracked_events', ['id', 'uuid', 'user_type', 'user_id', 'event', 'properties', 'context', 'occurred_at', 'created_at']],
    ['spotlight_destination_cursors', ['destination', 'position', 'last_run_id', 'created_at', 'updated_at']],
]);

it('keys tracked events by an auto-increment integer id', function (): void {
    $id = spotlightColumn('spotlight_tracked_events', 'id');

    expect($id['auto_increment'])->toBeTrue()
        ->and(strtolower((string) $id['type_name']))->toBeIn(['integer', 'bigint'])
        ->and(Schema::hasIndex('spotlight_tracked_events', ['id'], 'primary'))->toBeTrue();
});

it('keeps each tracked event\'s uuid unique', function (): void {
    expect(Schema::hasIndex('spotlight_tracked_events', ['uuid'], 'unique'))->toBeTrue();

    $row = fn (): array => [
        'uuid' => '0195f3b0-0000-7000-8000-000000000001',
        'user_type' => 'user',
        'user_id' => '1',
        'event' => 'Order Completed',
        'properties' => '[]',
        'context' => '{}',
        'occurred_at' => now(),
        'created_at' => now(),
    ];

    DB::table('spotlight_tracked_events')->insert($row());

    expect(fn () => DB::table('spotlight_tracked_events')->insert($row()))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('requires a user, an event name and the occurrence time', function (string $column): void {
    expect(spotlightColumn('spotlight_tracked_events', $column)['nullable'])->toBeFalse();
})->with(['uuid', 'user_type', 'user_id', 'event', 'properties', 'context', 'occurred_at', 'created_at']);

it('fills created_at when an insert leaves it out', function (): void {
    DB::table('spotlight_tracked_events')->insert([
        'uuid' => (string) Str::uuid(),
        'user_type' => 'user',
        'user_id' => '1',
        'event' => 'Order Completed',
        'properties' => '[]',
        'context' => '{}',
        'occurred_at' => now(),
    ]);

    expect(DB::table('spotlight_tracked_events')->value('created_at'))->not->toBeNull();
});

it('indexes tracked events for the user, event, retention and settle lookups', function (array $columns): void {
    expect(Schema::hasIndex('spotlight_tracked_events', $columns))->toBeTrue(implode(', ', $columns).' is not indexed');
})->with([
    'by user' => [['user_type', 'user_id', 'occurred_at']],
    'by event' => [['event', 'occurred_at']],
    'retention' => [['occurred_at']],
    'settle window' => [['created_at']],
]);

it('keys cursors by destination name, starting at position 0 with no run', function (): void {
    expect(Schema::hasIndex('spotlight_destination_cursors', ['destination'], 'primary'))->toBeTrue()
        ->and(spotlightColumn('spotlight_destination_cursors', 'last_run_id')['nullable'])->toBeTrue()
        ->and(spotlightColumn('spotlight_destination_cursors', 'position')['nullable'])->toBeFalse();

    DB::table('spotlight_destination_cursors')->insert(['destination' => 'segment']);

    $cursor = DB::table('spotlight_destination_cursors')->where('destination', 'segment')->first();

    expect((int) $cursor?->position)->toBe(0)
        ->and($cursor?->last_run_id)->toBeNull();
});

it('drops both tables on rollback', function (): void {
    spotlightMigration()->down();

    expect(Schema::hasTable('spotlight_tracked_events'))->toBeFalse()
        ->and(Schema::hasTable('spotlight_destination_cursors'))->toBeFalse();
});

it('creates the tables under the names in spotlight.tables', function (): void {
    $migration = spotlightMigration();
    $migration->down();

    config()->set('spotlight.tables.tracked_events', 'acme_events');
    config()->set('spotlight.tables.destination_cursors', 'acme_cursors');

    $migration->up();

    expect(Schema::hasTable('acme_events'))->toBeTrue()
        ->and(Schema::hasTable('acme_cursors'))->toBeTrue()
        ->and(Schema::hasTable('spotlight_tracked_events'))->toBeFalse()
        ->and(Schema::hasIndex('acme_events', ['uuid'], 'unique'))->toBeTrue();
});

it('runs on the configured spotlight connection', function (): void {
    expect(spotlightMigration()->getConnection())->toBeNull();

    // A real connection, so the teardown's rollback can run on it.
    config()->set('database.connections.analytics', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    config()->set('spotlight.database.connection', 'analytics');

    expect(spotlightMigration()->getConnection())->toBe('analytics');
});
