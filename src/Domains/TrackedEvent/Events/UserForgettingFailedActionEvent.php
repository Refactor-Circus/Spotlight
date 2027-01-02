<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Events;

use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Events\DispatchesFailure;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgetUserData;
use Throwable;

/**
 * `ForgetUserAction` threw after it announced `UserForgettingActionEvent`.
 * Carries what that event does, plus the exception, which still reaches the
 * caller.
 */
final class UserForgettingFailedActionEvent implements ActionFailedEvent
{
    use DispatchesFailure;
    use SerializesModels;

    public function __construct(
        public Throwable $exception,
        public ForgetUserData $data,
    ) {}
}
