<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Keystone\Contracts\UnauditedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\TrackEventData;

/**
 * A client is about to track an event.
 *
 * Unaudited (D-019): one fires for every client event, so Keen skips it.
 */
final class EventTrackingActionEvent implements ActionStartingEvent, UnauditedActionEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public TrackEventData $data,
    ) {}
}
