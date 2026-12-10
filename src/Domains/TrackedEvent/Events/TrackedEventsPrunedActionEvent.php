<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * Tracked events older than the retention period were deleted: how many,
 * and the retention that applied (null: off, so none).
 *
 * Administrative, so audited by Keen (D-019): it is not an
 * `UnauditedActionEvent`.
 */
final class TrackedEventsPrunedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public int $deleted,
        public ?int $retentionDays,
    ) {}
}
