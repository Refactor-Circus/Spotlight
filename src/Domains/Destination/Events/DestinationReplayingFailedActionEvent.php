<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use RefactorCircus\Spotlight\Domains\Destination\Data\ReplayDestinationData;
use Throwable;

/**
 * `ReplayDestinationAction` threw after it announced
 * `DestinationReplayingActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class DestinationReplayingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ReplayDestinationData $data,
    ) {}
}
