<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Support;

use RefactorCircus\Keystone\Database\Tables as KeystoneTables;

/**
 * The table each of Spotlight's records lives in, from the `spotlight.tables`
 * config key, and the connection they share, from
 * `spotlight.database.connection`. The models and the migration ask here, so
 * renaming a table or moving Spotlight to its own database is one config
 * change made before the migrations run.
 *
 * A published config that lists only some tables keeps the defaults for the
 * rest.
 */
final class Tables extends KeystoneTables
{
    protected const string CONFIG = 'spotlight.tables';

    /**
     * @var array<string, string>
     */
    public const array DEFAULTS = [
        'tracked_events' => 'spotlight_tracked_events',
        'destination_cursors' => 'spotlight_destination_cursors',
    ];
}
