<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Tests\Fixtures\Tracking;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Spotlight\Concerns\TracksEvent;
use RefactorCircus\Spotlight\Contracts\Trackable;

final class ProtectedActorEvent implements Trackable
{
    use TracksEvent;

    public function __construct(
        protected ?Authenticatable $actor = null,
        public ?Authenticatable $user = null,
    ) {}

    public function hiddenActor(): ?Authenticatable
    {
        return $this->actor;
    }
}
