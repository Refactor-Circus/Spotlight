<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Console;

use Illuminate\Console\Command;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\PruneTrackedEventsAction;

/**
 * `spotlight:prune`: delete tracked events older than
 * `spotlight.retention_days`, through PruneTrackedEventsAction. The same
 * rows `model:prune` deletes; schedule either one.
 */
final class PruneCommand extends Command
{
    protected $signature = 'spotlight:prune';

    protected $description = 'Delete tracked events older than spotlight.retention_days';

    public function handle(PruneTrackedEventsAction $action): int
    {
        $deleted = $action->execute();
        $days = config('spotlight.retention_days', 365);

        if (! is_numeric($days)) {
            $this->components->info('Retention is off (spotlight.retention_days is null); nothing pruned.');

            return self::SUCCESS;
        }

        $this->components->info(sprintf(
            'Pruned %d tracked %s older than %d days.',
            $deleted,
            $deleted === 1 ? 'event' : 'events',
            (int) $days,
        ));

        return self::SUCCESS;
    }
}
