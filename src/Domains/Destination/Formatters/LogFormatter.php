<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Formatters;

use Illuminate\Support\Collection;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * The `log` driver's formatter: a page as `{"events": [...]}`, which the
 * transport writes to the destination's log channel.
 */
final class LogFormatter implements Destination
{
    /**
     * @param  Collection<int, TrackedEventModel>  $events
     */
    public function format(Collection $events): OutboundMessage
    {
        return OutboundMessage::json([
            'events' => $events->map(fn (TrackedEventModel $event): array => EventDocument::make($event))->values()->all(),
        ]);
    }

    public function limits(): array
    {
        return ['event_bytes' => null, 'request_bytes' => null];
    }
}
