<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keen\Contracts\UnauditedActionEvent;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\RecordTrackedEventData;
use Throwable;

/**
 * `RecordTrackedEventAction` threw after it announced
 * `TrackedEventRecordingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class TrackedEventRecordingFailedActionEvent implements ActionFailedEvent, UnauditedActionEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public RecordTrackedEventData $data,
    ) {}
}
