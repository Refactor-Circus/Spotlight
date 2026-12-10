<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgottenUser;

/**
 * A user's tracked events were deleted and the destinations asked to forget
 * them: how many rows, and each destination's outcome (D-017).
 *
 * Administrative, so audited by Keen (D-019): it is not an
 * `UnauditedActionEvent`.
 */
final class UserForgottenActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public ForgottenUser $result,
    ) {}
}
