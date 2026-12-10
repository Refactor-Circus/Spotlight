<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Actions;

use RefactorCircus\Keystone\Actions\Action;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * One tracked event, as the route and the tool show it. A read: no
 * transaction and no events.
 */
final class ShowTrackedEventAction extends Action
{
    protected function handle(TrackedEventModel $trackedEvent): TrackedEventModel
    {
        return $trackedEvent;
    }
}
