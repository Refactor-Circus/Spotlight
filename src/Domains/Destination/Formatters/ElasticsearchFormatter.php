<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Domains\Destination\Formatters;

use Illuminate\Support\Collection;
use RefactorCircus\Impex\Domains\Channel\Data\OutboundMessage;
use RefactorCircus\Spotlight\Domains\Destination\Contracts\Destination;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Models\TrackedEventModel;

/**
 * The `elasticsearch` driver's formatter: a page as bulk index operations,
 * each with the event's uuid as the document `_id`, so a page sent again
 * overwrites its documents instead of duplicating them.
 *
 * The body is `{"operations": [action, document, ...]}`; the transport
 * sends the operations in one Stretch bulk() call into the channel's
 * `index`.
 */
final class ElasticsearchFormatter implements Destination
{
    /**
     * @param  Collection<int, TrackedEventModel>  $events
     */
    public function format(Collection $events): OutboundMessage
    {
        $operations = [];

        foreach ($events as $event) {
            $operations[] = ['index' => ['_id' => $event->uuid]];
            $operations[] = EventDocument::make($event);
        }

        return OutboundMessage::json(['operations' => $operations]);
    }

    public function limits(): array
    {
        return ['event_bytes' => null, 'request_bytes' => null];
    }
}
