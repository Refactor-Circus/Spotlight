<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\TrackedEvent\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * The TrackedEventModel `replicating` Eloquent event.
 */
final class TrackedEventReplicatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public TrackedEventModel $trackedEvent) {}

    public function model(): Model
    {
        return $this->trackedEvent;
    }

    public function hook(): string
    {
        return 'replicating';
    }
}
