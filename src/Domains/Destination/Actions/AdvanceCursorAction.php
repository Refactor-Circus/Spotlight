<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Actions;

use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;
use RefactorCircus\Spotlight\Support\Tables;

/**
 * Moves a destination's cursor to the end of the window its run delivered.
 *
 * An Impex action, recorded as a live run's last step, so it runs only once
 * every page of the window was sent. The cursor only ever moves forward: a
 * position at or below the stored one changes nothing. The cursor's
 * `last_run_id` is left as the schedule set it.
 */
final class AdvanceCursorAction
{
    /**
     * @return int the destination's position afterwards
     */
    public function execute(string $destination, int $position): int
    {
        return Tables::db()->transaction(function () use ($destination, $position): int {
            $cursor = DestinationCursorModel::query()->lockForUpdate()->find($destination);

            if (! $cursor instanceof DestinationCursorModel) {
                DestinationCursorModel::query()->create(['destination' => $destination, 'position' => $position]);

                return $position;
            }

            if ($position > $cursor->position) {
                $cursor->update(['position' => $position]);
            }

            return $cursor->position;
        });
    }
}
