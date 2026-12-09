<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionStartingEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgetUserData;

/**
 * A user's tracked events are about to be deleted, and the destinations
 * asked to forget them (D-017).
 *
 * Administrative, so audited by Keen (D-019): it is not an
 * `UnauditedActionEvent`.
 */
final class UserForgettingActionEvent implements ActionStartingEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ForgetUserData $data,
    ) {}
}
