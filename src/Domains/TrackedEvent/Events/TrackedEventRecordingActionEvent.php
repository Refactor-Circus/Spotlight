<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Keystone\Contracts\UnauditedActionEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\RecordTrackedEventData;

/**
 * A captured event is about to be stored.
 *
 * Unaudited (D-019): one fires for every tracked event, so Keen skips it.
 */
final class TrackedEventRecordingActionEvent implements ActionStartingEvent, UnauditedActionEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public RecordTrackedEventData $data,
    ) {}
}
