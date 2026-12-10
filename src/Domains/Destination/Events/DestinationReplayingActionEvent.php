<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Spotlight\Domains\Destination\Data\ReplayDestinationData;

/**
 * A replay of stored events to a destination is about to start.
 *
 * Administrative, so audited by Keen (D-019): it is not an
 * `UnauditedActionEvent`.
 */
final class DestinationReplayingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ReplayDestinationData $data,
    ) {}
}
