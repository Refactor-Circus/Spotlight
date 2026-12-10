<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Data;

use RefactorCircus\Impex\Domains\Run\Models\RunModel;

/**
 * How far one destination has got, as ListDestinationsAction reads it: its
 * name, driver and `events` patterns, its cursor (the highest tracked event
 * id delivered), how many settled events lie past the cursor, and the last
 * delivery run started for it. Never any other config value.
 */
final class DestinationProgress
{
    /**
     * @param  list<string>  $events
     */
    public function __construct(
        public private(set) string $name,
        public private(set) ?string $driver,
        public private(set) array $events,
        public private(set) int $cursor,
        public private(set) int $behind,
        public private(set) ?RunModel $lastRun,
    ) {}
}
