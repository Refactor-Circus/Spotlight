<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;
use RefactorCircus\Spotlight\Domains\Destination\Models\DestinationCursorModel;

/**
 * The DestinationCursorModel `replicating` Eloquent event.
 */
final class DestinationCursorReplicatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public DestinationCursorModel $destinationCursor) {}

    public function model(): Model
    {
        return $this->destinationCursor;
    }

    public function hook(): string
    {
        return 'replicating';
    }
}
