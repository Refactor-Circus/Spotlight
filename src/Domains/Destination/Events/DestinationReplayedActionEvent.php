<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Impex\Domains\Run\Models\RunModel;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Spotlight\Domains\Destination\Data\ReplayDestinationData;

/**
 * A replay run was started: the Impex `spotlight-deliver` run that sends
 * the filtered events again.
 *
 * Administrative, so audited by Keen (D-019): it is not an
 * `UnauditedActionEvent`.
 */
final class DestinationReplayedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ReplayDestinationData $data,
        public RunModel $run,
    ) {}
}
