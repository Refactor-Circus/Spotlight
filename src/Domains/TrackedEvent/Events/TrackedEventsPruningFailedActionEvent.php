<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use Throwable;

/**
 * `PruneTrackedEventsAction` threw after it announced
 * `TrackedEventsPruningActionEvent`. Carries what that event does, plus the
 * exception, which still reaches the caller.
 */
final class TrackedEventsPruningFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ?int $retentionDays,
    ) {}
}
